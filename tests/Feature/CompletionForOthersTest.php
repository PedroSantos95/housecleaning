<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Support\CompletionReport;
use App\Support\HouseholdTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The admin records what other members did.
 */
class CompletionForOthersTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    /** Has no account. */
    private Member $rui;

    private Member $other;

    private Task $dishes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->admin->update(['name' => 'Pedro']);
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->rui = Member::factory()->for($this->admin->household)->withoutAccount()->create(['name' => 'Rui']);
        $this->dishes = Task::factory()->for($this->admin->household)->create([
            'name' => 'Lavar a loiça', 'points' => 3, 'interval_days' => 1,
        ]);
    }

    public function test_the_points_go_to_the_member_the_admin_chose(): void
    {
        $this->actingAs($this->admin->user);

        foreach ([$this->ana, $this->rui] as $member) {
            $this->markFor($member->id)
                ->assertSessionHasNoErrors()
                ->assertInertiaFlash('toast', [
                    'type' => 'success',
                    'message' => "{$member->name} ganhou 3 pontos: «Lavar a loiça».",
                    'undo' => Completion::query()->max('id'),
                ]);
            $this->assertDatabaseHas('completions', [
                'member_id' => $member->id,
                'logged_by_member_id' => $this->admin->id,
                'done_on' => '2027-01-20',
            ]);
        }

        $this->assertSame([$this->ana->id => 3, $this->rui->id => 3], $this->points());
    }

    public function test_without_a_choice_or_with_their_own_name_it_is_the_admin(): void
    {
        $this->actingAs($this->admin->user);

        foreach ([null, '', $this->admin->id, (string) $this->admin->id] as $id) {
            $this->markFor($id)->assertInertiaFlash('toast.message', 'Ganhou 3 pontos: «Lavar a loiça».');
        }

        $this->assertSame([$this->admin->id => 12], $this->points());
    }

    public function test_the_admin_combines_another_member_and_an_earlier_day(): void
    {
        $this->actingAs($this->admin->user)->markFor($this->rui->id, ['done_on' => '2027-01-18'])
            ->assertInertiaFlash('toast.message', 'Rui ganhou 3 pontos: «Lavar a loiça», feita a 18/01/2027.');
        $this->assertDatabaseHas('completions', ['member_id' => $this->rui->id, 'done_on' => '2027-01-18']);

        $this->markFor($this->rui->id, ['done_on' => '2027-01-12'])->assertSessionHasErrors('done_on');
        $this->assertDatabaseCount('completions', 1);
    }

    public function test_a_plain_member_cannot_record_for_anyone_else(): void
    {
        $removed = $this->removedMember();
        $this->actingAs($this->ana->user);

        foreach ([$this->admin->id, $this->rui->id, $removed->id, $this->other->id, 999, 'x', [$this->ana->id]] as $id) {
            $this->markFor($id)->assertForbidden();
        }
        $this->assertDatabaseCount('completions', 0);

        // Naming themselves is not recording for somebody else.
        $this->markFor($this->ana->id)->assertSessionHasNoErrors();
        $this->assertSame([$this->ana->id => 3], $this->points());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wrongMembers(): array
    {
        return [
            'removed' => ['removed'],
            'of another household' => ['foreign'],
            'unknown' => ['unknown'],
            'text' => ['text'],
            'list' => ['list'],
        ];
    }

    #[DataProvider('wrongMembers')]
    public function test_a_member_who_is_not_in_the_household_is_refused(string $which): void
    {
        $id = match ($which) {
            'removed' => $this->removedMember()->id,
            'foreign' => $this->other->id,
            'unknown' => 999,
            'text' => 'ana',
            default => [$this->ana->id],
        };

        $this->actingAs($this->admin->user)->markFor($id)->assertSessionHasErrors([
            'member_id' => 'Essa pessoa não faz parte da casa. Escolha outra.',
        ]);
        $this->assertDatabaseCount('completions', 0);
    }

    public function test_a_retry_after_the_member_was_removed_gets_the_first_answer(): void
    {
        $key = Str::random(32);
        $this->actingAs($this->admin->user)->markFor($this->rui->id, ['idempotency_key' => $key]);
        $this->rui->update(['removed_at' => now()]);

        $this->markFor($this->rui->id, ['idempotency_key' => $key])
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.message', 'Rui ganhou 3 pontos: «Lavar a loiça».');
        $this->assertDatabaseCount('completions', 1);
    }

    public function test_the_list_says_who_entered_a_record_for_somebody_else(): void
    {
        $this->actingAs($this->admin->user)->markFor($this->ana->id);
        $this->markFor(null);

        $this->get(route('completions'))->assertInertia(fn (Assert $page) => $page
            ->where('completions.0.member_name', 'Pedro')
            ->where('completions.0.logged_by_name', null)
            ->where('completions.1.member_name', 'Ana')
            ->where('completions.1.logged_by_name', 'Pedro'));

        // Ana sees it too, in her own list.
        $this->actingAs($this->ana->user)->get(route('completions'))->assertInertia(fn (Assert $page) => $page
            ->has('completions', 1)
            ->where('completions.0.logged_by_name', 'Pedro'));
    }

    public function test_only_the_admin_gets_the_active_members_to_choose_from(): void
    {
        $this->removedMember();
        // The admin comes first, also when somebody joined before.
        $this->ana->update(['role' => 'admin']);
        $this->admin->update(['role' => 'member']);

        foreach (['dashboard', 'tasks'] as $name) {
            $this->actingAs($this->ana->refresh()->user)->get(route($name))->assertInertia(fn (Assert $page) => $page
                ->where('members', array_map(
                    fn (Member $member): array => [
                        'id' => $member->id, 'name' => $member->name, 'color' => $member->color->value,
                    ],
                    [$this->ana, $this->admin, $this->rui],
                )));
            $this->actingAs($this->admin->refresh()->user)->get(route($name))
                ->assertInertia(fn (Assert $page) => $page->where('members', []));
        }
    }

    private function removedMember(): Member
    {
        return Member::factory()->for($this->admin->household)->withoutAccount()->create(['removed_at' => now()]);
    }

    /**
     * @return array<int, int>
     */
    private function points(): array
    {
        $household = $this->admin->household;

        return CompletionReport::pointsByMember(
            $household,
            HouseholdTime::thisMonth($household),
            HouseholdTime::today($household),
        );
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function markFor(mixed $memberId, array $values = []): TestResponse
    {
        return $this->post(route('completion.store', $this->dishes), [
            'idempotency_key' => Str::random(32),
            'member_id' => $memberId,
            ...$values,
        ]);
    }
}
