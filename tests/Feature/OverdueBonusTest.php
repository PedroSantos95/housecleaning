<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Models\User;
use App\Support\CompletionReport;
use App\Support\CompletionService;
use App\Support\HouseholdTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Overdue tasks are worth more, when the admin turns the rule on.
 */
class OverdueBonusTest extends TestCase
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
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->bathroom = Task::factory()->for($this->admin->household)->create([
            'name' => 'Limpar a casa de banho', 'points' => 8, 'interval_days' => 7,
        ]);
        Completion::factory()->by($this->ana, $this->bathroom)->create(['done_on' => '2027-01-01']);
    }

    public function test_the_admin_turns_the_rule_on_and_off(): void
    {
        $this->actingAs($this->admin->user);
        $this->assertRule(false);

        $this->turn(true)
            ->assertRedirect(route('household.show'))
            ->assertInertiaFlash('toast.message', 'As tarefas em atraso passam a valer mais.');
        $this->assertRule(true);
        $this->assertFalse($this->other->household->refresh()->overdue_bonus);

        $this->turn(false)->assertInertiaFlash('toast.type', 'success');
        $this->assertRule(false);
    }

    public function test_nobody_else_changes_the_rule(): void
    {
        $this->turn(true)->assertRedirect(route('login'));
        $this->actingAs($this->ana->user)->turn(true)->assertForbidden();

        foreach ([$this->other->user, User::factory()->create()] as $user) {
            $this->actingAs($user)->turn(true)->assertNotFound();
            // Invalid input does not reveal that the household exists.
            $this->turn('talvez')->assertNotFound();
        }

        $this->assertFalse($this->admin->household->refresh()->overdue_bonus);
    }

    public function test_the_rule_is_on_or_off_and_nothing_else(): void
    {
        $this->actingAs($this->admin->user);

        foreach (['talvez', null, [true]] as $value) {
            $this->turn($value)->assertSessionHasErrors('enabled');
        }

        $this->assertFalse($this->admin->household->refresh()->overdue_bonus);
    }

    /**
     * @return array<string, array{string, int, int}>
     */
    public static function delays(): array
    {
        return [
            'before it is due' => ['2027-01-07T09:30:00Z', 8, 0],
            'on its day' => ['2027-01-08T09:30:00Z', 8, 0],
            '1 day' => ['2027-01-09T09:30:00Z', 8, 1],
            '3 days' => ['2027-01-11T09:30:00Z', 8, 3],
            '9 days' => ['2027-01-17T09:30:00Z', 8, 8],
            '20 days' => ['2027-01-28T09:30:00Z', 8, 8],
            'exact, not rounded up' => ['2027-01-11T09:30:00Z', 10, 3],
            'one point' => ['2027-01-09T09:30:00Z', 1, 1],
            'the most points' => ['2027-01-28T09:30:00Z', 100, 100],
            'the last minute of its day' => ['2027-01-08T23:59:00Z', 8, 0],
            'the first minute of the next' => ['2027-01-09T00:00:00Z', 8, 1],
        ];
    }

    #[DataProvider('delays')]
    public function test_the_bonus_grows_with_each_day_overdue(string $now, int $points, int $bonus): void
    {
        $this->bathroom->update(['points' => $points]);
        $this->enable();
        $this->travelTo(Carbon::parse($now));
        $this->actingAs($this->ana->user);

        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.points', $points)
            ->where('tasks.0.bonus_points', $bonus));

        $this->mark()->assertSessionHasNoErrors();
        $this->assertEarned($points + $bonus, $bonus);
    }

    public function test_the_days_are_those_of_the_household(): void
    {
        $this->enable();
        $this->admin->household->update(['timezone' => 'Atlantic/Azores']);
        // Still the 8th in the Azores, when the task is due.
        $this->travelTo(Carbon::parse('2027-01-09T00:30:00Z'));

        $this->actingAs($this->ana->user)->mark();
        $this->assertEarned(8, 0);
    }

    public function test_today_shows_the_bonus_and_the_message_the_total(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2027-01-11T09:30:00Z'));

        $this->actingAs($this->ana->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('groups.overdue.0.points', 8)
            ->where('groups.overdue.0.bonus_points', 3));
        $this->mark()->assertInertiaFlash('toast.message', 'Ganhou 11 pontos: «Limpar a casa de banho».');

        $this->get(route('completions'))->assertInertia(fn (Assert $page) => $page
            ->where('completions.0.points', 11)
            ->where('completions.0.bonus_points', 3));
        $household = $this->admin->household;
        $today = HouseholdTime::today($household);
        $this->assertSame([$this->ana->id => 11], CompletionReport::pointsByMember($household, $today, $today));
    }

    public function test_a_task_never_done_counts_from_the_day_it_was_created(): void
    {
        $this->enable();
        $new = Task::factory()->for($this->admin->household)->create(['points' => 8]);
        $this->travelTo(Carbon::parse('2027-01-03T09:30:00Z'));

        $this->actingAs($this->ana->user)->mark(task: $new);
        $this->assertEarned(10, 2);
    }

    public function test_without_the_rule_there_is_no_bonus(): void
    {
        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));
        $this->other->household->update(['overdue_bonus' => true]);

        $this->actingAs($this->ana->user)->get(route('tasks'))
            ->assertInertia(fn (Assert $page) => $page->where('tasks.0.bonus_points', 0));
        $this->mark();
        $this->assertEarned(8, 0);
    }

    public function test_changing_the_rule_does_not_change_past_records(): void
    {
        $this->travelTo(Carbon::parse('2027-01-11T09:30:00Z'));
        $this->actingAs($this->admin->user)->mark();
        $this->turn(true);
        $this->assertEarned(8, 0);

        $this->travelTo(Carbon::parse('2027-01-21T09:30:00Z'));
        $this->mark();
        $this->turn(false);
        $this->assertEarned(11, 3);
        $this->assertSame([8, 8, 11], Completion::query()->orderBy('id')->pluck('points')->all());
    }

    public function test_an_earlier_day_has_the_bonus_of_that_day(): void
    {
        $this->enable();
        // 5 days overdue today, and 2 on the 10th.
        $this->travelTo(Carbon::parse('2027-01-13T09:30:00Z'));

        $this->actingAs($this->ana->user)->mark('2027-01-10')->assertSessionHasNoErrors();
        $this->assertEarned(10, 2);
    }

    public function test_an_earlier_day_before_it_was_overdue_has_no_bonus(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2027-01-13T09:30:00Z'));

        $this->actingAs($this->ana->user)->mark('2027-01-08')->assertSessionHasNoErrors();
        $this->assertEarned(8, 0);
    }

    public function test_each_delay_pays_only_once(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2027-01-13T09:30:00Z'));
        $this->actingAs($this->ana->user)->mark();
        $this->assertEarned(12, 4);

        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page->where('tasks.0.bonus_points', 0));

        // Neither again today nor on the overdue days before it.
        foreach ([null, '2027-01-13', '2027-01-12', '2027-01-10'] as $day) {
            $this->mark($day)->assertSessionHasNoErrors();
            $this->assertEarned(8, 0);
        }

        // Due on the 20th, so it is overdue again on the 21st.
        $this->travelTo(Carbon::parse('2027-01-21T09:30:00Z'));
        $this->mark();
        $this->assertEarned(9, 1);
    }

    public function test_a_mark_made_since_the_task_was_read_takes_the_bonus(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2027-01-13T09:30:00Z'));
        $this->actingAs($this->ana->user);
        $stale = Task::query()->with(['household', 'lastCompletion'])->findOrFail($this->bathroom->id);
        $this->assertSame(4, CompletionService::bonusOn($stale, '2027-01-13'));

        $this->mark();
        app(CompletionService::class)->record($stale, $this->ana, Str::random(32));
        $this->assertEarned(8, 0);
    }

    public function test_undoing_the_mark_gives_the_bonus_back_to_the_task(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2027-01-11T09:30:00Z'));
        $this->actingAs($this->ana->user)->mark();
        $this->delete(route('completion.destroy', $this->latest()))->assertSessionHasNoErrors();

        $this->mark();
        $this->assertEarned(11, 3);
        $this->assertSame(19, (int) Completion::query()->sum('points'));
    }

    public function test_the_client_does_not_choose_the_bonus(): void
    {
        $this->enable();
        $this->travelTo(Carbon::parse('2027-01-09T09:30:00Z'));

        $this->actingAs($this->ana->user)->post(route('completion.store', $this->bathroom), [
            'idempotency_key' => Str::random(32), 'points' => 90, 'bonus_points' => 90,
        ]);
        $this->assertEarned(9, 1);

        $this->actingAs($this->other->user)->mark()->assertNotFound();
        $this->assertDatabaseCount('completions', 2);
    }

    public function test_a_deactivated_task_shows_no_bonus(): void
    {
        $this->enable();
        $this->bathroom->update(['active' => false]);
        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        $this->actingAs($this->admin->user)->get(route('tasks'))
            ->assertInertia(fn (Assert $page) => $page->where('inactiveTasks.0.bonus_points', 0));
    }

    private function enable(): void
    {
        $this->admin->household->update(['overdue_bonus' => true]);
    }

    private function turn(mixed $enabled): TestResponse
    {
        return $this->patch(route('household.overdueBonus', $this->admin->household), ['enabled' => $enabled]);
    }

    private function assertRule(bool $enabled): void
    {
        // A fresh person, as in a new request, without the household read before.
        $this->actingAs(User::query()->findOrFail($this->admin->user_id));
        $this->get(route('household.show'))->assertInertia(fn (Assert $page) => $page
            ->where('overdueBonus', ['enabled' => $enabled, 'dailyPercent' => 10, 'maxPercent' => 100]));
    }

    private function mark(?string $day = null, ?Task $task = null): TestResponse
    {
        return $this->post(route('completion.store', $task ?? $this->bathroom), [
            'idempotency_key' => Str::random(32),
            'done_on' => $day,
        ]);
    }

    private function latest(): Completion
    {
        return Completion::query()->latest('id')->firstOrFail();
    }

    private function assertEarned(int $points, int $bonus): void
    {
        $this->assertSame(['points' => $points, 'bonus_points' => $bonus], $this->latest()->only(['points', 'bonus_points']));
    }
}
