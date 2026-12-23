<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Models\User;
use App\Support\CompletionReport;
use App\Support\CompletionService;
use App\Support\CurrentHousehold;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompletionTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    private Member $other;

    private Task $dishes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-05T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->dishes = $this->task(['name' => 'Lavar a loiça', 'points' => 3, 'interval_days' => 1]);
    }

    public function test_every_member_earns_the_points_of_what_they_mark(): void
    {
        foreach ([$this->admin, $this->ana] as $member) {
            $this->actingAs($member->user)
                ->from(route('tasks'))
                ->mark($this->dishes)
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('tasks'))
                ->assertInertiaFlash('toast', [
                    'type' => 'success',
                    'message' => 'Ganhou 3 pontos: «Lavar a loiça».',
                    'undo' => Completion::query()->max('id'),
                ]);

            $this->assertDatabaseHas('completions', [
                'household_id' => $this->admin->household_id,
                'task_id' => $this->dishes->id,
                'member_id' => $member->id,
                'logged_by_member_id' => $member->id,
                'task_name' => 'Lavar a loiça',
                'points' => 3,
                'done_on' => '2027-01-05',
            ]);
        }

        $this->assertDatabaseCount('completions', 2);
    }

    public function test_one_point_is_singular(): void
    {
        $this->actingAs($this->ana->user)
            ->mark($this->task(['name' => 'Fazer a cama', 'points' => 1]))
            ->assertInertiaFlash('toast.message', 'Ganhou 1 ponto: «Fazer a cama».');
    }

    public function test_a_task_can_be_marked_again_on_the_same_day(): void
    {
        $this->actingAs($this->ana->user);
        $this->mark($this->dishes);
        $this->mark($this->dishes);

        $this->assertSame([3, 3], DB::table('completions')->where('member_id', $this->ana->id)->pluck('points')->all());
    }

    public function test_a_repeated_request_does_not_record_twice(): void
    {
        $key = Str::random(32);
        $this->actingAs($this->ana->user);

        foreach ([1, 2] as $try) {
            $this->mark($this->dishes, $key)->assertInertiaFlash('toast.type', 'success');
        }
        $this->assertDatabaseCount('completions', 1);

        // Nor after the task was deactivated or the record undone.
        $this->dishes->update(['active' => false]);
        Completion::query()->sole()->delete();
        $this->mark($this->dishes, $key)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('completions', 1);
        $this->assertSame(0, Completion::query()->count());

        // The key belongs to one person and one task.
        $this->mark($this->task(), $key);
        $this->dishes->update(['active' => true]);
        $this->actingAs($this->admin->user)->mark($this->dishes, $key);
        $this->assertDatabaseCount('completions', 3);
    }

    public function test_two_equal_requests_at_the_same_moment_give_one_record(): void
    {
        $key = Str::random(32);
        $raced = false;

        // The other request gets in after this one looked for its record.
        DB::listen(function (QueryExecuted $query) use ($key, &$raced): void {
            if (! $raced && str_starts_with($query->sql, 'select') && in_array($key, $query->bindings, true)) {
                $raced = true;
                DB::table('completions')->insert(
                    Completion::factory()->by($this->ana, $this->dishes)->raw(['idempotency_key' => $key]),
                );
            }
        });

        $this->actingAs($this->ana->user)->mark($this->dishes, $key)->assertInertiaFlash('toast.type', 'success');

        $this->assertTrue($raced);
        $this->assertDatabaseCount('completions', 1);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidKeys(): array
    {
        return [
            'missing' => [null],
            'short' => ['abc'],
            'long' => [str_repeat('a', 65)],
            'list' => [[str_repeat('a', 32)]],
        ];
    }

    #[DataProvider('invalidKeys')]
    public function test_a_request_without_a_proper_key_is_refused(mixed $key): void
    {
        $this->actingAs($this->ana->user)
            ->post(route('completion.store', $this->dishes), ['idempotency_key' => $key])
            ->assertSessionHasErrors(['idempotency_key' => __('common.error')]);

        $this->assertDatabaseCount('completions', 0);
    }

    public function test_a_deactivated_task_cannot_be_marked(): void
    {
        $this->dishes->update(['active' => false]);

        foreach ([$this->admin, $this->ana] as $member) {
            $this->actingAs($member->user)->mark($this->dishes)->assertSessionHasErrors([
                'task' => '«Lavar a loiça» foi desativada e não pode ser marcada.',
            ]);
        }

        $this->assertDatabaseCount('completions', 0);
    }

    public function test_a_task_of_another_household_is_not_found(): void
    {
        $this->actingAs($this->other->user)->mark($this->dishes)->assertNotFound();
        $this->post(route('completion.store', $this->dishes))->assertNotFound();
        $this->post(route('completion.store', 999))->assertNotFound();

        $this->assertDatabaseCount('completions', 0);
    }

    public function test_people_without_a_household_or_an_account_record_nothing(): void
    {
        $this->mark($this->dishes)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->mark($this->dishes)->assertNotFound();

        $this->assertDatabaseCount('completions', 0);
    }

    public function test_what_a_request_says_about_the_record_is_ignored(): void
    {
        $this->actingAs($this->ana->user)->post(route('completion.store', $this->dishes), [
            'idempotency_key' => Str::random(32),
            'logged_by_member_id' => $this->admin->id,
            'household_id' => $this->other->household_id,
            'points' => 100,
        ])->assertSessionHasNoErrors();

        $completion = Completion::query()->sole();
        $this->assertSame(
            [$this->ana->id, $this->ana->id, $this->ana->household_id, 3, '2027-01-05'],
            [$completion->member_id, $completion->logged_by_member_id, $completion->household_id, $completion->points, $completion->done_on],
        );
    }

    public function test_changing_a_task_does_not_change_its_records(): void
    {
        $this->actingAs($this->admin->user)->mark($this->dishes);
        $this->patch(route('task.update', $this->dishes), [
            'name' => 'Loiça', 'emoji' => '', 'points' => '5', 'interval_days' => '7',
        ])->assertSessionHasNoErrors();
        $this->mark($this->dishes);

        $this->assertSame(
            [['Lavar a loiça', 3], ['Loiça', 5]],
            Completion::query()->orderBy('id')->get()->map(fn (Completion $done) => [$done->task_name, $done->points])->all(),
        );
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function instants(): array
    {
        return [
            'before midnight in a Lisbon summer' => ['2027-07-31T22:59:59Z', 'Europe/Lisbon', '2027-07-31'],
            'after midnight in a Lisbon summer' => ['2027-07-31T23:30:00Z', 'Europe/Lisbon', '2027-08-01'],
            'the same instant in the Azores' => ['2027-07-31T23:30:00Z', 'Atlantic/Azores', '2027-07-31'],
        ];
    }

    #[DataProvider('instants')]
    public function test_the_day_is_the_one_in_the_household(string $now, string $timezone, string $day): void
    {
        $this->admin->household->update(['timezone' => $timezone]);
        $this->travelTo(Carbon::parse($now));

        $this->actingAs($this->ana->user)->mark($this->dishes);

        $this->assertDatabaseHas('completions', ['done_on' => $day]);
        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('today', $day)
            ->where('tasks.0.last_done_on', $day));
    }

    public function test_the_list_shows_the_last_time_and_the_next(): void
    {
        $weekly = $this->task(['name' => 'Regar as plantas', 'interval_days' => 7]);
        $this->travelTo(Carbon::parse('2027-01-08T09:30:00Z'));

        // Never done, so due since it was created.
        $this->actingAs($this->ana->user)->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('today', '2027-01-08')
            ->where('tasks.1.last_done_on', null)
            ->where('tasks.1.last_done_by', null)
            ->where('tasks.1.next_due_on', '2027-01-05'));

        $this->mark($weekly);
        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.last_done_on', null)
            ->where('tasks.1.last_done_on', '2027-01-08')
            ->where('tasks.1.last_done_by', 'Ana')
            ->where('tasks.1.next_due_on', '2027-01-15'));

        // The name stays after the member is removed.
        $this->actingAs($this->admin->user)->delete(route('member.destroy', $this->ana));
        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page->where('tasks.1.last_done_by', 'Ana'));
    }

    public function test_the_list_takes_the_same_queries_for_any_number_of_tasks(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('tasks'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->actingAs($this->ana->user)->mark($this->dishes);
        // The first page after it also announces a badge.
        $this->get(route('tasks'));
        $before = $count();

        foreach (range(1, 4) as $number) {
            $this->mark($this->task());
        }

        $this->assertSame($before, $count());
    }

    public function test_the_next_due_day_follows_the_latest_day(): void
    {
        $weekly = $this->task(['interval_days' => 7]);
        $this->done($this->ana, $weekly, '2027-01-04');
        // Entered later, for an earlier day.
        $this->done($this->admin, $weekly, '2027-01-02');
        $undone = $this->done($this->admin, $weekly, '2027-01-05');
        $this->assertSame('2027-01-12', $this->nextDueOn($weekly));

        $undone->delete();
        $this->assertSame('2027-01-11', $this->nextDueOn($weekly));

        // The clock change of March does not shift the day.
        $this->done($this->ana, $weekly, '2027-03-25');
        $this->assertSame('2027-04-01', $this->nextDueOn($weekly));
    }

    public function test_a_task_never_done_is_due_from_the_day_it_was_created_in_the_household(): void
    {
        $this->travelTo(Carbon::parse('2027-07-31T23:30:00Z'));

        $this->assertSame('2027-08-01', $this->nextDueOn($this->task(['interval_days' => 90])));
    }

    public function test_points_add_up_by_member_and_by_day(): void
    {
        $car = $this->task(['points' => 15]);
        $foreignTask = Task::factory()->for($this->other->household)->create();
        $this->done($this->ana, $car, '2026-12-31');
        $this->done($this->ana, $this->dishes, '2027-01-01');
        $this->done($this->ana, $this->dishes, '2027-01-01');
        $this->done($this->admin, $car, '2027-01-01');
        $this->done($this->ana, $car, '2027-01-31');
        $this->done($this->admin, $car, '2027-02-01');
        $this->done($this->admin, $car, '2027-01-10')->delete();
        $this->done($this->other, $foreignTask, '2027-01-01');

        $period = [
            $this->admin->household,
            CarbonImmutable::parse('2027-01-01', 'Europe/Lisbon'),
            CarbonImmutable::parse('2027-01-31', 'Europe/Lisbon'),
        ];

        $this->assertSame([$this->admin->id => 15, $this->ana->id => 21], CompletionReport::pointsByMember(...$period));
        $this->assertSame([
            '2027-01-01' => [$this->admin->id => 15, $this->ana->id => 6],
            '2027-01-31' => [$this->ana->id => 15],
        ], CompletionReport::pointsByDay(...$period));
    }

    public function test_the_service_takes_another_member_and_an_earlier_day(): void
    {
        $rui = Member::factory()->for($this->admin->household)->withoutAccount()->create();

        $completion = app(CompletionService::class)->record(
            $this->dishes,
            $this->admin,
            Str::random(32),
            $rui,
            CarbonImmutable::parse('2027-01-03', 'Europe/Lisbon'),
        );

        $this->assertSame(
            [$rui->id, $this->admin->id, '2027-01-03'],
            [$completion->member_id, $completion->logged_by_member_id, $completion->done_on],
        );
    }

    public function test_the_service_does_not_mix_households(): void
    {
        $this->expectException(LogicException::class);

        app(CompletionService::class)->record($this->dishes, $this->admin, Str::random(32), $this->other);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function task(array $values = []): Task
    {
        return Task::factory()->for($this->admin->household)->create($values);
    }

    private function mark(Task $task, ?string $key = null): TestResponse
    {
        return $this->post(route('completion.store', $task), ['idempotency_key' => $key ?? Str::random(32)]);
    }

    private function done(Member $member, Task $task, string $day): Completion
    {
        return Completion::factory()->by($member, $task)->create(['done_on' => $day]);
    }

    private function nextDueOn(Task $task): string
    {
        return app(CurrentHousehold::class)->run(
            $this->admin->household,
            fn (): string => CompletionReport::nextDueOn(Task::query()->findOrFail($task->id)),
        );
    }
}
