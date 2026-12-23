<?php

namespace Tests\Feature;

use App\Enums\ProposalStatus;
use App\Models\Completion;
use App\Models\Member;
use App\Models\PointsProposal;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PointsProposalTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $member;

    private Member $other;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->member = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->task = Task::factory()->for($this->admin->household)->create(['name' => 'Limpar a casa de banho', 'points' => 8]);
    }

    public function test_a_member_proposes_points_and_the_household_sees_it(): void
    {
        $this->actingAs($this->member->user)
            ->post(route('proposal.store', $this->task), ['points' => '12', 'reason' => '  Demora   uma hora '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('tasks'))
            ->assertInertiaFlash('toast.type', 'success');

        // Nothing changes until the admin decides.
        $this->assertSame(8, $this->task->refresh()->points);

        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page
            ->where('tasks.0.own_proposal', ['points' => 12, 'reason' => 'Demora uma hora'])
            ->where('openProposals', 1));

        $reader = Member::factory()->for($this->admin->household)->create();

        foreach ([[$this->admin, true], [$this->member, false], [$reader, false]] as [$viewer, $canDecide]) {
            $this->actingAs($viewer->user)->get(route('proposals'))->assertInertia(fn (Assert $page) => $page
                ->component('proposals/Index')
                ->has('open', 1)
                ->where('open.0.task_name', 'Limpar a casa de banho')
                ->where('open.0.task_points', 8)
                ->where('open.0.points', 12)
                ->where('open.0.reason', 'Demora uma hora')
                ->where('open.0.member_name', 'Ana')
                ->where('decided', [])
                ->where('canDecide', $canDecide));
        }

        $this->get(route('tasks'))->assertInertia(fn (Assert $page) => $page->where('tasks.0.own_proposal', null));
    }

    public function test_another_proposal_replaces_the_open_one_of_the_same_member_only(): void
    {
        $second = Member::factory()->for($this->admin->household)->create();
        $others = PointsProposal::factory()->by($second, $this->task)->create(['points' => 20]);

        $this->actingAs($this->member->user);
        $this->post(route('proposal.store', $this->task), ['points' => '12', 'reason' => 'Primeira']);
        $first = PointsProposal::query()->where('member_id', $this->member->id)->sole();
        $this->post(route('proposal.store', $this->task), ['points' => '15'])->assertSessionHasNoErrors();

        $this->get(route('proposals'))->assertInertia(fn (Assert $page) => $page
            ->has('open', 2)
            ->where('open.0.id', $others->id)
            ->where('open.1.points', 15)
            ->where('open.1.reason', null)
            // The replaced one is not an outcome.
            ->where('decided', []));

        // An admin whose list still shows the first one does not accept it.
        $this->actingAs($this->admin->user)->patch(route('proposal.accept', $first))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => __('proposal.not_open')]);
        $this->assertSame(8, $this->task->refresh()->points);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'missing' => ['points', ''],
            'zero' => ['points', '0'],
            'above the limit' => ['points', '101'],
            'decimal' => ['points', '2.5'],
            'text' => ['points', 'abc'],
            'list' => ['points', ['5']],
            'the current value' => ['points', '8'],
            'reason too long' => ['reason', str_repeat('é', 201)],
            'reason list' => ['reason', ['a']],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_proposals_are_refused(string $field, mixed $value): void
    {
        $this->actingAs($this->member->user)
            ->post(route('proposal.store', $this->task), ['points' => '12', 'reason' => '', $field => $value])
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('points_proposals', 0);
    }

    public function test_the_limits_are_accepted(): void
    {
        $this->actingAs($this->member->user);

        foreach (['1', '100'] as $points) {
            $this->post(route('proposal.store', $this->task), ['points' => $points, 'reason' => str_repeat('é', 200)])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(1, PointsProposal::query()->open()->count());
    }

    public function test_accepting_changes_the_task_once_and_leaves_records_alone(): void
    {
        $completion = Completion::factory()->by($this->member, $this->task)->create();
        $proposal = PointsProposal::factory()->by($this->member, $this->task)->create(['points' => 12]);
        $second = Member::factory()->for($this->admin->household)->create();
        $open = PointsProposal::factory()->by($second, $this->task)->create(['points' => 20]);

        $this->travelTo('2027-01-05 23:30:00');
        $this->actingAs($this->admin->user)->patch(route('proposal.accept', $proposal))
            ->assertRedirect(route('proposals'))
            ->assertInertiaFlash('toast', [
                'type' => 'success',
                'message' => '«Limpar a casa de banho» passa a valer 12 pontos.',
            ]);

        $this->assertSame(12, $this->task->refresh()->points);
        $this->assertSame(8, $completion->refresh()->points);
        $this->assertSame(ProposalStatus::Open, $open->refresh()->status);

        // The admin then sets other points, and a late second tap keeps them.
        $this->task->update(['points' => 9]);
        $this->patch(route('proposal.accept', $proposal))->assertInertiaFlash('toast.type', 'error');
        $this->patch(route('proposal.decline', $proposal))->assertInertiaFlash('toast.type', 'error');
        $this->assertSame(9, $this->task->refresh()->points);

        $this->actingAs($this->member->user)->get(route('proposals'))->assertInertia(fn (Assert $page) => $page
            ->has('open', 1)
            ->has('decided', 1)
            ->where('decided.0.status', 'accepted')
            ->where('decided.0.points', 12)
            ->where('decided.0.decided_by_name', $this->admin->name)
            ->where('decided.0.decided_on', '2027-01-05'));
    }

    public function test_the_day_of_a_decision_follows_the_household(): void
    {
        $proposal = PointsProposal::factory()->by($this->member, $this->task)->create();

        // Already the next day in Lisbon, in summer.
        $this->travelTo('2027-07-05 23:30:00');
        $this->actingAs($this->admin->user)->patch(route('proposal.decline', $proposal));

        $this->get(route('proposals'))->assertInertia(fn (Assert $page) => $page->where('decided.0.decided_on', '2027-07-06'));
    }

    public function test_declining_keeps_the_points_and_the_member_sees_the_outcome(): void
    {
        $proposal = PointsProposal::factory()->by($this->member, $this->task)->create();

        $this->actingAs($this->admin->user)->patch(route('proposal.decline', $proposal))
            ->assertRedirect(route('proposals'))
            ->assertInertiaFlash('toast.type', 'success');
        $this->patch(route('proposal.accept', $proposal))->assertInertiaFlash('toast.type', 'error');

        $this->assertSame(8, $this->task->refresh()->points);
        $this->actingAs($this->member->user)->get(route('proposals'))->assertInertia(fn (Assert $page) => $page
            ->where('open', [])
            ->where('decided.0.status', 'declined'));

        // The member may try again.
        $this->post(route('proposal.store', $this->task), ['points' => '10'])->assertSessionHasNoErrors();
        $this->assertSame(1, PointsProposal::query()->open()->count());
    }

    public function test_a_plain_member_cannot_decide(): void
    {
        $proposal = PointsProposal::factory()->by($this->member, $this->task)->create();
        $this->actingAs($this->member->user);

        $this->patch(route('proposal.accept', $proposal))->assertForbidden();
        $this->patch(route('proposal.decline', $proposal))->assertForbidden();

        $this->assertSame(ProposalStatus::Open, $proposal->refresh()->status);
        $this->assertSame(8, $this->task->refresh()->points);
    }

    public function test_another_household_is_not_found(): void
    {
        $proposal = PointsProposal::factory()->by($this->member, $this->task)->create();
        $this->actingAs($this->other->user);

        $this->post(route('proposal.store', $this->task), ['points' => '5'])->assertNotFound();
        $this->patch(route('proposal.accept', $proposal))->assertNotFound();
        $this->patch(route('proposal.decline', $proposal))->assertNotFound();
        $this->get(route('proposals'))->assertInertia(fn (Assert $page) => $page->where('open', [])->where('decided', []));

        $this->assertSame(['open'], DB::table('points_proposals')->pluck('status')->all());
        $this->assertSame([8], DB::table('tasks')->pluck('points')->all());
    }

    public function test_people_without_a_household_or_an_account_are_sent_away(): void
    {
        $this->post(route('proposal.store', $this->task), ['points' => '5'])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('proposals'))->assertRedirect(route('household.create'));
    }

    public function test_deactivating_a_task_closes_its_open_proposals(): void
    {
        $proposal = PointsProposal::factory()->by($this->member, $this->task)->create();
        $elsewhere = PointsProposal::factory()
            ->by($this->member, Task::factory()->for($this->admin->household)->create())
            ->create();

        $this->actingAs($this->admin->user)->patch(route('task.deactivate', $this->task));

        $this->assertSame(ProposalStatus::Closed, $proposal->refresh()->status);
        $this->assertSame(ProposalStatus::Open, $elsewhere->refresh()->status);
        $this->patch(route('proposal.accept', $proposal))->assertInertiaFlash('toast.type', 'error');

        $this->actingAs($this->member->user)
            ->post(route('proposal.store', $this->task), ['points' => '5'])
            ->assertSessionHasErrors(['points' => __('proposal.task_inactive')]);

        // It stays closed when the task comes back.
        $this->actingAs($this->admin->user)->patch(route('task.reactivate', $this->task));
        $this->assertSame(ProposalStatus::Closed, $proposal->refresh()->status);
    }

    public function test_proposals_do_not_stop_a_task_or_a_household_from_being_deleted(): void
    {
        $recorded = Task::factory()->for($this->admin->household)->create();
        Completion::factory()->by($this->member, $recorded)->create();
        $kept = PointsProposal::factory()->by($this->member, $recorded)->create();
        PointsProposal::factory()->by($this->member, $this->task)->create();
        $this->actingAs($this->admin->user);

        $this->delete(route('task.destroy', $this->task))->assertInertiaFlash('toast.type', 'success');
        // A refused delete keeps the proposals too.
        $this->delete(route('task.destroy', $recorded))->assertInertiaFlash('toast.type', 'error');
        $this->assertSame([$kept->id], PointsProposal::query()->pluck('id')->all());

        $this->patch(route('proposal.decline', $kept));
        $this->admin->household->delete();
        $this->assertDatabaseCount('points_proposals', 0);
    }
}
