<?php

namespace Tests\Feature;

use App\Actions\AcceptInvitation;
use App\Jobs\SendTaskReminder;
use App\Mail\TaskReminderMail;
use App\Models\Completion;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Task;
use App\Models\TaskReminder;
use App\Models\User;
use App\Support\CurrentHousehold;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The daily email about tasks that are due.
 */
class TaskReminderTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    private Member $other;

    /** Weekly, done on 1 January, so due on the 8th. */
    private Task $bathroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-01T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana', 'reminder_hour' => 8]);
        $this->bathroom = Task::factory()->for($this->admin->household)->create([
            'name' => 'Limpar a casa de banho', 'points' => 8, 'interval_days' => 7,
        ]);
        Completion::factory()->by($this->ana, $this->bathroom)->create(['done_on' => '2027-01-01']);
    }

    public function test_each_member_turns_their_own_reminder_on_and_off(): void
    {
        $this->assertNull($this->admin->reminder_hour);
        $this->actingAs($this->admin->user);

        $this->get(route('reminder.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/Reminders')
            ->where('hour', null));

        $this->choose(0)
            ->assertRedirect(route('reminder.edit'))
            ->assertInertiaFlash('toast.message', 'Vai receber o lembrete às 00:00.');
        $this->assertSame(0, $this->admin->refresh()->reminder_hour);

        $this->choose(23)->assertSessionHasNoErrors();
        $this->assertSame(23, $this->admin->refresh()->reminder_hour);

        $this->choose(null)->assertInertiaFlash('toast.message', 'Já não vai receber lembretes.');
        $this->assertNull($this->admin->refresh()->reminder_hour);
        $this->assertSame(8, $this->ana->refresh()->reminder_hour);
    }

    public function test_the_hour_is_one_of_the_day(): void
    {
        $this->actingAs($this->ana->user);

        foreach ([-1, 24, 8.5, 'manhã', [8]] as $hour) {
            $this->choose($hour)->assertSessionHasErrors(['hour' => 'Escolha uma hora da lista.']);
        }

        $this->patch(route('reminder.update'))->assertSessionHasErrors('hour');
        $this->assertSame(8, $this->ana->refresh()->reminder_hour);
    }

    public function test_nobody_changes_the_reminder_of_someone_else(): void
    {
        $this->choose(9)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->choose(9)->assertRedirect(route('household.create'));

        // The request names nobody, so an id in it does nothing.
        foreach ([$this->admin, $this->other] as $member) {
            $this->actingAs($member->user)->patch(route('reminder.update'), [
                'hour' => 9, 'id' => $this->ana->id, 'member_id' => $this->ana->id,
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(8, $this->ana->refresh()->reminder_hour);
        $this->assertSame(9, $this->other->refresh()->reminder_hour);
    }

    public function test_the_email_lists_what_is_overdue_and_due_today(): void
    {
        Mail::fake();
        $this->admin->household->update(['name' => 'Casa & Companhia', 'overdue_bonus' => true]);
        $this->travelTo(Carbon::parse('2027-01-11T08:00:05Z'));
        $this->task('Lavar a loiça', 1, emoji: '🍽️');
        $this->task('Regar as plantas', 2, doneOn: '2027-01-08');
        $this->task('Tarefa parada', 5)->update(['active' => false]);
        Task::factory()->for($this->other->household)->create(['name' => 'Tarefa alheia']);

        $this->send();

        Mail::assertSentCount(1);
        Mail::assertSent(TaskReminderMail::class, function (TaskReminderMail $mail): bool {
            $mail->assertTo($this->ana->user->email);
            $mail->assertHasSubject('2 tarefas por fazer hoje');

            app(CurrentHousehold::class)->run($this->admin->household, function () use ($mail): void {
                $mail->assertSeeInOrderInHtml([
                    'Olá, Ana!', '«Casa &amp; Companhia»',
                    'Em atraso', 'Limpar a casa de banho', 'Por fazer desde 08/01/2027', '8 + 3 pontos',
                    'Para hoje', '🍽️ Lavar a loiça', '1 ponto',
                    'Abrir Hoje', 'Desligar os lembretes',
                ], false);
                $mail->assertSeeInHtml('href="'.route('dashboard').'"', false);
                $mail->assertSeeInOrderInText([
                    'Casa & Companhia',
                    "Em atraso\n- Limpar a casa de banho · 8 + 3 pontos · Por fazer desde 08/01/2027\n",
                    "Para hoje\n- 🍽️ Lavar a loiça · 1 ponto\n",
                    route('dashboard'),
                    '/reminders/off/'.$this->ana->user_id,
                ]);

                foreach (['Regar as plantas', 'Tarefa parada', 'Tarefa alheia', $this->other->household->name] as $absent) {
                    $mail->assertDontSeeInHtml($absent);
                    $mail->assertDontSeeInText($absent);
                }
            });

            return true;
        });
    }

    public function test_a_name_cannot_put_markup_or_a_link_in_the_email(): void
    {
        $this->bathroom->update(['name' => '<b>a</b> [b](https://example.com)']);
        $this->ana->update(['name' => '[c](https://example.com)']);
        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));

        $this->send();

        $html = $this->sentHtml()[0];
        $this->assertStringNotContainsString('href="https://example.com', $html);
        $this->assertStringNotContainsString('<b>a</b>', $html);
        $this->assertStringContainsString('[b](https://example.com)', $html);
    }

    public function test_a_day_with_nothing_due_has_no_email(): void
    {
        $this->travelTo(Carbon::parse('2027-01-07T08:00:00Z'));
        $this->send();
        $this->assertSent(0);
        $this->assertDatabaseCount('task_reminders', 0);

        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));
        $this->send();
        $this->assertSent(1);
    }

    public function test_running_twice_sends_one_email_a_day(): void
    {
        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));
        $this->send();
        $this->travel(20)->minutes();
        $this->send();
        // Neither does a later hour chosen on the same day.
        $this->ana->update(['reminder_hour' => 20]);
        $this->travelTo(Carbon::parse('2027-01-08T20:00:00Z'));
        $this->send();
        $this->assertSent(1);

        $this->travelTo(Carbon::parse('2027-01-09T20:00:00Z'));
        $this->send();
        $this->assertSent(2);
        $this->assertSame(
            ['2027-01-08', '2027-01-09'],
            TaskReminder::query()->withoutGlobalScopes()->orderBy('id')->pluck('sent_on')->all(),
        );
    }

    public function test_only_members_who_can_get_it_receive_it(): void
    {
        $household = $this->admin->household;
        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));
        $this->ana->update(['reminder_hour' => null]);
        Member::factory()->for($household)->withoutAccount()->create(['reminder_hour' => 8]);
        Member::factory()->for($household)->create(['reminder_hour' => 8, 'removed_at' => now()]);
        Member::factory()->for($household)->for(User::factory()->unverified())->create(['reminder_hour' => 8]);

        $this->send();
        $this->assertSent(0);
        $this->assertDatabaseCount('task_reminders', 0);
    }

    /**
     * @return array<string, array{int, string, list<string>}>
     */
    public static function clocks(): array
    {
        return [
            'winter' => [8, '2027-01-15', ['2027-01-15T08']],
            'summer' => [8, '2027-07-15', ['2027-07-15T07']],
            'the day before March changes' => [8, '2027-03-27', ['2027-03-27T08']],
            'the day March changes' => [8, '2027-03-28', ['2027-03-28T07']],
            'the hour March skips' => [1, '2027-03-28', ['2027-03-28T01']],
            'the day before October changes' => [8, '2027-10-30', ['2027-10-30T07']],
            'the day October changes' => [8, '2027-10-31', ['2027-10-31T08']],
            'the hour October repeats' => [1, '2027-10-31', ['2027-10-31T00']],
            'midnight in October' => [0, '2027-10-31', ['2027-10-30T23']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('clocks')]
    public function test_it_arrives_at_the_chosen_hour_of_the_household(int $hour, string $day, array $expected): void
    {
        $this->ana->update(['reminder_hour' => $hour]);
        $queued = [];

        // Every hour in UTC around the day, as the scheduler runs it.
        for ($now = Carbon::parse($day.'T00:00:00Z')->subHours(3); $now < Carbon::parse($day.'T00:00:00Z')->addHours(27); $now = $now->addHour()) {
            $this->travelTo($now);
            Queue::fake();
            $this->send();

            foreach (Queue::pushed(SendTaskReminder::class, fn (SendTaskReminder $job): bool => $job->day === $day) as $job) {
                $queued[] = $now->format('Y-m-d\TH');
            }
        }

        $this->assertSame($expected, $queued);
    }

    public function test_the_hour_and_the_day_are_those_of_the_household(): void
    {
        $this->admin->household->update(['timezone' => 'Atlantic/Azores']);
        $this->ana->update(['reminder_hour' => 23]);

        // 23:00 on the 7th in the Azores, when the task is not due yet.
        $this->travelTo(Carbon::parse('2027-01-08T00:00:00Z'));
        $this->send();
        $this->assertSent(0);

        $this->travelTo(Carbon::parse('2027-01-09T00:00:00Z'));
        $this->send();
        $this->assertSent(1);
        $this->assertDatabaseHas('task_reminders', ['member_id' => $this->ana->id, 'sent_on' => '2027-01-08']);
    }

    public function test_the_link_turns_reminders_off_without_signing_in(): void
    {
        $this->admin->update(['reminder_hour' => 8]);
        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));
        $this->send();
        $this->assertSent(2);
        $link = collect($this->sentHtml())
            ->map(fn (string $html): string => preg_match('~href="([^"]+/reminders/off/[^"]+)"~', $html, $found) ? html_entity_decode($found[1]) : '')
            ->sole(fn (string $url): bool => str_contains($url, '/off/'.$this->ana->user_id.'?'));

        // Opening it again changes nothing.
        foreach ([1, 2] as $time) {
            $this->get($link)->assertOk()->assertInertia(fn (Assert $page) => $page->component('reminder/Off'));
            $this->assertNull($this->ana->refresh()->reminder_hour);
        }

        $this->assertGuest();
        $this->assertSame(8, $this->admin->refresh()->reminder_hour);
        $this->travelTo(Carbon::parse('2027-01-09T08:00:00Z'));
        $this->send();
        $this->assertSent(3);
    }

    public function test_a_link_without_its_signature_does_nothing(): void
    {
        $forOther = URL::signedRoute('reminder.off', ['user' => $this->other->user_id]);

        $this->get(route('reminder.off', ['user' => $this->ana->user_id]))->assertForbidden();
        $this->get(str_replace('/off/'.$this->other->user_id, '/off/'.$this->ana->user_id, $forOther))->assertForbidden();
        $this->assertSame(8, $this->ana->refresh()->reminder_hour);

        // Someone who left the household, or deleted the account, sees the same page.
        $this->get(URL::signedRoute('reminder.off', ['user' => User::factory()->create()->id]))->assertOk();
        $this->get(URL::signedRoute('reminder.off', ['user' => 999999]))->assertOk();
    }

    public function test_a_failed_send_is_logged_by_member_and_stops_nobody(): void
    {
        $this->admin->update(['reminder_hour' => 8]);
        $address = $this->admin->user->email;
        $failing = true;
        $this->app['events']->listen(MessageSending::class, function ($event) use ($address, &$failing): void {
            if ($failing && $event->message->getTo()[0]->getAddress() === $address) {
                throw new RuntimeException("Refused <{$address}>");
            }
        });
        Log::spy();
        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));

        $this->send();

        $this->assertSent(1);
        Log::shouldHaveReceived('error')->once()->with(
            'A task reminder could not be sent.',
            ['member_id' => $this->admin->id],
        );
        $this->assertDatabaseCount('failed_jobs', 0);

        // It may have arrived all the same, so that day is not tried again.
        $failing = false;
        $this->send();
        $this->assertSent(1);
    }

    public function test_a_job_that_waited_checks_again(): void
    {
        $this->travelTo(Carbon::parse('2027-01-08T08:00:00Z'));
        $job = new SendTaskReminder($this->ana->household_id, $this->ana->id, '2027-01-08');

        // Another household does not reach the member.
        dispatch_sync(new SendTaskReminder($this->other->household_id, $this->ana->id, '2027-01-08'));

        $this->ana->update(['reminder_hour' => null]);
        dispatch_sync($job);

        $this->ana->update(['reminder_hour' => 8]);
        $this->travelTo(Carbon::parse('2027-01-09T00:10:00Z'));
        dispatch_sync($job);
        $this->assertSent(0);
    }

    public function test_the_next_person_in_a_place_starts_without_reminders(): void
    {
        // The account is deleted and the member stays, as in `DeleteAccount`.
        $this->ana->user?->delete();
        $this->assertNull($this->ana->refresh()->user_id);

        $invitation = Invitation::factory()->for($this->admin->household)->create(['member_id' => $this->ana->id]);
        $user = User::factory()->create();
        $this->assertTrue(app(AcceptInvitation::class)->handle($invitation, $user));

        $this->assertSame($user->id, $this->ana->refresh()->user_id);
        $this->assertNull($this->ana->reminder_hour);
    }

    public function test_the_command_runs_every_hour(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'reminders:send'));

        $this->assertSame(['0 * * * *'], $events->pluck('expression')->values()->all());
    }

    private function choose(mixed $hour): TestResponse
    {
        return $this->patch(route('reminder.update'), ['hour' => $hour]);
    }

    private function send(): void
    {
        $this->artisan('reminders:send')->assertSuccessful()->run();
    }

    private function task(string $name, int $points, ?string $emoji = null, ?string $doneOn = null): Task
    {
        $task = Task::factory()->for($this->admin->household)->create(compact('name', 'points', 'emoji'));

        if ($doneOn !== null) {
            Completion::factory()->by($this->ana, $task)->create(['done_on' => $doneOn]);
        }

        return $task;
    }

    /**
     * @return list<string>
     */
    private function sentHtml(): array
    {
        return array_values(app('mailer')->getSymfonyTransport()->messages()
            ->map(fn ($sent): string => (string) $sent->getOriginalMessage()->getHtmlBody())
            ->all());
    }

    private function assertSent(int $count): void
    {
        $this->assertCount($count, $this->sentHtml());
    }
}
