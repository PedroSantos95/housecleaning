<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Support\CompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * What the person who marks a task sees for a moment, and what the household
 * sees later in the recent activity of Hoje.
 */
class CelebrationTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    /** Has no account. */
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
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana', 'emoji' => '🦊']);
        $this->rui = Member::factory()->for($this->admin->household)->withoutAccount()->create(['name' => 'Rui']);
        $this->dishes = Task::factory()->for($this->admin->household)->create([
            'name' => 'Lavar a loiça', 'emoji' => '🍽️', 'points' => 3,
        ]);
        $this->bathroom = Task::factory()->for($this->admin->household)->create([
            'name' => 'Limpar a casa de banho', 'emoji' => null, 'points' => 8,
        ]);
    }

    public function test_a_marked_task_celebrates_its_points_in_the_colour_of_the_member(): void
    {
        // The first record of a month leads it, but overtakes nobody.
        $this->mark($this->ana, $this->dishes)->assertInertiaFlash('celebration', [
            'color' => $this->ana->color->value, 'highlight' => '+3', 'title' => null, 'isBig' => false,
        ]);
    }

    public function test_a_bonus_is_part_of_the_points_celebrated(): void
    {
        $this->admin->household->update(['overdue_bonus' => true]);
        $this->dishes->update(['points' => 10, 'interval_days' => 1]);
        $this->done($this->rui, $this->dishes, ['done_on' => '2027-01-17']);

        // Two days overdue.
        $this->mark($this->ana, $this->dishes)->assertInertiaFlash('celebration.highlight', '+12');
    }

    public function test_the_admin_sees_the_colour_and_name_of_who_earned_the_points(): void
    {
        $this->mark($this->admin, $this->dishes, ['member_id' => $this->rui->id])->assertInertiaFlash('celebration', [
            'color' => $this->rui->color->value, 'highlight' => '+3', 'title' => 'Rui', 'isBig' => false,
        ]);
    }

    public function test_overtaking_the_leader_is_a_bigger_celebration(): void
    {
        $this->done($this->admin, $this->bathroom);

        // 3 and 6 points are behind the 8 of the leader, 9 are ahead.
        foreach ([false, false, true] as $isBig) {
            $this->mark($this->ana, $this->dishes)
                ->assertInertiaFlash('celebration.isBig', $isBig)
                ->assertInertiaFlash('celebration.title', $isBig ? 'Passou para a frente!' : null);
        }

        // Already ahead.
        $this->mark($this->ana, $this->dishes)->assertInertiaFlash('celebration.isBig', false);

        // From 0 to 16, past the 12 of Ana, for somebody else and on an earlier day.
        $this->bathroom->update(['points' => 16]);
        $this->mark($this->admin, $this->bathroom, ['member_id' => $this->rui->id, 'done_on' => '2027-01-15'])
            ->assertInertiaFlash('celebration', [
                'color' => $this->rui->color->value,
                'highlight' => '+16',
                'title' => 'Rui passou para a frente!',
                'isBig' => true,
            ]);
    }

    public function test_a_tie_does_not_overtake_and_leaving_it_does(): void
    {
        $this->done($this->admin, $this->dishes);

        $this->mark($this->ana, $this->dishes)->assertInertiaFlash('celebration.isBig', false);
        $this->mark($this->ana, $this->dishes)->assertInertiaFlash('celebration.isBig', true);
    }

    public function test_points_of_last_month_and_removed_records_do_not_count_for_the_lead(): void
    {
        $this->done($this->admin, $this->bathroom, ['done_on' => '2026-12-31']);
        $this->done($this->admin, $this->bathroom)->delete();

        $this->mark($this->ana, $this->dishes)->assertInertiaFlash('celebration.isBig', false);
    }

    public function test_a_refused_record_celebrates_nothing(): void
    {
        $this->mark($this->ana, $this->dishes, ['done_on' => '2027-01-21'])->assertInertiaFlashMissing('celebration');
        $this->mark($this->ana, $this->dishes, ['member_id' => $this->rui->id])->assertForbidden();
        $this->mark($this->other, $this->dishes)->assertNotFound()->assertInertiaFlashMissing('celebration');

        $this->dishes->update(['active' => false]);
        $this->mark($this->ana, $this->dishes)->assertInertiaFlashMissing('celebration');
        $this->assertDatabaseCount('completions', 0);
    }

    public function test_a_retry_celebrates_like_the_first_try_unless_it_was_undone(): void
    {
        $this->done($this->admin, $this->dishes);
        $key = ['idempotency_key' => Str::random(32)];

        $this->mark($this->ana, $this->bathroom, $key)->assertInertiaFlash('celebration.isBig', true);
        $this->mark($this->ana, $this->bathroom, $key)->assertInertiaFlash('celebration.isBig', true);

        app(CompletionService::class)->remove(Completion::query()->withoutGlobalScopes()->latest('id')->firstOrFail());
        // The page after a mark reads its flash.
        $this->get(route('dashboard'));
        $this->mark($this->ana, $this->bathroom, $key)->assertInertiaFlashMissing('celebration');
    }

    public function test_only_the_person_who_tapped_gets_the_celebration(): void
    {
        $this->mark($this->ana, $this->dishes);
        $this->flushSession();

        $this->actingAs($this->admin->user)->get(route('dashboard'))
            ->assertInertiaFlashMissing('celebration')
            ->assertInertia(fn (Assert $page) => $page->has('activity', 1));
    }

    public function test_the_activity_lists_records_in_the_order_they_were_entered(): void
    {
        $this->mark($this->ana, $this->bathroom);
        $this->travel(90)->minutes();
        $this->mark($this->admin, $this->dishes, ['member_id' => $this->rui->id, 'done_on' => '2027-01-18']);
        $this->travel(5)->minutes();

        // Everyone in the household sees everyone's.
        foreach ([$this->admin, $this->ana] as $viewer) {
            $this->assertSame([
                [
                    'id' => Completion::query()->withoutGlobalScopes()->max('id'),
                    'name' => 'Lavar a loiça',
                    'emoji' => '🍽️',
                    'points' => 3,
                    'bonus_points' => 0,
                    'member_name' => 'Rui',
                    'member_color' => $this->rui->color->value,
                    'member_emoji' => null,
                    'logged_by_name' => 'Pedro',
                    'for_day' => '2027-01-18',
                    'minutes_ago' => 5,
                ],
                [
                    'id' => Completion::query()->withoutGlobalScopes()->min('id'),
                    'name' => 'Limpar a casa de banho',
                    'emoji' => null,
                    'points' => 8,
                    'bonus_points' => 0,
                    'member_name' => 'Ana',
                    'member_color' => $this->ana->color->value,
                    'member_emoji' => '🦊',
                    'logged_by_name' => null,
                    'for_day' => null,
                    'minutes_ago' => 95,
                ],
            ], $this->activity($viewer));
        }
    }

    public function test_the_activity_compares_days_in_the_timezone_of_the_household(): void
    {
        // Already 1 August in Lisbon.
        $this->travelTo(Carbon::parse('2027-07-31T23:30:00Z'));
        $this->mark($this->ana, $this->dishes)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('completions', ['done_on' => '2027-08-01']);
        $this->assertNull($this->activity($this->ana)[0]['for_day']);
    }

    public function test_the_activity_has_the_20_latest_records_that_still_count(): void
    {
        // Also from last month, and of a member who left.
        $ids = array_map(
            fn (int $number): int => $this->done($this->rui, $this->dishes, ['done_on' => '2026-12-30'])->id,
            range(1, 23),
        );
        $this->rui->update(['removed_at' => now()]);
        $this->actingAs($this->admin->user);
        Completion::query()->findOrFail($ids[22])->delete();

        $activity = $this->activity($this->ana);

        $this->assertSame(array_reverse(array_slice($ids, 2, 20)), array_column($activity, 'id'));
        $this->assertSame('Rui', $activity[0]['member_name']);
    }

    public function test_an_undone_record_leaves_the_activity(): void
    {
        $this->mark($this->ana, $this->dishes);
        $this->assertCount(1, $this->activity($this->admin));

        $this->actingAs($this->ana->user)->delete(route('completion.destroy', Completion::query()->sole()));

        $this->assertSame([], $this->activity($this->admin));
    }

    public function test_another_household_sees_none_of_the_activity(): void
    {
        $theirs = Task::factory()->for($this->other->household)->create();
        $this->done($this->other, $theirs);
        $this->mark($this->ana, $this->dishes);

        $this->assertSame([$theirs->name], array_column($this->activity($this->other), 'name'));
        $this->assertSame(['Lavar a loiça'], array_column($this->activity($this->ana), 'name'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activity(Member $viewer): array
    {
        return $this->actingAs($viewer->user)->get(route('dashboard'))->assertOk()->inertiaProps('activity');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function mark(Member $member, Task $task, array $values = []): TestResponse
    {
        return $this->actingAs($member->user)->post(route('completion.store', $task), [
            'idempotency_key' => Str::random(32),
            ...$values,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function done(Member $member, Task $task, array $values = []): Completion
    {
        return Completion::factory()->by($member, $task)->create($values);
    }
}
