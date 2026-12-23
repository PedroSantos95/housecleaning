<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentHousehold;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $member;

    private Member $other;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->member = Member::factory()->for($this->admin->household)->create();
    }

    public function test_the_admin_creates_tasks(): void
    {
        $this->actingAs($this->admin->user)->get(route('task.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tasks/Create'));

        $this->post(route('task.store'), $this->input(['name' => '  Fazer   a cama ', 'emoji' => '🛏️', 'points' => '1', 'interval_days' => '1']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tasks'));
        $this->post(route('task.store'), $this->input(['name' => 'Lavar o carro', 'points' => '15', 'interval_days' => '90']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('tasks', [
            'household_id' => $this->admin->household_id,
            'name' => 'Fazer a cama',
            'emoji' => '🛏️',
            'points' => 1,
            'interval_days' => 1,
            'active' => true,
        ]);
        $this->assertDatabaseHas('tasks', ['name' => 'Lavar o carro', 'emoji' => null, 'points' => 15, 'interval_days' => 90]);
    }

    public function test_the_admin_edits_a_task(): void
    {
        $task = $this->task(['name' => 'Lavar a loiça']);

        $this->actingAs($this->admin->user)->get(route('task.edit', $task))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tasks/Edit')
                ->where('task.name', 'Lavar a loiça')
                ->where('task.points', 3)
                ->where('task.interval_days', 7));

        // Its own name in another case is fine.
        $this->patch(route('task.update', $task), $this->input(['name' => 'lavar a LOIÇA', 'points' => '5', 'interval_days' => '1']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tasks'));

        $task->refresh();
        $this->assertSame(['lavar a LOIÇA', 5, 1, true], [$task->name, $task->points, $task->interval_days, $task->active]);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'points missing' => ['points', ''],
            'points zero' => ['points', '0'],
            'points negative' => ['points', '-1'],
            'points decimal with comma' => ['points', '2,5'],
            'points decimal with point' => ['points', '2.5'],
            'points text' => ['points', 'abc'],
            'points above the limit' => ['points', '101'],
            'points list' => ['points', ['5']],
            'name missing' => ['name', ''],
            'name of spaces' => ['name', '   '],
            'name too long' => ['name', str_repeat('a', 61)],
            'name list' => ['name', ['Loiça']],
            'interval missing' => ['interval_days', ''],
            'interval not on the list' => ['interval_days', '14'],
            'interval zero' => ['interval_days', '0'],
            'interval text' => ['interval_days', 'daily'],
            'emoji is text' => ['emoji', 'a'],
            'emoji is a digit' => ['emoji', '7'],
            'two emojis' => ['emoji', '🚗🚗'],
            'emoji with text' => ['emoji', '🚗a'],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_refused(string $field, mixed $value): void
    {
        $task = $this->task();
        $before = $task->refresh()->getAttributes();
        $this->actingAs($this->admin->user);

        $this->post(route('task.store'), $this->input([$field => $value]))->assertSessionHasErrors($field);
        $this->patch(route('task.update', $task), $this->input([$field => $value]))->assertSessionHasErrors($field);

        $this->assertDatabaseCount('tasks', 1);
        $this->assertSame($before, $task->refresh()->getAttributes());
    }

    public function test_the_limits_are_accepted(): void
    {
        $this->actingAs($this->admin->user);

        foreach (['🧑‍🌾', '🇵🇹', '1️⃣', '👍🏽', '☀', ''] as $number => $emoji) {
            $this->post(route('task.store'), $this->input([
                'name' => $number.str_repeat('é', 59),
                'emoji' => $emoji,
                'points' => $number % 2 === 0 ? '1' : '100',
            ]))->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('tasks', 6);
    }

    public function test_active_tasks_cannot_share_a_name(): void
    {
        $watering = $this->task(['name' => 'Água às plantas']);
        $dishes = $this->task(['name' => 'Loiça']);
        $this->actingAs($this->admin->user);

        foreach (['Água às plantas', 'água  ÀS plantas'] as $name) {
            $this->post(route('task.store'), $this->input(['name' => $name]))
                ->assertSessionHasErrors(['name' => __('task.name_taken')]);
            $this->patch(route('task.update', $dishes), $this->input(['name' => $name]))->assertSessionHasErrors('name');
        }
        $this->assertDatabaseCount('tasks', 2);

        // Another household and a deactivated task do not hold the name.
        $this->actingAs($this->other->user)->post(route('task.store'), $this->input(['name' => 'Água às plantas']))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin->user)->patch(route('task.deactivate', $watering));
        $this->post(route('task.store'), $this->input(['name' => 'ÁGUA às plantas']))->assertSessionHasNoErrors();

        // So the first one cannot come back until one of them is renamed.
        $this->patch(route('task.reactivate', $watering))
            ->assertInertiaFlash('toast.type', 'error');
        $this->assertFalse($watering->refresh()->active);

        $this->patch(route('task.update', $watering), $this->input(['name' => 'Regar a horta']))->assertSessionHasNoErrors();
        $this->assertFalse($watering->refresh()->active);
        $this->patch(route('task.reactivate', $watering))->assertInertiaFlash('toast.type', 'success');
        $this->assertTrue($watering->refresh()->active);
    }

    public function test_every_member_reads_the_active_tasks(): void
    {
        $this->task(['name' => 'Varrer']);
        $this->task(['name' => 'Água às plantas', 'emoji' => '🪴', 'points' => 2]);
        $this->task(['name' => 'Antiga', 'active' => false]);
        Task::factory()->for($this->other->household)->create();

        $this->actingAs($this->member->user)->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->component('tasks/Index')
            ->has('tasks', 2)
            ->where('tasks.0.name', 'Água às plantas')
            ->where('tasks.0.emoji', '🪴')
            ->where('tasks.0.points', 2)
            ->where('tasks.0.interval_days', 7)
            ->where('tasks.1.name', 'Varrer')
            ->where('inactiveTasks', [])
            ->where('canManage', false));

        $this->actingAs($this->admin->user)->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 2)
            ->has('inactiveTasks', 1)
            ->where('inactiveTasks.0.name', 'Antiga')
            ->where('canManage', true));
    }

    public function test_a_plain_member_cannot_manage_tasks(): void
    {
        $task = $this->task();
        $inactive = $this->task(['active' => false]);
        $this->actingAs($this->member->user);

        $this->get(route('task.create'))->assertForbidden();
        $this->post(route('task.store'), $this->input())->assertForbidden();
        $this->post(route('task.starters'))->assertForbidden();
        $this->get(route('task.edit', $task))->assertForbidden();
        $this->patch(route('task.update', $task), $this->input())->assertForbidden();
        $this->patch(route('task.deactivate', $task))->assertForbidden();
        $this->patch(route('task.reactivate', $inactive))->assertForbidden();
        $this->delete(route('task.destroy', $task))->assertForbidden();

        $this->assertDatabaseCount('tasks', 2);
        $this->assertTrue($task->refresh()->active);
        $this->assertFalse($inactive->refresh()->active);
    }

    public function test_tasks_of_another_household_are_not_found(): void
    {
        $task = $this->task();
        $before = $task->refresh()->getAttributes();
        $this->actingAs($this->other->user);

        $this->get(route('task.edit', $task))->assertNotFound();
        $this->patch(route('task.update', $task), $this->input())->assertNotFound();
        $this->patch(route('task.deactivate', $task))->assertNotFound();
        $this->patch(route('task.reactivate', $task))->assertNotFound();
        $this->delete(route('task.destroy', $task))->assertNotFound();
        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page->where('tasks', []));

        $this->assertSame($before, $this->fresh($task));
    }

    public function test_a_household_id_in_the_request_is_ignored(): void
    {
        $this->actingAs($this->admin->user)
            ->post(route('task.store'), $this->input(['household_id' => $this->other->household_id]));

        $this->assertSame([$this->admin->household_id], DB::table('tasks')->pluck('household_id')->all());
    }

    public function test_people_without_a_household_or_an_account_are_sent_away(): void
    {
        $this->post(route('task.store'), $this->input())->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())
            ->post(route('task.store'), $this->input())
            ->assertRedirect(route('household.create'));

        $this->assertDatabaseCount('tasks', 0);
    }

    public function test_the_admin_deactivates_and_reactivates_a_task(): void
    {
        $task = $this->task();
        $this->actingAs($this->admin->user);

        $this->patch(route('task.deactivate', $task))->assertRedirect(route('tasks'));
        $this->assertFalse($task->refresh()->active);

        $this->patch(route('task.reactivate', $task))->assertRedirect(route('tasks'));
        $this->assertTrue($task->refresh()->active);
    }

    public function test_a_task_without_records_can_be_deleted(): void
    {
        $task = $this->task();

        $this->actingAs($this->admin->user)->delete(route('task.destroy', $task))
            ->assertRedirect(route('tasks'))
            ->assertInertiaFlash('toast.type', 'success');

        $this->assertDatabaseCount('tasks', 0);
    }

    /**
     * Records do not exist yet. This table stands in for them, with the
     * foreign key the README asks for.
     */
    public function test_a_task_with_records_cannot_be_deleted(): void
    {
        Schema::create('task_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained();
        });
        $task = $this->task();
        DB::table('task_records')->insert(['household_id' => $task->household_id, 'task_id' => $task->id]);

        $this->actingAs($this->admin->user)->delete(route('task.destroy', $task))
            ->assertRedirect(route('tasks'))
            ->assertInertiaFlash('toast', [
                'type' => 'error',
                'message' => __('task.has_records', ['name' => $task->name]),
            ]);
        $this->assertDatabaseCount('tasks', 1);

        $this->patch(route('task.deactivate', $task));
        $this->assertFalse($task->refresh()->active);

        // Deleting the whole household still works.
        $this->admin->household->delete();
        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('task_records', 0);
    }

    public function test_the_admin_adds_the_starter_set_to_an_empty_household(): void
    {
        Task::factory()->for($this->other->household)->create();
        $this->actingAs($this->admin->user);

        $this->post(route('task.starters'))
            ->assertRedirect(route('tasks'))
            ->assertInertiaFlash('toast.type', 'success');

        $tasks = Task::query()->orderBy('interval_days')->get();
        $this->assertSame([1, 7, 15, 30, 90], $tasks->pluck('interval_days')->all());
        $this->assertSame(
            ['Fazer a cama', 'Regar as plantas', 'Limpar a casa de banho', 'Mudar os lençóis', 'Lavar o carro'],
            $tasks->pluck('name')->all(),
        );

        // A second tap adds nothing.
        $this->post(route('task.starters'))->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(5, Task::query()->count());

        // The examples pass the rules of the form, so they can be edited.
        foreach ($tasks as $task) {
            $this->patch(route('task.update', $task), [...$task->only(['name', 'emoji', 'interval_days']), 'points' => '9'])
                ->assertSessionHasNoErrors();
            $this->assertSame(9, $task->refresh()->points);
        }
    }

    public function test_the_starter_set_is_refused_when_only_deactivated_tasks_exist(): void
    {
        $this->task(['active' => false]);

        $this->actingAs($this->admin->user)->post(route('task.starters'))->assertInertiaFlash('toast.type', 'error');

        $this->assertDatabaseCount('tasks', 1);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function task(array $values = []): Task
    {
        return Task::factory()->for($this->admin->household)->create($values);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function input(array $values = []): array
    {
        return ['name' => 'Aspirar', 'emoji' => '', 'points' => '4', 'interval_days' => '7', ...$values];
    }

    /**
     * @return array<string, mixed>
     */
    private function fresh(Task $task): array
    {
        return app(CurrentHousehold::class)->run(
            $this->admin->household,
            fn () => Task::query()->findOrFail($task->id)->getAttributes(),
        );
    }
}
