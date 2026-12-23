<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Household;
use App\Models\Member;
use App\Models\MonthlyPrize;
use App\Models\MonthResult;
use App\Models\Task;
use App\Models\User;
use App\Support\CompletionReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The recap of a closed month, and who led each day.
 */
class MonthRecapTest extends TestCase
{
    use RefreshDatabase;

    private Member $pedro;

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

        $this->travelTo(Carbon::parse('2027-01-02T09:30:00Z'));

        [$this->pedro, $this->other] = $this->createTwoHouseholds();
        $this->household = $this->pedro->household;
        $this->pedro->update(['name' => 'Pedro']);
        $this->ana = Member::factory()->for($this->household)->create(['name' => 'Ana']);
        $this->rui = Member::factory()->withoutAccount()->for($this->household)->create(['name' => 'Rui', 'emoji' => '🦊']);
        $this->dishes = Task::factory()->for($this->household)->create(['name' => 'Lavar a loiça', 'emoji' => '🍽️', 'points' => 3]);
        $this->bathroom = Task::factory()->for($this->household)->create(['name' => 'Limpar a casa de banho', 'emoji' => null, 'points' => 8]);
    }

    public function test_the_recap_has_the_numbers_of_the_month(): void
    {
        MonthlyPrize::factory()->by($this->pedro)->create(['description' => 'Chocolates', 'month' => '2027-01-01']);
        // Ana 17 points with 4 tasks, Rui 11 with 2, Pedro none.
        $this->done($this->ana, $this->dishes, '2027-01-01');
        $this->done($this->ana, $this->bathroom, '2027-01-12');
        $this->done($this->ana, $this->dishes, '2027-01-12');
        $this->done($this->ana, $this->dishes, '2027-01-31');
        $this->done($this->rui, $this->bathroom, '2027-01-12');
        $this->done($this->rui, $this->dishes, '2027-01-31');
        // Undone, so it does not count, and one of the next month.
        $this->done($this->pedro, $this->bathroom, '2027-01-20')->delete();
        $this->done($this->pedro, $this->bathroom, '2027-02-01');

        $recap = $this->recap($this->ana);

        $this->assertSame('2027-01', $recap['result']['month']);
        $this->assertSame('Chocolates', $recap['result']['prize']);
        $this->assertSame([
            ['Ana', 17, 4, true, ['day' => '2027-01-12', 'points' => 11]],
            ['Rui', 11, 2, false, ['day' => '2027-01-12', 'points' => 8]],
            ['Pedro', 0, 0, false, null],
        ], array_map(
            fn (array $row): array => [$row['name'], $row['points'], $row['taskCount'], $row['isLeader'], $row['bestDay']],
            $recap['result']['standings'],
        ));
        $this->assertArrayNotHasKey('tasks', $recap['result']['standings'][0]);
        $this->assertSame(6, $recap['taskCount']);
        $this->assertSame([
            'mostDone' => ['count' => 4, 'tasks' => [
                ['id' => $this->dishes->id, 'name' => 'Lavar a loiça', 'emoji' => '🍽️'],
            ]],
            'bestDay' => ['points' => 11, 'days' => [['memberId' => $this->ana->id, 'day' => '2027-01-12']]],
            'mostValuable' => ['points' => 8, 'tasks' => [
                ['id' => $this->bathroom->id, 'name' => 'Limpar a casa de banho', 'emoji' => null, 'memberIds' => [$this->ana->id, $this->rui->id]],
            ]],
            'busiestDay' => ['count' => 3, 'points' => 19, 'days' => ['2027-01-12']],
        ], $recap['highlights']);
        $this->assertSame([
            ['day' => '2027-01-01', 'leaders' => [$this->ana->id]],
            ['day' => '2027-01-12', 'leaders' => [$this->ana->id]],
            ['day' => '2027-01-31', 'leaders' => [$this->ana->id, $this->rui->id]],
        ], $recap['days']);
        $this->assertNull($recap['previous']);
    }

    public function test_the_highlights_have_everything_that_ties(): void
    {
        $this->done($this->rui, $this->bathroom, '2027-01-05');
        $this->done($this->ana, $this->bathroom, '2027-01-09');
        $this->done($this->pedro, $this->dishes, '2027-01-10');
        $this->done($this->pedro, $this->dishes, '2027-01-11');

        $recap = $this->recap($this->ana);

        $this->assertSame([true, true, false], array_column($recap['result']['standings'], 'isLeader'));
        $this->assertSame(['Lavar a loiça', 'Limpar a casa de banho'], array_column($recap['highlights']['mostDone']['tasks'], 'name'));
        $this->assertSame([
            ['memberId' => $this->rui->id, 'day' => '2027-01-05'],
            ['memberId' => $this->ana->id, 'day' => '2027-01-09'],
        ], $recap['highlights']['bestDay']['days']);
        $this->assertSame([$this->rui->id, $this->ana->id], $recap['highlights']['mostValuable']['tasks'][0]['memberIds']);
        // One task on every day, so the points decide.
        $this->assertSame(['count' => 1, 'points' => 8, 'days' => ['2027-01-05', '2027-01-09']], $recap['highlights']['busiestDay']);
    }

    public function test_the_most_valuable_task_counts_its_bonus(): void
    {
        $this->done($this->ana, $this->bathroom, '2027-01-05');
        Completion::factory()->by($this->rui, $this->dishes)
            ->create(['done_on' => '2027-01-06', 'points' => 10, 'bonus_points' => 7]);

        $valuable = $this->recap($this->ana)['highlights']['mostValuable'];

        $this->assertSame(10, $valuable['points']);
        $this->assertSame(['Lavar a loiça'], array_column($valuable['tasks'], 'name'));
    }

    public function test_a_month_without_records_has_a_short_recap(): void
    {
        $this->done($this->ana, $this->dishes, '2027-01-05')->delete();

        $recap = $this->recap($this->ana);

        $this->assertNull($recap['highlights']);
        $this->assertSame([], $recap['days']);
        $this->assertSame(0, $recap['taskCount']);
        $this->assertCount(3, $recap['result']['standings']);
    }

    public function test_a_household_of_one_has_a_recap(): void
    {
        $task = Task::factory()->for($this->other->household)->create();
        $this->done($this->other, $task, '2027-01-05');

        $recap = $this->recap($this->other);

        $this->assertSame([[$this->other->id, true, 1]], array_map(
            fn (array $row): array => [$row['id'], $row['isLeader'], $row['taskCount']],
            $recap['result']['standings'],
        ));
        $this->assertSame([['day' => '2027-01-05', 'leaders' => [$this->other->id]]], $recap['days']);
    }

    public function test_each_member_is_compared_with_their_own_month_before(): void
    {
        $this->done($this->ana, $this->bathroom, '2027-01-05');
        $this->done($this->ana, $this->dishes, '2027-01-05');
        $this->done($this->pedro, $this->dishes, '2027-01-05');
        $this->travelTo(Carbon::parse('2027-02-10T09:00:00Z'));
        $eva = Member::factory()->for($this->household)->create(['name' => 'Eva']);

        $previous = fn (Member $viewer): ?array => $this->recap($viewer, '2027-02-01')['previous'];

        $this->assertSame(['month' => '2027-01', 'points' => 11, 'taskCount' => 2], $previous($this->ana));
        $this->assertSame(['month' => '2027-01', 'points' => 3, 'taskCount' => 1], $previous($this->pedro));
        // Joined in February.
        $this->assertNull($previous($eva));
        // And is not in January.
        $this->assertNotContains($eva->id, array_column($this->recap($eva, '2027-01-01')['result']['standings'], 'id'));
    }

    public function test_the_recap_reads_the_same_after_every_later_change(): void
    {
        $this->done($this->ana, $this->bathroom, '2027-01-05');
        $this->done($this->rui, $this->dishes, '2027-01-05');
        $before = $this->recap($this->pedro);

        $this->actingAs($this->pedro->user);
        $this->patch(route('member.update', $this->ana), ['name' => 'Ana Maria'])->assertSessionHasNoErrors();
        $this->ana->refresh()->update(['color' => 'gray', 'emoji' => '🐢']);
        $this->patch(route('task.update', $this->bathroom), ['name' => 'Banho', 'emoji' => '🛁', 'points' => 50, 'interval_days' => 7])
            ->assertSessionHasNoErrors();
        $this->delete(route('member.destroy', $this->ana))->assertSessionHasNoErrors();
        $this->household->update(['timezone' => 'Pacific/Auckland']);
        Member::factory()->for($this->household)->create(['name' => 'Eva']);
        $this->done($this->pedro, $this->bathroom, '2027-02-01');
        $this->travelTo(Carbon::parse('2027-04-10T09:00:00Z'));

        $this->assertSame($before, $this->recap($this->pedro));
    }

    public function test_the_recap_opens_from_the_result_and_from_each_past_month(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01T09:00:00Z'));
        $this->actingAs($this->ana->user);

        $ids = array_column($this->get(route('results'))->inertiaProps('results'), 'id');
        $this->assertCount(2, $ids);
        $this->assertSame($ids[0], $this->get(route('dashboard'))->inertiaProps('lastResult')['id']);

        foreach ($ids as $id) {
            $this->get(route('result.show', $id))->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('leaderboard/Recap'));
        }
    }

    public function test_the_recap_of_another_household_is_out_of_reach(): void
    {
        $this->done($this->ana, $this->bathroom, '2027-01-05');
        $this->recap($this->ana);
        $result = $this->household->monthResults()->sole();

        $this->actingAs($this->other->user)->get(route('result.show', $result))->assertNotFound();
        $this->get('/leaderboard/months/999999')->assertNotFound();

        // Their own month has none of these records.
        $this->assertNull($this->recap($this->other)['highlights']);
    }

    public function test_guests_and_people_without_a_household_are_sent_away(): void
    {
        $result = MonthResult::factory()->for($this->household)->create();

        $this->get(route('result.show', $result))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('result.show', $result))->assertNotFound();
    }

    public function test_the_most_points_lead_a_day_and_ties_share_it(): void
    {
        $this->assertSame([
            ['day' => '2027-01-01', 'leaders' => [7]],
            ['day' => '2027-01-02', 'leaders' => [4, 9]],
            ['day' => '2027-01-03', 'leaders' => [4, 7, 9]],
        ], CompletionReport::dayLeaders([
            '2027-01-01' => [4 => 3, 7 => 8],
            '2027-01-02' => [4 => 8, 7 => 3, 9 => 8],
            '2027-01-03' => [4 => 3, 7 => 3, 9 => 3],
            '2027-01-04' => [4 => 0],
        ]));
        $this->assertSame([], CompletionReport::dayLeaders([]));
    }

    public function test_a_busy_month_takes_no_more_queries_than_a_quiet_one(): void
    {
        $this->done($this->ana, $this->dishes, '2027-01-05');
        $this->recap($this->ana);
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->recap($this->ana);

            return count(DB::getQueryLog());
        };
        $quiet = $count();

        foreach (range(1, 31) as $day) {
            $this->done($this->rui, $this->bathroom, sprintf('2027-01-%02d', $day));
        }

        $this->assertSame($quiet, $count());
    }

    /**
     * Close the month if needed and read its recap as a member.
     *
     * @return array<string, mixed>
     */
    private function recap(Member $viewer, string $month = '2027-01-01'): array
    {
        $after = Carbon::parse($month)->addMonth()->addHours(9);

        if (now()->lessThan($after)) {
            $this->travelTo($after);
        }

        $this->artisan('months:close')->assertSuccessful()->run();
        $result = $viewer->household->monthResults()->where('month', $month)->sole();
        $props = $this->actingAs($viewer->user()->sole())->get(route('result.show', $result))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('leaderboard/Recap'))
            ->inertiaProps();

        return array_intersect_key($props, array_flip(['result', 'taskCount', 'highlights', 'days', 'previous']));
    }

    private function done(Member $member, Task $task, string $day): Completion
    {
        return Completion::factory()->by($member, $task)->create(['done_on' => $day]);
    }
}
