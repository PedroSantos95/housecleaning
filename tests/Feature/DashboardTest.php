<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    private Member $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-05T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_tasks_are_grouped_by_when_they_are_due(): void
    {
        $this->dueOn('2027-01-02', ['name' => 'Três dias', 'emoji' => '🪴', 'points' => 2]);
        $this->dueOn('2027-01-04', ['name' => 'Ontem']);
        $this->dueOn('2027-01-05', ['name' => 'Hoje']);
        $this->dueOn('2027-01-06', ['name' => 'Amanhã']);
        $this->dueOn('2027-01-12', ['name' => 'Sete dias']);
        $this->dueOn('2027-01-13', ['name' => 'Oito dias']);
        $this->dueOn('2027-01-02', ['name' => 'Desativada', 'active' => false]);

        $this->assertGroups(['Três dias', 'Ontem'], ['Hoje'], ['Amanhã', 'Sete dias']);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('today', '2027-01-05')
            ->where('hasTasks', true)
            ->has('groups.overdue.0', fn (Assert $task) => $task
                ->whereType('id', 'integer')
                ->where('name', 'Três dias')
                ->where('emoji', '🪴')
                ->where('points', 2)
                ->where('bonus_points', 0)
                ->where('next_due_on', '2027-01-02')));
    }

    public function test_a_group_has_the_oldest_first_and_then_the_most_points(): void
    {
        $this->dueOn('2027-01-04', ['name' => 'Recente', 'points' => 100]);
        $this->dueOn('2027-01-03', ['name' => 'Poucos', 'points' => 2]);
        $this->dueOn('2027-01-03', ['name' => 'Muitos', 'points' => 10]);
        $this->dueOn('2027-01-03', ['name' => 'Árvore', 'points' => 2]);

        $this->assertGroups(['Muitos', 'Árvore', 'Poucos', 'Recente'], [], []);
    }

    public function test_a_marked_task_moves_to_its_new_place(): void
    {
        $daily = $this->dueOn('2027-01-05', ['name' => 'Diária', 'interval_days' => 1]);
        $weekly = $this->dueOn('2027-01-02', ['name' => 'Semanal', 'interval_days' => 7]);
        $monthly = $this->dueOn('2027-01-02', ['name' => 'Mensal', 'interval_days' => 30]);
        $this->assertGroups(['Mensal', 'Semanal'], ['Diária'], []);

        foreach ([$daily, $weekly, $monthly] as $task) {
            $this->from(route('dashboard'))
                ->post(route('completion.store', $task), ['idempotency_key' => Str::random(32)])
                ->assertRedirect(route('dashboard'))
                ->assertInertiaFlash('toast.type', 'success');
        }

        $this->assertGroups([], [], ['Diária', 'Semanal']);
    }

    /**
     * The same instant is 1 August in Lisbon and 31 July in the Azores.
     *
     * @return array<string, array{string, list<string>, list<string>}>
     */
    public static function timezones(): array
    {
        return [
            'Lisbon' => ['Europe/Lisbon', ['Agosto'], []],
            'the Azores' => ['Atlantic/Azores', [], ['Agosto']],
        ];
    }

    /**
     * @param  list<string>  $today
     * @param  list<string>  $upcoming
     */
    #[DataProvider('timezones')]
    public function test_the_groups_follow_the_day_in_the_household(string $timezone, array $today, array $upcoming): void
    {
        $this->admin->household->update(['timezone' => $timezone]);
        $this->dueOn('2027-08-01', ['name' => 'Agosto']);
        $this->travelTo(Carbon::parse('2027-07-31T23:30:00Z'));

        $this->assertGroups([], $today, $upcoming);
    }

    public function test_a_household_without_active_tasks_says_who_can_create_them(): void
    {
        $this->dueOn('2027-01-02', ['active' => false]);

        foreach ([[$this->admin, true], [$this->ana, false]] as [$member, $canManage]) {
            $this->actingAs($member->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
                ->where('hasTasks', false)
                ->where('canManage', $canManage)
                ->where('groups', ['overdue' => [], 'today' => [], 'upcoming' => []]));
        }
    }

    public function test_a_household_with_nothing_due_soon_still_has_tasks(): void
    {
        $this->dueOn('2027-03-01');

        $this->assertGroups([], [], []);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('hasTasks', true));
    }

    public function test_another_household_sees_none_of_the_tasks_and_cannot_mark_them(): void
    {
        $task = $this->dueOn('2027-01-02');

        $this->actingAs($this->other->user)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('hasTasks', false)
            ->where('groups', ['overdue' => [], 'today' => [], 'upcoming' => []]));
        $this->from(route('dashboard'))
            ->post(route('completion.store', $task), ['idempotency_key' => Str::random(32)])
            ->assertNotFound();

        $this->assertDatabaseCount('completions', 1);
    }

    public function test_the_page_takes_the_same_queries_for_any_number_of_tasks(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('dashboard'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->actingAs($this->ana->user);
        $this->dueOn('2027-01-02');
        Task::factory()->for($this->admin->household)->create();
        $before = $count();

        foreach (range(1, 4) as $number) {
            $this->dueOn('2027-01-05');
            Task::factory()->for($this->admin->household)->create();
        }

        $this->assertSame($before, $count());
    }

    /**
     * A task that was last done so that it is due on this day.
     *
     * @param  array<string, mixed>  $values
     */
    private function dueOn(string $day, array $values = []): Task
    {
        $task = Task::factory()->for($this->admin->household)->create($values);
        Completion::factory()->by($this->admin, $task)->create([
            'done_on' => Carbon::parse($day)->subDays($task->interval_days)->toDateString(),
        ]);

        return $task;
    }

    /**
     * @param  list<string>  $overdue
     * @param  list<string>  $today
     * @param  list<string>  $upcoming
     */
    private function assertGroups(array $overdue, array $today, array $upcoming): void
    {
        $this->actingAs($this->ana->user)->get(route('dashboard'))->assertInertia(function (Assert $page) use ($overdue, $today, $upcoming): void {
            $names = array_map(
                fn (array $tasks): array => array_column($tasks, 'name'),
                $page->toArray()['props']['groups'],
            );

            $this->assertSame(['overdue' => $overdue, 'today' => $today, 'upcoming' => $upcoming], $names);
        });
    }
}
