<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Models\User;
use App\Support\CompletionReport;
use App\Support\HouseholdTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Taking back a record, and recording a task for an earlier day.
 */
class CompletionCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    private Member $other;

    private Task $weekly;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->weekly = Task::factory()->for($this->admin->household)->create([
            'name' => 'Regar as plantas', 'emoji' => '🪴', 'points' => 2, 'interval_days' => 7,
        ]);
    }

    public function test_the_confirmation_names_the_record_to_undo(): void
    {
        $key = Str::random(32);
        $response = $this->actingAs($this->ana->user)->mark(null, $key);
        $completion = Completion::query()->sole();
        $response->assertInertiaFlash('toast.undo', $completion->id);

        $this->from(route('dashboard'))->remove($completion)
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast', [
                'type' => 'success',
                'message' => 'Registo de «Regar as plantas» removido. Já não conta.',
            ]);
        $this->assertSoftDeleted($completion);

        // A repeated mark finds the removed record, so there is nothing to undo.
        $this->mark(null, $key)->assertInertiaFlash('toast.undo', null);
        $this->assertSame(0, Completion::query()->count());
    }

    public function test_a_removed_record_counts_nowhere(): void
    {
        $this->done($this->ana, '2027-01-10');
        $before = $this->everythingShown();

        $this->actingAs($this->ana->user)->mark();
        $this->assertNotEquals($before, $this->everythingShown());

        $this->remove(Completion::query()->latest('id')->firstOrFail())->assertSessionHasNoErrors();
        $this->assertEquals($before, $this->everythingShown());
    }

    public function test_removing_the_only_record_makes_the_task_never_done(): void
    {
        $this->remove($this->done($this->ana, '2027-01-19'), $this->ana);

        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.last_done_on', null)
            ->where('tasks.0.last_done_by', null)
            ->where('tasks.0.next_due_on', '2027-01-20'));
    }

    public function test_members_remove_their_own_records_and_the_admin_any(): void
    {
        $ofAdmin = $this->done($this->admin, '2027-01-19');
        $ofAna = $this->done($this->ana, '2027-01-01');
        // The points are Ana's, whoever entered the record.
        $enteredByAdmin = $this->done($this->ana, '2027-01-18', ['logged_by_member_id' => $this->admin->id]);
        $enteredByAna = $this->done($this->admin, '2027-01-18', ['logged_by_member_id' => $this->ana->id]);

        $this->remove($ofAdmin, $this->ana)->assertForbidden();
        $this->remove($enteredByAna, $this->ana)->assertForbidden();
        $this->assertSame(4, Completion::query()->count());

        $this->remove($ofAna, $this->ana)->assertSessionHasNoErrors();
        $this->remove($enteredByAdmin, $this->ana)->assertSessionHasNoErrors();
        $this->assertSoftDeleted($ofAna);
        $this->assertSoftDeleted($enteredByAdmin);

        $ofRemovedMember = $this->done($this->ana, '2027-01-02');
        $this->ana->update(['removed_at' => now(), 'user_id' => null]);
        $this->remove($ofAdmin, $this->admin)->assertSessionHasNoErrors();
        $this->remove($ofRemovedMember, $this->admin)->assertSessionHasNoErrors();
        $this->assertSoftDeleted($ofAdmin);
        $this->assertSoftDeleted($ofRemovedMember);
    }

    public function test_removing_twice_is_harmless(): void
    {
        $completion = $this->done($this->ana, '2027-01-19');
        $this->remove($completion, $this->ana);
        $removedAt = $completion->refresh()->deleted_at;

        $this->travel(1)->minutes();
        $this->remove($completion)->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
        $this->assertEquals($removedAt, $completion->refresh()->deleted_at);

        // Being removed does not open it to others.
        $this->remove($completion, $this->other)->assertNotFound();
    }

    public function test_records_of_another_household_are_not_found(): void
    {
        $completion = $this->done($this->ana, '2027-01-19');

        $this->remove($completion, $this->other)->assertNotFound();
        $this->remove(999)->assertNotFound();
        $this->actingAs(User::factory()->create())->delete(route('completion.destroy', $completion))->assertNotFound();
        $this->get(route('completions'))->assertRedirect(route('household.create'));

        $this->assertNotSoftDeleted($completion);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $completion = $this->done($this->ana, '2027-01-19');

        $this->delete(route('completion.destroy', $completion))->assertRedirect(route('login'));
        $this->get(route('completions'))->assertRedirect(route('login'));
        $this->assertNotSoftDeleted($completion);
    }

    public function test_records_of_a_past_month_cannot_be_removed(): void
    {
        $completion = $this->done($this->ana, '2027-01-31');
        $inTheAzores = $this->done($this->ana, '2027-01-31');
        // 1 February in Lisbon, still 31 January in the Azores.
        $this->travelTo(Carbon::parse('2027-02-01T00:30:00Z'));
        $this->admin->household->update(['timezone' => 'Atlantic/Azores']);
        $this->remove($inTheAzores, $this->ana)->assertSessionHasNoErrors();
        $this->assertSoftDeleted($inTheAzores);
        $this->admin->household->update(['timezone' => 'Europe/Lisbon']);

        foreach ([$this->ana, $this->admin] as $member) {
            $this->remove($completion, $member)->assertSessionHasErrors([
                'completion' => 'Este registo é de um mês que já fechou e não pode ser removido.',
            ]);
        }
        $this->assertNotSoftDeleted($completion);
    }

    public function test_the_list_has_the_records_of_this_month_that_the_viewer_can_remove(): void
    {
        $this->done($this->ana, '2026-12-31');
        $first = $this->done($this->ana, '2027-01-01');
        $ofAdmin = $this->done($this->admin, '2027-01-19');
        $last = $this->done($this->ana, '2027-01-19');
        $this->done($this->ana, '2027-01-19')->delete();
        $foreignTask = Task::factory()->for($this->other->household)->create();
        Completion::factory()->by($this->other, $foreignTask)->create(['done_on' => '2027-01-19']);
        // The record keeps the name and the points it copied.
        $this->weekly->update(['name' => 'Plantas', 'points' => 9]);

        $this->actingAs($this->ana->user)->get(route('completions'))->assertInertia(fn (Assert $page) => $page
            ->component('completions/Index')
            ->where('showsEveryone', false)
            ->where('today', '2027-01-20')
            ->where('completions', [
                ['id' => $last->id, 'points' => 2, 'bonus_points' => 0, 'done_on' => '2027-01-19', 'name' => 'Regar as plantas', 'emoji' => '🪴', 'member_name' => 'Ana', 'logged_by_name' => null],
                ['id' => $first->id, 'points' => 2, 'bonus_points' => 0, 'done_on' => '2027-01-01', 'name' => 'Regar as plantas', 'emoji' => '🪴', 'member_name' => 'Ana', 'logged_by_name' => null],
            ]));

        $this->actingAs($this->admin->user)->get(route('completions'))->assertInertia(fn (Assert $page) => $page
            ->where('showsEveryone', true)
            ->where('completions', fn ($completions) => $completions->pluck('id')->all() === [$last->id, $ofAdmin->id, $first->id]));
    }

    public function test_the_list_takes_the_same_queries_for_any_number_of_records(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('completions'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->actingAs($this->admin->user);
        $this->done($this->ana, '2027-01-19');
        $before = $count();

        $this->done($this->admin, '2027-01-18');
        $this->done($this->ana, '2027-01-17');

        $this->assertSame($before, $count());
    }

    public function test_an_earlier_day_never_moves_the_due_date_back(): void
    {
        $this->actingAs($this->ana->user)->mark('2027-01-17')
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', 'Ganhou 2 pontos: «Regar as plantas», feita a 17/01/2027.');
        $this->assertDue('2027-01-17', '2027-01-24');

        $this->mark('2027-01-15')->assertSessionHasNoErrors();
        $this->assertDue('2027-01-17', '2027-01-24');

        // Without a day it is today, and so is naming today.
        $this->mark();
        $this->mark('2027-01-20')->assertInertiaFlash('toast.message', 'Ganhou 2 pontos: «Regar as plantas».');
        $this->assertDue('2027-01-20', '2027-01-27');
        $this->assertSame(
            ['2027-01-17', '2027-01-15', '2027-01-20', '2027-01-20'],
            Completion::query()->orderBy('id')->pluck('done_on')->all(),
        );
    }

    /**
     * @return array<string, array{string, string, string|null}>
     */
    public static function days(): array
    {
        $future = 'Não pode registar uma tarefa num dia que ainda não chegou.';
        $early = 'Só pode registar tarefas dos últimos 7 dias.';
        $closed = 'Esse dia é de um mês que já fechou. Só pode registar tarefas no mês atual.';

        return [
            '7 days ago' => ['2027-01-20T09:30:00Z', '2027-01-13', null],
            '8 days ago' => ['2027-01-20T09:30:00Z', '2027-01-12', $early],
            'tomorrow' => ['2027-01-20T09:30:00Z', '2027-01-21', $future],
            'next month' => ['2027-01-31T09:30:00Z', '2027-02-01', $future],
            'a year ago' => ['2027-01-20T09:30:00Z', '2026-01-20', $closed],
            'the 1st, on the 2nd' => ['2027-02-02T09:30:00Z', '2027-02-01', null],
            'the past month, on the 2nd' => ['2027-02-02T09:30:00Z', '2027-01-31', $closed],
            // Already the next day, and month, in the household.
            'today, just after midnight' => ['2027-07-31T23:30:00Z', '2027-08-01', null],
            'yesterday, just after midnight' => ['2027-07-31T23:30:00Z', '2027-07-31', $closed],
        ];
    }

    #[DataProvider('days')]
    public function test_only_the_last_days_of_the_open_month_take_records(string $now, string $day, ?string $error): void
    {
        $this->travelTo(Carbon::parse($now));
        $response = $this->actingAs($this->ana->user)->mark($day);

        if ($error === null) {
            $response->assertSessionHasNoErrors();
            $this->assertSame($day, Completion::query()->sole()->done_on);
        } else {
            $response->assertSessionHasErrors(['done_on' => $error]);
            $this->assertDatabaseCount('completions', 0);
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidDays(): array
    {
        return [
            'text' => ['ontem'],
            'with a time' => ['2027-01-19 10:00'],
            'no such day' => ['2027-01-32'],
            'list' => [['2027-01-19']],
        ];
    }

    #[DataProvider('invalidDays')]
    public function test_a_day_that_is_not_one_is_refused(mixed $day): void
    {
        $this->actingAs($this->ana->user)
            ->post(route('completion.store', $this->weekly), ['idempotency_key' => Str::random(32), 'done_on' => $day])
            ->assertSessionHasErrors(['done_on' => 'Escolha um dia válido.']);

        $this->assertDatabaseCount('completions', 0);
    }

    public function test_a_retry_after_the_month_closed_gets_the_first_answer(): void
    {
        $key = Str::random(32);
        $this->travelTo(Carbon::parse('2027-01-31T23:59:00Z'));
        $this->actingAs($this->ana->user)->mark('2027-01-30', $key)->assertSessionHasNoErrors();

        $this->travel(5)->minutes();
        $this->mark('2027-01-30', $key)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('completions', 1);
    }

    public function test_the_pages_offer_the_open_days_before_today(): void
    {
        $offers = [
            '2027-01-20T09:30:00Z' => [
                '2027-01-19', '2027-01-18', '2027-01-17', '2027-01-16', '2027-01-15', '2027-01-14', '2027-01-13',
            ],
            '2027-02-03T09:30:00Z' => ['2027-02-02', '2027-02-01'],
            '2027-03-01T09:30:00Z' => [],
        ];
        $this->actingAs($this->ana->user);

        foreach ($offers as $now => $days) {
            $this->travelTo(Carbon::parse($now));

            foreach (['dashboard', 'tasks'] as $page) {
                $this->get(route($page))->assertInertia(fn (Assert $page) => $page->where('earlierDays', $days));
            }
        }
    }

    /**
     * The figures of every read model and every page built on them.
     *
     * @return array<string, mixed>
     */
    private function everythingShown(): array
    {
        $household = $this->admin->household;
        $period = [$household, HouseholdTime::thisMonth($household), HouseholdTime::today($household)];
        $shown = [
            'byMember' => CompletionReport::pointsByMember(...$period),
            'byDay' => CompletionReport::pointsByDay(...$period),
        ];
        $this->actingAs($this->ana->user);

        foreach (['dashboard' => 'groups', 'tasks' => 'tasks', 'completions' => 'completions'] as $page => $prop) {
            $shown[$page] = $this->get(route($page))->inertiaProps($prop);
        }

        return $shown;
    }

    private function assertDue(string $lastDoneOn, string $nextDueOn): void
    {
        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.last_done_on', $lastDoneOn)
            ->where('tasks.0.next_due_on', $nextDueOn));
    }

    private function mark(?string $day = null, ?string $key = null): TestResponse
    {
        return $this->post(route('completion.store', $this->weekly), [
            'idempotency_key' => $key ?? Str::random(32),
            ...($day === null ? [] : ['done_on' => $day]),
        ]);
    }

    private function remove(Completion|int $completion, ?Member $by = null): TestResponse
    {
        if ($by !== null) {
            $this->actingAs($by->refresh()->user);
        }

        return $this->delete(route('completion.destroy', $completion));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function done(Member $member, string $day, array $values = []): Completion
    {
        return Completion::factory()->by($member, $this->weekly)->create(['done_on' => $day, ...$values]);
    }
}
