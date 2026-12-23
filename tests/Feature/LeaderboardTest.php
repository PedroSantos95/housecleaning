<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Support\HouseholdTime;
use App\Support\Leaderboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LeaderboardTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    private Member $rui;

    private Member $other;

    private Task $dishes;

    private Task $bathroom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->admin->update(['name' => 'Pedro']);
        $this->rui = Member::factory()->withoutAccount()->for($this->admin->household)->create(['name' => 'Rui']);
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->dishes = $this->task(['name' => 'Lavar a loiça', 'emoji' => '🍽️', 'points' => 3]);
        $this->bathroom = $this->task(['name' => 'Limpar a casa de banho', 'emoji' => null, 'points' => 8]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('leaderboard'))->assertRedirect(route('login'));
    }

    public function test_members_are_ordered_by_points_and_ties_share_a_position(): void
    {
        $this->member('Zé');
        $this->member('Érica');
        $this->done($this->rui, $this->dishes);
        $this->done($this->admin, $this->bathroom);
        $this->done($this->ana, $this->dishes);

        // The accent does not send Érica to the end.
        $this->assertStandings([
            ['Pedro', 8, 1, true],
            ['Ana', 3, 2, false],
            ['Rui', 3, 2, false],
            ['Érica', 0, 4, false],
            ['Zé', 0, 4, false],
        ]);
    }

    public function test_everyone_tied_at_the_top_leads(): void
    {
        $this->done($this->rui, $this->dishes);
        $this->done($this->ana, $this->dishes);

        $this->assertStandings([['Ana', 3, 1, true], ['Rui', 3, 1, true], ['Pedro', 0, 3, false]]);
    }

    public function test_nobody_leads_a_month_without_records(): void
    {
        $this->done($this->ana, $this->dishes)->delete();

        $this->assertStandings([['Ana', 0, 1, false], ['Pedro', 0, 1, false], ['Rui', 0, 1, false]]);
    }

    public function test_each_member_shows_what_they_did(): void
    {
        $this->done($this->ana, $this->dishes, '2027-01-01');
        $this->done($this->ana, $this->dishes, '2027-01-20');
        $this->done($this->ana, $this->dishes, '2026-12-31');
        $this->done($this->ana, $this->dishes, '2027-01-19')->delete();
        // The total of a record already has the bonus.
        $this->done($this->ana, $this->bathroom, '2027-01-03', ['points' => 11, 'bonus_points' => 3]);
        $this->done($this->rui, $this->dishes);

        $this->actingAs($this->ana->user)->get(route('leaderboard'))->assertInertia(fn (Assert $page) => $page
            ->component('leaderboard/Index')
            ->where('today', '2027-01-20')
            ->has('standings', 3)
            ->where('standings.0', [
                'id' => $this->ana->id,
                'name' => 'Ana',
                'color' => $this->ana->color->value,
                'emoji' => null,
                'points' => 17,
                'position' => 1,
                'isLeader' => true,
                'isRemoved' => false,
                'tasks' => [
                    ['id' => $this->bathroom->id, 'name' => 'Limpar a casa de banho', 'emoji' => null, 'count' => 1, 'points' => 11],
                    ['id' => $this->dishes->id, 'name' => 'Lavar a loiça', 'emoji' => '🍽️', 'count' => 2, 'points' => 6],
                ],
                'streak' => 1,
                'badges' => [],
            ])
            ->where('standings.1.tasks.0.count', 1)
            ->where('standings.2.tasks', []));
    }

    public function test_changing_a_task_leaves_its_past_points_and_names_alone(): void
    {
        $this->done($this->ana, $this->dishes, '2027-01-10');
        $this->dishes->update(['name' => 'Loiça', 'points' => 50]);

        $this->assertTasksOfFirst(['Lavar a loiça', 1, 3]);

        // A later record brings the new name, and the task stays in one row.
        $this->done($this->ana, $this->dishes->refresh());
        $this->assertTasksOfFirst(['Loiça', 2, 53]);
    }

    public function test_the_month_starts_from_zero_in_the_timezone_of_the_household(): void
    {
        $this->travelTo(Carbon::parse('2027-07-31T22:30:00Z'));
        $this->mark($this->ana, $this->dishes);
        $this->assertStandings([['Ana', 3, 1, true], ['Pedro', 0, 2, false], ['Rui', 0, 2, false]]);

        // Already 1 August in Lisbon.
        $this->travelTo(Carbon::parse('2027-07-31T23:30:00Z'));
        $this->assertStandings([['Ana', 0, 1, false], ['Pedro', 0, 1, false], ['Rui', 0, 1, false]]);
        $this->mark($this->admin, $this->bathroom);
        $this->assertStandings([['Pedro', 8, 1, true], ['Ana', 0, 2, false], ['Rui', 0, 2, false]]);

        // The past month still has its own.
        $household = $this->admin->household;
        $july = Leaderboard::standings($household, HouseholdTime::today($household)->subDay());
        $this->assertSame(['Ana' => 3, 'Pedro' => 0, 'Rui' => 0], array_column($july, 'points', 'name'));
    }

    public function test_a_removed_member_stays_in_the_months_with_their_records(): void
    {
        $gone = $this->member('Bia');
        $this->done($this->rui, $this->bathroom);
        $this->done($this->ana, $this->dishes);
        $this->actingAs($this->admin->user);
        foreach ([$this->rui, $gone] as $member) {
            $this->delete(route('member.destroy', $member))->assertSessionHasNoErrors();
        }

        $this->assertStandings([['Rui', 8, 1, true], ['Ana', 3, 2, false], ['Pedro', 0, 3, false]]);
        $this->get(route('leaderboard'))->assertInertia(fn (Assert $page) => $page
            ->where('standings.0.isRemoved', true)
            ->where('standings.0.tasks.0.points', 8)
            ->where('standings.1.isRemoved', false));

        $this->travelTo(Carbon::parse('2027-02-01T09:30:00Z'));
        $this->assertStandings([['Ana', 0, 1, false], ['Pedro', 0, 1, false]]);
    }

    public function test_another_household_never_appears(): void
    {
        $foreignTask = Task::factory()->for($this->other->household)->create(['points' => 90]);
        $this->done($this->other, $foreignTask);
        $this->done($this->ana, $this->dishes);

        $this->assertStandings([['Ana', 3, 1, true], ['Pedro', 0, 2, false], ['Rui', 0, 2, false]]);

        foreach (['leaderboard', 'dashboard'] as $page) {
            // An id in the address changes nothing.
            $this->actingAs($this->other->user)
                ->get(route($page, ['household' => $this->admin->household_id, 'member' => $this->ana->id]))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('standings', 1)
                    ->where('standings.0.id', $this->other->id)
                    ->where('standings.0.points', 90));
        }
    }

    public function test_the_pages_take_the_same_queries_for_any_number_of_members_and_records(): void
    {
        $count = function (string $page): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route($page))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->actingAs($this->ana->user);
        $this->done($this->ana, $this->dishes);
        $before = [$count('leaderboard'), $count('dashboard')];

        foreach (['Bia', 'Zé'] as $name) {
            $member = $this->member($name);
            $this->done($member, $this->dishes);
            $this->done($member, $this->bathroom);
        }

        $this->assertSame($before, [$count('leaderboard'), $count('dashboard')]);
    }

    /**
     * Check both pages, which show the same standings.
     *
     * @param  list<array{string, int, int, bool}>  $expected  Name, points, position and whether they lead.
     */
    private function assertStandings(array $expected): void
    {
        $this->actingAs($this->ana->user);

        foreach (['leaderboard', 'dashboard'] as $page) {
            $this->assertSame($expected, array_map(
                fn (array $standing): array => [
                    $standing['name'], $standing['points'], $standing['position'], $standing['isLeader'],
                ],
                $this->get(route($page))->assertOk()->inertiaProps('standings'),
            ), $page);
        }
    }

    /**
     * @param  array{string, int, int}  $expected  Name, times and points of the only task.
     */
    private function assertTasksOfFirst(array $expected): void
    {
        $tasks = $this->actingAs($this->ana->user)->get(route('leaderboard'))->inertiaProps('standings.0.tasks');

        $this->assertCount(1, $tasks);
        $this->assertSame($expected, [$tasks[0]['name'], $tasks[0]['count'], $tasks[0]['points']]);
    }

    private function mark(Member $member, Task $task): void
    {
        $this->actingAs($member->user)
            ->post(route('completion.store', $task), ['idempotency_key' => Str::random(32)])
            ->assertSessionHasNoErrors();
    }

    private function member(string $name): Member
    {
        return Member::factory()->for($this->admin->household)->create(['name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function task(array $values): Task
    {
        return Task::factory()->for($this->admin->household)->create($values);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function done(Member $member, Task $task, string $day = '2027-01-20', array $values = []): Completion
    {
        return Completion::factory()->by($member, $task)->create(['done_on' => $day, ...$values]);
    }
}
