<?php

namespace Tests\Feature;

use App\Actions\AcceptInvitation;
use App\Enums\Badge;
use App\Enums\TaskFrequency;
use App\Models\Completion;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\MemberBadge;
use App\Models\Task;
use App\Models\User;
use App\Support\Badges;
use App\Support\CompletionService;
use App\Support\Leaderboard;
use App\Support\Streaks;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Streaks and badges reward steady work, without points.
 */
class StreakAndBadgeTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    /** Has no account. */
    private Member $rui;

    private Member $other;

    private Household $household;

    private Task $dishes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-10T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->household = $this->admin->household;
        $this->admin->update(['name' => 'Pedro']);
        $this->ana = Member::factory()->for($this->household)->create(['name' => 'Ana']);
        $this->rui = Member::factory()->withoutAccount()->for($this->household)->create(['name' => 'Rui']);
        $this->dishes = Task::factory()->for($this->household)->create(['name' => 'Lavar a loiça', 'points' => 3]);
    }

    public function test_seven_days_in_a_row_grow_the_streak_and_earn_the_badge_on_the_seventh(): void
    {
        foreach (range(1, 7) as $day) {
            $this->travelTo(Carbon::parse('2027-01-10T09:30:00Z')->addDays($day - 1));

            // Before today's record, the streak of yesterday still shows.
            $this->assertSame($day - 1, $this->streakOnToday($this->ana));
            $this->mark($this->ana);
            $this->assertSame($day, $this->streakOnToday($this->ana));
            $this->assertSame($day === 7, in_array('week_streak', $this->badgesOf($this->ana), true));
        }
    }

    public function test_a_full_day_without_records_breaks_the_streak(): void
    {
        $this->done($this->ana, '2027-01-08', '2027-01-09');

        $this->travelTo(Carbon::parse('2027-01-10T23:59:00Z'));
        $this->assertSame(2, $this->streakOnToday($this->ana));

        $this->travelTo(Carbon::parse('2027-01-11T00:00:00Z'));
        $this->assertSame(0, $this->streakOnToday($this->ana));
        $this->mark($this->ana);
        $this->assertSame(1, $this->streakOnToday($this->ana));
    }

    public function test_an_earlier_day_fills_a_gap_and_an_undone_record_opens_it_again(): void
    {
        $this->done($this->ana, '2027-01-04', '2027-01-05', '2027-01-06', '2027-01-08', '2027-01-09', '2027-01-10');
        $this->assertSame(3, $this->streakOnToday($this->ana));

        $this->mark($this->ana, ['done_on' => '2027-01-07']);
        $this->assertSame(7, $this->streakOnToday($this->ana));
        $this->assertContains('week_streak', $this->badgesOf($this->ana));

        $record = $this->household->completions()->latest('id')->firstOrFail();
        $this->delete(route('completion.destroy', $record))->assertSessionHasNoErrors();

        $this->assertSame(3, $this->streakOnToday($this->ana));
        $this->assertContains('week_streak', $this->badgesOf($this->ana));
    }

    public function test_a_streak_goes_through_the_change_of_month_and_follows_the_day_of_the_household(): void
    {
        $this->done($this->ana, '2027-06-29', '2027-06-30');

        // Already 2 July in Lisbon, so 1 July passed without a record.
        $this->travelTo(Carbon::parse('2027-07-01T22:59:00Z'));
        $this->assertSame(2, Streaks::current($this->household)[$this->ana->id]);
        $this->travelTo(Carbon::parse('2027-07-01T23:00:00Z'));
        $this->assertSame([], Streaks::current($this->household));

        $this->done($this->ana, '2027-07-01', '2027-07-02');
        $this->assertSame(4, Streaks::current($this->household)[$this->ana->id]);
    }

    public function test_the_streak_and_badges_of_everyone_show_on_the_leaderboard(): void
    {
        $this->done($this->rui, '2027-01-09');
        $this->mark($this->admin, ['member_id' => $this->rui->id]);

        foreach ([$this->admin, $this->ana] as $viewer) {
            $this->actingAs($viewer->user)->get(route('leaderboard'))->assertInertia(fn (Assert $page) => $page
                ->where('standings.0.name', 'Rui')
                ->where('standings.0.streak', 2)
                ->where('standings.0.badges', [[
                    'key' => 'first_task',
                    'emoji' => '🌱',
                    'name' => 'Primeira tarefa',
                    'description' => 'Fez a primeira tarefa.',
                    'earned_on' => '2027-01-10',
                ]])
                ->where('standings.1.streak', 0)
                ->where('standings.1.badges', []));
        }

        // The one who entered the record earned nothing.
        $this->assertSame([], $this->badgesOf($this->admin));
    }

    public function test_thirty_days_in_a_row_earn_their_badge(): void
    {
        $days = array_map(fn (int $ago): string => now()->subDays($ago)->toDateString(), range(28, 1));
        $this->done($this->ana, ...$days);
        $this->mark($this->ana);
        $this->assertNotContains('month_streak', $this->badgesOf($this->ana));

        $this->done($this->ana, now()->subDays(29)->toDateString());
        $this->mark($this->ana);
        $this->assertContains('month_streak', $this->badgesOf($this->ana));
    }

    public function test_ten_records_of_one_member_on_one_day_earn_their_badge(): void
    {
        $this->done($this->ana, ...array_fill(0, 8, '2027-01-10'), ...array_fill(0, 5, '2027-01-09'));
        $this->done($this->admin, ...array_fill(0, 5, '2027-01-10'));
        $this->mark($this->ana);
        $this->assertNotContains('ten_in_a_day', $this->badgesOf($this->ana));

        $this->mark($this->ana);
        $this->assertContains('ten_in_a_day', $this->badgesOf($this->ana));
    }

    public function test_one_task_of_each_frequency_earns_its_badge(): void
    {
        $tasks = array_map(
            fn (TaskFrequency $frequency): Task => Task::factory()->for($this->household)->create(['interval_days' => $frequency->value]),
            TaskFrequency::cases(),
        );
        // Of somebody else, so it does not count for Ana.
        Completion::factory()->by($this->admin, $tasks[4])->create();

        foreach ($tasks as $index => $task) {
            $this->assertNotContains('every_frequency', $this->badgesOf($this->ana), "Before task {$index}");
            $this->mark($this->ana, task: $task);
        }

        $this->assertContains('every_frequency', $this->badgesOf($this->ana));
    }

    public function test_a_new_badge_comes_once_with_the_page_after_the_record(): void
    {
        $this->mark($this->ana);
        $flash = $this->flashOf($this->get(route('tasks')));

        // Together with the celebration of the points.
        $this->assertSame('+3', $flash['celebration']['highlight']);
        $this->assertSame([
            'color' => $this->ana->color->value,
            'highlight' => '🌱',
            'title' => 'Novo distintivo: Primeira tarefa',
            'isBig' => true,
        ], $flash['badges']);

        $this->assertNull($this->announcedTo($this->ana));
        $this->mark($this->ana);
        $this->assertNull($this->announcedTo($this->ana));
    }

    public function test_a_record_that_takes_the_lead_and_earns_badges_celebrates_both(): void
    {
        $this->done($this->admin, '2027-01-10');
        $this->done($this->ana, '2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08', '2027-01-09');
        $this->household->completions()->where('member_id', $this->ana->id)->update(['points' => 0]);

        $this->dishes->update(['points' => 5]);
        $this->mark($this->ana);

        $flash = $this->flashOf($this->get(route('dashboard')));

        $this->assertSame('Passou para a frente!', $flash['celebration']['title']);
        $this->assertSame('🌱 🔥', $flash['badges']['highlight']);
        $this->assertSame('Novos distintivos: Primeira tarefa, Semana completa', $flash['badges']['title']);
    }

    public function test_a_badge_from_a_record_of_the_admin_waits_for_its_owner(): void
    {
        $this->mark($this->admin, ['member_id' => $this->ana->id]);
        $this->assertNull($this->announcedTo($this->admin));

        $this->flushSession();
        // A page that does not exist does not use it up.
        $this->actingAs($this->ana->user)->get(route('calendar', '2020-01'))->assertNotFound();
        $this->assertSame('Novo distintivo: Primeira tarefa', $this->announcedTo($this->ana));
        $this->assertNull($this->announcedTo($this->ana));
    }

    public function test_closing_a_month_gives_its_winners_a_badge_that_waits_for_them(): void
    {
        $this->done($this->ana, '2027-01-10');
        $this->done($this->rui, '2027-01-10');
        $this->travelTo(Carbon::parse('2027-02-01T00:30:00Z'));
        $this->artisan('months:close')->assertSuccessful();
        $this->artisan('months:close')->assertSuccessful();

        // Records from before badges existed count too.
        $this->assertSame(['first_task', 'month_winner'], $this->badgesOf($this->ana));
        $this->assertSame(['first_task', 'month_winner'], $this->badgesOf($this->rui));
        $this->assertSame([], $this->badgesOf($this->admin));

        $this->assertNull($this->announcedTo($this->admin));
        $this->flushSession();
        $this->assertSame('Novos distintivos: Primeira tarefa, Vitória do mês', $this->announcedTo($this->ana));
        $this->assertNull($this->announcedTo($this->ana));
    }

    public function test_the_page_that_closes_a_month_announces_the_badge_to_its_winner(): void
    {
        $this->mark($this->ana);
        $this->announcedTo($this->ana);
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));

        $this->assertSame('Novo distintivo: Vitória do mês', $this->announcedTo($this->ana));
    }

    public function test_a_month_without_points_gives_no_badge(): void
    {
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));
        $this->assertNull($this->announcedTo($this->ana));

        $this->assertDatabaseCount('month_results', 1);
        $this->assertDatabaseCount('member_badges', 0);
    }

    public function test_a_new_owner_of_a_place_keeps_its_badges_and_hears_only_of_new_ones(): void
    {
        $this->mark($this->admin, ['member_id' => $this->rui->id]);
        $user = User::factory()->create();
        $invitation = Invitation::factory()->from($this->admin)->create(['member_id' => $this->rui->id]);

        $this->flushSession();
        $this->actingAs($user);
        $this->assertTrue(app(AcceptInvitation::class)->handle($invitation, $user));
        $this->rui->refresh();

        $this->assertNull($this->announcedTo($this->rui));
        $this->get(route('leaderboard'))
            ->assertInertia(fn (Assert $page) => $page->where('standings.0.badges.0.key', 'first_task'));

        $this->done($this->rui, ...array_fill(0, 8, '2027-01-10'));
        $this->mark($this->rui);
        $this->assertSame('Novo distintivo: Dia em cheio', $this->announcedTo($this->rui));
    }

    public function test_badges_stay_after_every_record_is_removed_and_are_not_earned_twice(): void
    {
        $this->mark($this->ana);
        $record = $this->household->completions()->sole();
        app(CompletionService::class)->remove($record);

        $this->assertSame(['first_task'], $this->badgesOf($this->ana));

        $this->mark($this->ana);
        $this->assertSame(['first_task'], $this->badgesOf($this->ana));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->household->badges()->create([
            'member_id' => $this->ana->id, 'badge' => Badge::FirstTask, 'earned_on' => '2027-01-10',
        ]);
    }

    public function test_badges_do_not_change_the_standings_or_the_winner(): void
    {
        $this->done($this->admin, '2027-01-10', '2027-01-10');
        $this->done($this->ana, '2027-01-10');
        $before = Leaderboard::standings($this->household, now());

        foreach (Badge::cases() as $badge) {
            $this->household->badges()->create([
                'member_id' => $this->ana->id, 'badge' => $badge, 'earned_on' => '2027-01-10',
            ]);
        }

        $this->assertSame($before, Leaderboard::standings($this->household, now()));
        $this->travelTo(Carbon::parse('2027-02-01T09:00:00Z'));
        $this->artisan('months:close');
        $standings = $this->household->monthResults()->sole()->standings;
        $this->assertSame(['Pedro'], array_column(array_filter($standings, fn (array $row): bool => $row['isLeader']), 'name'));
    }

    public function test_a_refused_record_earns_nothing(): void
    {
        $this->mark($this->ana, ['done_on' => '2027-01-11'])->assertSessionHasErrors('done_on');
        $this->mark($this->ana, ['member_id' => $this->rui->id])->assertForbidden();
        $this->mark($this->other)->assertNotFound();

        $this->assertDatabaseCount('member_badges', 0);
    }

    public function test_another_household_reads_and_changes_no_badges(): void
    {
        $this->mark($this->ana);
        $badge = $this->household->badges()->sole();

        $this->flushSession();
        $this->assertNull($this->announcedTo($this->other));
        $this->get(route('leaderboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('standings', 1)
                ->where('standings.0.streak', 0)
                ->where('standings.0.badges', []));

        $this->assertNull(MemberBadge::query()->find($badge->id));
        $this->assertSame(404, Gate::inspect('view', $badge)->status());
        $this->assertSame(404, Gate::inspect('delete', $badge)->status());
        $this->assertSame([], Badges::byMember($this->other->household));

        // In their own household everyone reads and nobody writes.
        $this->actingAs($this->admin->user);
        $this->assertTrue(Gate::allows('view', $badge));
        $this->assertTrue(Gate::denies('create', MemberBadge::class));
        $this->assertTrue(Gate::denies('update', $badge));
        $this->assertTrue(Gate::denies('delete', $badge));
    }

    public function test_every_badge_has_its_texts(): void
    {
        foreach (Badge::cases() as $badge) {
            $this->assertStringStartsNotWith('badge.', $badge->label());
            $this->assertStringStartsNotWith('badge.', $badge->description());
        }
    }

    /**
     * What a page brings to celebrate. `assertInertiaFlash()` only reads what
     * the session keeps for the next one.
     *
     * @return array<string, mixed>
     */
    private function flashOf(TestResponse $response): array
    {
        return $response->assertOk()->inertiaPage()['flash'] ?? [];
    }

    /** The badges announced when a member opens Hoje, or null without any. */
    private function announcedTo(Member $member): ?string
    {
        return $this->flashOf($this->actingAs($member->user)->get(route('dashboard')))['badges']['title'] ?? null;
    }

    private function streakOnToday(Member $member): int
    {
        return $this->actingAs($member->user)->get(route('dashboard'))->assertOk()->inertiaProps('streak');
    }

    /**
     * @return list<string>
     */
    private function badgesOf(Member $member): array
    {
        return array_column(Badges::byMember($this->household)[$member->id] ?? [], 'key');
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function mark(Member $member, array $values = [], ?Task $task = null): TestResponse
    {
        return $this->actingAs($member->user)->post(route('completion.store', $task ?? $this->dishes), [
            'idempotency_key' => Str::random(32),
            ...$values,
        ]);
    }

    /** Records that did not go through the service, like those from before badges. */
    private function done(Member $member, string ...$days): void
    {
        foreach ($days as $day) {
            Completion::factory()->by($member, $this->dishes)->create(['done_on' => $day]);
        }
    }
}
