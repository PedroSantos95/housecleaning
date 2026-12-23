<?php

namespace Tests\Feature;

use App\Actions\AcceptInvitation;
use App\Models\Completion;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\MonthlyPrize;
use App\Models\MonthResult;
use App\Models\Task;
use App\Models\User;
use App\Support\MonthCloser;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Closing a month, and reading how it ended.
 */
class MonthResultTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    /** Has no account. */
    private Member $rui;

    private Member $other;

    private Household $household;

    private Task $dishes;

    private Task $bathroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->household = $this->admin->household;
        $this->admin->update(['name' => 'Pedro']);
        $this->ana = Member::factory()->for($this->household)->create(['name' => 'Ana']);
        $this->rui = Member::factory()->withoutAccount()->for($this->household)->create(['name' => 'Rui']);
        $this->dishes = Task::factory()->for($this->household)->create(['name' => 'Lavar a loiça', 'emoji' => '🍽️', 'points' => 3]);
        $this->bathroom = Task::factory()->for($this->household)->create(['name' => 'Limpar a casa de banho', 'emoji' => null, 'points' => 8]);
    }

    public function test_the_first_request_of_a_month_closes_the_last_one(): void
    {
        $this->prize('Chocolates');
        $this->done($this->ana, $this->bathroom, '2027-01-31');
        $this->done($this->ana, $this->dishes);
        $this->done($this->ana, $this->dishes);
        $this->done($this->rui, $this->dishes);
        $this->done($this->rui, $this->bathroom)->delete();
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));

        $this->actingAs($this->ana->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('lastResult.month', '2027-01')
            ->where('lastResult.prize', 'Chocolates')
            ->has('lastResult.standings', 3)
            ->where('lastResult.standings.0', [
                'id' => $this->ana->id, 'name' => 'Ana', 'color' => $this->ana->color->value, 'emoji' => null,
                'points' => 14, 'position' => 1, 'isLeader' => true, 'isRemoved' => false,
            ]));

        $result = $this->results()->sole();
        $this->assertSame('2027-01-01', $result->month);
        $this->assertSame('2027-02-01T09:00:00+00:00', $result->closed_at->toIso8601String());
        $this->assertFinal($result, [['Ana', 14, true], ['Rui', 3, false], ['Pedro', 0, false]]);
        // Kept for the recap, because the emoji of a task can change later.
        $this->assertSame([
            ['id' => $this->bathroom->id, 'name' => 'Limpar a casa de banho', 'emoji' => null, 'count' => 1, 'points' => 8],
            ['id' => $this->dishes->id, 'name' => 'Lavar a loiça', 'emoji' => '🍽️', 'count' => 2, 'points' => 6],
        ], $result->standings[0]['tasks']);
        $this->assertSame([], $result->standings[2]['tasks']);
    }

    public function test_everyone_tied_on_the_top_score_wins(): void
    {
        $this->done($this->ana, $this->bathroom);
        $this->done($this->rui, $this->bathroom);
        $this->done($this->admin, $this->dishes);
        $this->closeAt('2027-02-01T00:00:00Z');

        $this->assertFinal($this->results()->sole(), [['Ana', 8, true], ['Rui', 8, true], ['Pedro', 3, false]]);
    }

    public function test_a_month_without_points_is_recorded_without_a_winner(): void
    {
        $this->done($this->ana, $this->bathroom)->delete();
        $this->closeAt('2027-02-01T00:00:00Z');

        $result = $this->results()->sole();
        $this->assertNull($result->prize);
        $this->assertFinal($result, [['Ana', 0, false], ['Pedro', 0, false], ['Rui', 0, false]]);
    }

    public function test_every_missing_month_closes_with_its_own_records_and_prize(): void
    {
        $this->prize('Chocolates', '2027-01-01');
        $this->prize('Gelado', '2027-03-01');
        $this->done($this->ana, $this->bathroom, '2027-01-31');
        $this->done($this->rui, $this->dishes, '2027-03-01');
        $this->done($this->admin, $this->dishes, '2027-04-01');
        // Nobody opened it since January. The household began on the 20th, so
        // January is the first month.
        $this->travelTo(Carbon::parse('2027-04-10T09:00:00Z'));

        $shown = $this->actingAs($this->admin->user)->get(route('results'))->assertOk()->inertiaProps('results');

        $this->assertSame(
            [['2027-03', 'Gelado'], ['2027-02', null], ['2027-01', 'Chocolates']],
            array_map(fn (array $result): array => [$result['month'], $result['prize']], $shown),
        );
        $this->assertSame(
            [['Rui', 3], [null, null], ['Ana', 8]],
            array_map(function (array $result): array {
                $winner = collect($result['standings'])->firstWhere('isLeader', true);

                return [$winner['name'] ?? null, $winner['points'] ?? null];
            }, $shown),
        );
        $this->assertArrayNotHasKey('tasks', $shown[0]['standings'][0]);
    }

    public function test_a_household_of_this_month_has_no_past_months(): void
    {
        $this->closeAt('2027-01-31T23:59:59Z');

        $this->actingAs($this->admin->user)->get(route('results'))->assertInertia(fn (Assert $page) => $page
            ->component('leaderboard/Months')
            ->where('results', []));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('lastResult', null));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function ends(): array
    {
        return [
            'winter' => ['Europe/Lisbon', '2027-02-01T00:00:00Z', '2027-01-01'],
            'the month March changes the clock' => ['Europe/Lisbon', '2027-03-31T23:00:00Z', '2027-03-01'],
            'summer' => ['Europe/Lisbon', '2027-07-31T23:00:00Z', '2027-07-01'],
            'the month October changes the clock' => ['Europe/Lisbon', '2027-11-01T00:00:00Z', '2027-10-01'],
            'the Azores in October' => ['Atlantic/Azores', '2027-11-01T01:00:00Z', '2027-10-01'],
            'half an hour off' => ['Asia/Kolkata', '2027-01-31T18:30:00Z', '2027-01-01'],
            'the end of the year' => ['Europe/Lisbon', '2028-01-01T00:00:00Z', '2027-12-01'],
        ];
    }

    #[DataProvider('ends')]
    public function test_a_month_closes_at_midnight_in_the_timezone_of_the_household(string $timezone, string $end, string $month): void
    {
        $this->household->update(['timezone' => $timezone]);

        $this->closeAt(Carbon::parse($end)->subSecond()->toIso8601String());
        $this->assertFalse($this->results()->where('month', $month)->exists());

        $this->closeAt($end);
        $this->assertSame($month, $this->results()->max('month'));
    }

    public function test_one_run_follows_the_clock_of_each_household(): void
    {
        $this->household->update(['timezone' => 'Atlantic/Azores']);
        $this->other->household->update(['timezone' => 'Pacific/Auckland']);
        $lisbon = Member::factory()->admin()->create()->household;
        $months = fn (): array => array_map(
            fn (Household $household): int => $household->monthResults()->count(),
            [$this->other->household, $lisbon, $this->household],
        );

        $this->closeAt('2027-01-31T10:59:59Z');
        $this->assertSame([0, 0, 0], $months());
        $this->closeAt('2027-01-31T11:00:00Z');
        $this->assertSame([1, 0, 0], $months());
        $this->closeAt('2027-02-01T00:30:00Z');
        $this->assertSame([1, 1, 0], $months());
        $this->closeAt('2027-02-01T01:00:00Z');
        $this->assertSame([1, 1, 1], $months());
    }

    public function test_closing_again_changes_nothing(): void
    {
        $this->done($this->ana, $this->bathroom);
        $this->closeAt('2027-02-01T00:00:00Z');
        $before = $this->rows();

        // Straight into the table, as no request could.
        $this->done($this->rui, $this->bathroom);
        $this->done($this->rui, $this->bathroom);
        $this->closeAt('2027-02-01T01:00:00Z');
        $this->actingAs($this->admin->user)->get(route('dashboard'))->assertOk();
        $this->closeAt('2027-02-20T01:00:00Z');

        $this->assertSame($before, $this->rows());
    }

    public function test_two_requests_at_once_give_one_result(): void
    {
        Log::spy();
        $this->done($this->ana, $this->bathroom);
        $this->travelTo(Carbon::parse('2027-02-01T00:00:00Z'));

        // The command closes the month while this request waits for the lock.
        $this->whenLocking(fn () => $this->artisan('months:close')->run());
        $this->actingAs($this->ana->user)->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('lastResult.standings.0.name', 'Ana'));

        $this->assertSame(1, $this->results()->count());
        // Not even a refusal of the unique index.
        Log::shouldNotHaveReceived('error');
    }

    public function test_the_database_refuses_a_second_result(): void
    {
        MonthResult::factory()->for($this->household)->create();
        // Another household has its own.
        MonthResult::factory()->for($this->other->household)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        MonthResult::factory()->for($this->household)->create();
    }

    public function test_sqlite_transactions_wait_for_each_other(): void
    {
        // `lockForUpdate()` does nothing there, so the lock is the transaction.
        $this->assertSame('IMMEDIATE', config('database.connections.sqlite.transaction_mode'));
    }

    public function test_a_record_that_waited_past_midnight_does_not_land_in_the_closed_month(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31T23:59:59Z'));
        $this->whenLocking($this->midnight(...));
        $this->mark($this->ana)->assertSessionHasNoErrors();

        $this->assertSame('2027-02-01', $this->household->completions()->sole()->done_on);
        $this->assertFinal($this->results()->sole(), [['Ana', 0, false], ['Pedro', 0, false], ['Rui', 0, false]]);
    }

    public function test_an_earlier_day_that_waited_past_midnight_is_refused(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31T23:59:59Z'));
        $this->whenLocking($this->midnight(...));
        $this->mark($this->ana, '2027-01-31')->assertSessionHasErrors(['done_on' => __('completion.day_month_closed')]);

        $this->assertDatabaseEmpty('completions');
    }

    public function test_a_removal_that_waited_past_midnight_is_refused(): void
    {
        $completion = $this->done($this->ana, $this->dishes);
        $this->travelTo(Carbon::parse('2027-01-31T23:59:59Z'));
        $this->whenLocking($this->midnight(...));
        $this->remove($completion)->assertSessionHasErrors(['completion' => __('completion.remove_month_closed')]);

        $this->assertNotSoftDeleted($completion);
        $this->assertSame(3, $this->results()->sole()->standings[0]['points']);
    }

    public function test_a_prize_that_waited_past_midnight_is_refused(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31T23:59:59Z'));
        $this->whenLocking($this->midnight(...));
        $this->setPrize('Gelado')->assertSessionHasErrors(['description' => __('prize.month_not_open')]);

        $this->assertDatabaseEmpty('monthly_prizes');
        $this->assertNull($this->results()->sole()->prize);
    }

    public function test_a_month_with_a_result_takes_no_changes_even_when_the_clock_is_behind(): void
    {
        $completion = $this->done($this->ana, $this->dishes);
        MonthResult::factory()->for($this->household)->create();

        $this->assertJanuaryTakesNoChanges($completion);
        $this->mark($this->ana)->assertSessionHasErrors('done_on');
        $this->assertSame(1, $this->household->completions()->count());
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('earlierDays', []));
    }

    public function test_a_month_that_ended_takes_no_changes_before_it_is_closed(): void
    {
        $completion = $this->done($this->ana, $this->dishes, '2027-01-31');
        $failing = true;
        $this->failClosing($this->household, $failing);
        Log::spy();
        $this->travelTo(Carbon::parse('2027-02-01T00:00:00Z'));

        // The pages still open.
        $this->actingAs($this->ana->user)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('lastResult', null));
        $this->assertJanuaryTakesNoChanges($completion);
        $this->assertSame(0, $this->results()->count());

        // The next request tries again.
        $failing = false;
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('lastResult.standings.0.points', 3));
    }

    public function test_one_household_that_fails_does_not_stop_the_others(): void
    {
        $failing = true;
        $this->failClosing($this->household, $failing);
        Log::spy();
        $this->travelTo(Carbon::parse('2027-03-01T00:00:00Z'));

        $this->artisan('months:close')->assertFailed()->run();

        $this->assertSame(0, $this->results()->count());
        $this->assertSame(2, $this->other->household->monthResults()->count());
        // Without the message, which can have names in it.
        Log::shouldHaveReceived('error')->once()->with('The months of a household could not be closed.', [
            'household_id' => $this->household->id,
            'exception' => RuntimeException::class,
        ]);

        $failing = false;
        $this->artisan('months:close')->assertSuccessful()->run();
        $this->assertSame(2, $this->results()->count());
    }

    public function test_a_removed_member_and_one_without_an_account_can_win(): void
    {
        $this->done($this->ana, $this->bathroom);
        $this->done($this->rui, $this->bathroom);
        $this->done($this->admin, $this->dishes);
        $color = $this->ana->color->value;
        $this->actingAs($this->admin->user)->delete(route('member.destroy', $this->ana))->assertSessionHasNoErrors();
        $this->closeAt('2027-02-01T00:00:00Z');

        $result = $this->results()->sole();
        $this->assertFinal($result, [['Ana', 8, true], ['Rui', 8, true], ['Pedro', 3, false]]);
        $this->assertTrue($result->standings[0]['isRemoved']);
        $this->assertSame($color, $result->standings[0]['color']);
    }

    public function test_a_month_closed_late_has_the_members_it_ended_with(): void
    {
        $this->done($this->ana, $this->dishes);
        // Left without points before the end, so not in it.
        Member::factory()->for($this->household)->create(['name' => 'Zé', 'removed_at' => now()]);
        $this->travelTo(Carbon::parse('2027-01-31T23:59:59Z'));
        Member::factory()->for($this->household)->create(['name' => 'Bia']);
        // Joined at the first moment of February.
        $this->travelTo(Carbon::parse('2027-02-01T00:00:00Z'));
        Member::factory()->for($this->household)->create(['name' => 'Eva']);
        // Left in February, so January still has them.
        $this->travelTo(Carbon::parse('2027-02-03T09:00:00Z'));
        $this->rui->update(['removed_at' => now()]);

        $this->closeAt('2027-03-05T09:00:00Z');

        [$january, $february] = $this->results()->orderBy('month')->get()->all();
        $this->assertFinal($january, [['Ana', 3, true], ['Bia', 0, false], ['Pedro', 0, false], ['Rui', 0, false]]);
        $this->assertSame([false, false, false, false], array_column($january->standings, 'isRemoved'));
        $this->assertFinal($february, [['Ana', 0, false], ['Bia', 0, false], ['Eva', 0, false], ['Pedro', 0, false]]);
    }

    public function test_the_first_change_of_a_month_comes_after_closing_the_last(): void
    {
        $this->done($this->ana, $this->dishes);
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));

        // Nobody opened a page yet, and the scheduler does not run.
        $this->actingAs($this->admin->user)
            ->patch(route('member.update', $this->ana), ['name' => 'Ana Maria'])->assertSessionHasNoErrors();

        $this->assertSame('Ana Maria', $this->ana->refresh()->name);
        $this->assertSame('Ana', $this->results()->sole()->standings[0]['name']);
    }

    public function test_a_closed_month_reads_the_same_after_every_later_change(): void
    {
        $this->prize('Chocolates');
        $this->done($this->ana, $this->bathroom);
        $this->done($this->rui, $this->dishes);
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));
        $this->actingAs($this->admin->user);
        $read = fn (): array => [
            $this->get(route('results'))->inertiaProps('results'),
            $this->get(route('dashboard'))->inertiaProps('lastResult'),
            $this->rows(),
        ];
        $before = $read();

        $this->patch(route('member.update', $this->ana), ['name' => 'Ana Maria'])->assertSessionHasNoErrors();
        $this->ana->refresh()->update(['color' => 'gray', 'emoji' => '🦊']);
        $this->patch(route('task.update', $this->bathroom), ['name' => 'Banho', 'emoji' => '🛁', 'points' => 50, 'interval_days' => 7])
            ->assertSessionHasNoErrors();
        $this->put(route('prize.update', '2027-02'), ['description' => 'Gelado'])->assertSessionHasNoErrors();
        $this->household->prizes()->where('month', '2027-01-01')->update(['description' => 'Pizza']);
        $user = User::factory()->create();
        $invitation = Invitation::factory()->from($this->admin)->create(['member_id' => $this->rui->id]);
        $this->assertTrue(app(AcceptInvitation::class)->handle($invitation, $user));
        $this->delete(route('member.destroy', $this->ana))->assertSessionHasNoErrors();

        $this->assertSame($before, $read());
    }

    public function test_a_result_cannot_be_changed_or_deleted(): void
    {
        $result = MonthResult::factory()->for($this->household)->create();

        foreach ([fn () => $result->update(['prize' => 'Pizza']), fn () => $result->delete()] as $change) {
            try {
                $change();
                $this->fail('The result changed.');
            } catch (LogicException) {
                $this->assertNull($this->results()->sole()->prize);
            }
        }

        $admin = Gate::forUser($this->admin->user);
        $this->assertTrue($admin->allows('view', $result));
        $this->assertTrue($admin->denies('create', MonthResult::class));
        $this->assertTrue($admin->denies('update', $result));
        $this->assertTrue($admin->denies('delete', $result));
    }

    public function test_a_household_with_results_can_be_deleted(): void
    {
        MonthResult::factory()->for($this->household)->create();
        $this->household->delete();

        $this->assertDatabaseEmpty('month_results');
    }

    public function test_today_shows_the_result_for_seven_days(): void
    {
        $this->actingAs($this->ana->user);

        foreach (['2027-02-01T00:00:00Z' => '2027-01', '2027-02-07T23:59:59Z' => '2027-01', '2027-02-08T00:00:00Z' => null, '2027-03-01T00:00:00Z' => '2027-02'] as $now => $month) {
            $this->travelTo(Carbon::parse($now));
            $this->assertSame($month, $this->get(route('dashboard'))->inertiaProps('lastResult')['month'] ?? null, $now);
        }
    }

    public function test_each_member_dismisses_the_result_for_themselves(): void
    {
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));
        $this->artisan('months:close')->run();
        $january = $this->results()->sole();

        // Twice, as with a double tap.
        foreach ([1, 2] as $time) {
            $this->dismiss($january, $this->ana)->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();
        }
        $this->assertAnnounced($this->ana, null);
        $this->assertAnnounced($this->admin, '2027-01');
        $this->actingAs($this->ana->user)->get(route('results'))
            ->assertInertia(fn (Assert $page) => $page->has('results', 1));

        // The next month shows again, and an old page does not bring it back.
        $this->travelTo(Carbon::parse('2027-03-01T09:00:00Z'));
        $this->assertAnnounced($this->ana, '2027-02');
        $this->dismiss($this->results()->where('month', '2027-02-01')->sole(), $this->ana);
        $this->dismiss($january, $this->ana);
        $this->assertAnnounced($this->ana, null);
    }

    public function test_the_next_person_in_a_place_sees_the_result(): void
    {
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));
        $this->artisan('months:close')->run();
        $this->dismiss($this->results()->sole(), $this->ana);
        // The account is deleted and the member stays, as in `DeleteAccount`.
        $this->ana->user?->delete();
        $invitation = Invitation::factory()->from($this->admin)->create(['member_id' => $this->ana->id]);
        $this->assertTrue(app(AcceptInvitation::class)->handle($invitation, User::factory()->create()));

        $this->assertAnnounced($this->ana->refresh(), '2027-01');
    }

    public function test_the_results_of_another_household_are_out_of_reach(): void
    {
        $this->prize('Chocolates');
        $this->done($this->ana, $this->bathroom);
        $this->closeAt('2027-02-01T09:00:00Z');
        $result = $this->results()->sole();
        $foreign = ['household' => $this->household->id, 'household_id' => $this->household->id, 'result' => $result->id];

        $this->actingAs($this->other->user);
        foreach (['results' => 'results.0', 'dashboard' => 'lastResult'] as $page => $prop) {
            $this->get(route($page, $foreign))
                ->assertInertia(fn (Assert $props) => $props
                    ->where("{$prop}.standings.0.id", $this->other->id)
                    ->has("{$prop}.standings", 1))
                ->assertDontSee('Chocolates');
        }
        $this->get(route('results', $foreign))->assertInertia(fn (Assert $props) => $props->has('results', 1));

        $this->dismiss($result, $this->other)->assertNotFound();
        $this->assertNull($this->other->refresh()->dismissed_month);
        $this->assertSame(404, Gate::forUser($this->other->user)->inspect('view', $result)->status());
        $this->assertSame(404, Gate::forUser($this->other->user)->inspect('update', $result)->status());
        $this->post('/results/999999/dismissal')->assertNotFound();
    }

    public function test_guests_and_people_without_a_household_are_sent_away(): void
    {
        $result = MonthResult::factory()->for($this->household)->create();

        $this->get(route('results'))->assertRedirect(route('login'));
        $this->post(route('result.dismiss', $result))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('results'))->assertRedirect(route('household.create'));
        $this->post(route('result.dismiss', $result))->assertNotFound();
    }

    public function test_the_command_runs_every_hour(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event): bool => str_contains((string) $event->command, 'months:close'));

        $this->assertSame(['0 * * * *'], $events->pluck('expression')->values()->all());
    }

    private function closeAt(string $now): void
    {
        $this->travelTo(Carbon::parse($now));
        $this->artisan('months:close')->assertSuccessful()->run();
    }

    /**
     * Midnight passes and another request closes the month.
     */
    private function midnight(): void
    {
        $this->travelTo(Carbon::parse('2027-02-01T00:00:00Z'));
        $this->assertSame(1, app(MonthCloser::class)->close($this->household));
    }

    /**
     * Run something once, just before the next request gets the lock of the
     * household, as if the request had waited for it.
     */
    private function whenLocking(Closure $callback): void
    {
        $ran = false;
        $locked = false;
        DB::connection()->beforeStartingTransaction(function () use (&$ran, $callback): void {
            if (! $ran) {
                $ran = true;
                $callback();
            }
        });
        DB::listen(function (QueryExecuted $query) use (&$locked): void {
            $locked = $locked || trim($query->sql) === 'select * from "households" where "households"."id" = ? limit 2';
        });
        $this->beforeApplicationDestroyed(function () use (&$ran, &$locked): void {
            $this->assertTrue($ran && $locked, 'The household was not locked.');
        });
    }

    private function failClosing(Household $household, bool &$failing): void
    {
        MonthResult::creating(function (MonthResult $result) use ($household, &$failing): void {
            if ($failing && $result->household_id === $household->id) {
                throw new RuntimeException('Ana broke it');
            }
        });
    }

    private function assertJanuaryTakesNoChanges(Completion $completion): void
    {
        $this->mark($this->ana, '2027-01-19')->assertSessionHasErrors('done_on');
        $this->mark($this->ana, '2027-01-31')->assertSessionHasErrors('done_on');
        $this->remove($completion)->assertSessionHasErrors('completion');
        $this->setPrize('Gelado')->assertSessionHasErrors('description');

        $this->assertSame([$completion->id], $this->household->completions()->pluck('id')->all());
        $this->assertDatabaseEmpty('monthly_prizes');
    }

    private function assertAnnounced(Member $viewer, ?string $month): void
    {
        $result = $this->actingAs($viewer->user()->sole())->get(route('dashboard'))->assertOk()->inertiaProps('lastResult');

        $this->assertSame($month, $result['month'] ?? null);
    }

    /**
     * @param  list<array{string, int, bool}>  $expected  Name, points and whether they won.
     */
    private function assertFinal(MonthResult $result, array $expected): void
    {
        $this->assertSame($expected, array_map(
            fn (array $standing): array => [$standing['name'], $standing['points'], $standing['isLeader']],
            $result->standings,
        ));
    }

    private function results(): mixed
    {
        return $this->household->monthResults();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return DB::table('month_results')->where('household_id', $this->household->id)->where('month', '2027-01-01')
            ->get()->map(fn (object $row): array => (array) $row)->all();
    }

    private function mark(Member $member, ?string $day = null): TestResponse
    {
        return $this->actingAs($member->user)->post(route('completion.store', $this->dishes), [
            'idempotency_key' => Str::random(32), 'done_on' => $day,
        ]);
    }

    private function remove(Completion $completion): TestResponse
    {
        return $this->actingAs($this->admin->user)->delete(route('completion.destroy', $completion));
    }

    private function setPrize(string $description): TestResponse
    {
        return $this->actingAs($this->admin->user)->put(route('prize.update', '2027-01'), ['description' => $description]);
    }

    private function dismiss(MonthResult $result, Member $by): TestResponse
    {
        return $this->actingAs($by->user)->post(route('result.dismiss', $result));
    }

    private function prize(string $description, string $month = '2027-01-01'): void
    {
        MonthlyPrize::factory()->by($this->admin)->create(compact('description', 'month'));
    }

    private function done(Member $member, Task $task, string $day = '2027-01-20'): Completion
    {
        return Completion::factory()->by($member, $task)->create(['done_on' => $day]);
    }
}
