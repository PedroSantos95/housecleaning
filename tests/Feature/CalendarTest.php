<?php

namespace Tests\Feature;

use App\Models\Completion;
use App\Models\Household;
use App\Models\Member;
use App\Models\Task;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Calendário: who led each day of a month, what they did, and the months one
 * can move to.
 */
class CalendarTest extends TestCase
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

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->pedro, $this->other] = $this->createTwoHouseholds();
        $this->household = $this->pedro->household;
        $this->pedro->update(['name' => 'Pedro']);
        $this->ana = Member::factory()->for($this->household)->create(['name' => 'Ana']);
        $this->rui = Member::factory()->withoutAccount()->for($this->household)->create(['name' => 'Rui', 'emoji' => '🦊']);
        $this->dishes = Task::factory()->for($this->household)->create(['name' => 'Lavar a loiça', 'emoji' => '🍽️', 'points' => 3]);
        $this->bathroom = Task::factory()->for($this->household)->create(['name' => 'Limpar a casa de banho', 'emoji' => null, 'points' => 8]);
    }

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $this->get(route('calendar'))->assertRedirect(route('login'));
        $this->get(route('calendar', '2027-01'))->assertRedirect(route('login'));
    }

    public function test_each_day_has_its_leaders_and_ties_share_it(): void
    {
        $this->done($this->ana, $this->bathroom, '2027-01-01');
        $this->done($this->rui, $this->dishes, '2027-01-01');
        $this->done($this->pedro, $this->dishes, '2027-01-12');
        $this->done($this->rui, $this->dishes, '2027-01-12');
        foreach ([$this->pedro, $this->ana, $this->rui] as $member) {
            $this->done($member, $this->dishes, '2027-01-20');
        }
        // The month before.
        $this->done($this->pedro, $this->bathroom, '2026-12-31');

        $props = $this->calendar();

        $this->assertSame('2027-01', $props['month']);
        $this->assertSame('2027-01-20', $props['today']);
        $this->assertSame([
            '2027-01-01' => [$this->ana->id],
            '2027-01-12' => [$this->pedro->id, $this->rui->id],
            '2027-01-20' => [$this->pedro->id, $this->ana->id, $this->rui->id],
        ], array_column($props['days'], 'leaders', 'day'));
    }

    public function test_a_day_has_who_did_what_with_the_most_points_first(): void
    {
        $dishes = $this->done($this->pedro, $this->dishes, '2027-01-12');
        $forRui = $this->done($this->rui, $this->bathroom, '2027-01-12', [
            'points' => 11, 'bonus_points' => 3, 'logged_by_member_id' => $this->pedro->id,
        ]);
        $again = $this->done($this->rui, $this->dishes, '2027-01-12');
        $tied = $this->done($this->ana, $this->dishes, '2027-01-12');
        $this->done($this->ana, $this->bathroom, '2027-01-12')->delete();

        $ownDishes = fn (Completion $record): array => [
            'id' => $record->id, 'points' => 3, 'bonus_points' => 0,
            'name' => 'Lavar a loiça', 'emoji' => '🍽️', 'logged_by_name' => null,
        ];

        // Ana is not the admin and sees everyone.
        $this->assertSame([
            ['id' => $this->rui->id, 'points' => 14, 'records' => [
                [
                    'id' => $forRui->id, 'points' => 11, 'bonus_points' => 3,
                    'name' => 'Limpar a casa de banho', 'emoji' => null, 'logged_by_name' => 'Pedro',
                ],
                $ownDishes($again),
            ]],
            ['id' => $this->ana->id, 'points' => 3, 'records' => [$ownDishes($tied)]],
            ['id' => $this->pedro->id, 'points' => 3, 'records' => [$ownDishes($dishes)]],
        ], $this->calendar(viewer: $this->ana)['days'][0]['members']);
    }

    public function test_removing_a_record_changes_who_led_the_day(): void
    {
        $this->done($this->pedro, $this->dishes, '2027-01-19');
        $record = $this->done($this->ana, $this->bathroom, '2027-01-19');
        $this->assertSame([$this->ana->id], $this->calendar()['days'][0]['leaders']);

        $this->delete(route('completion.destroy', $record))->assertSessionHasNoErrors();

        $this->assertSame([$this->pedro->id], $this->calendar()['days'][0]['leaders']);
    }

    public function test_months_go_from_the_first_of_the_household_to_this_one(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10T09:00:00Z'));

        $steps = fn (?string $month): array => array_values(array_intersect_key(
            $this->calendar($month),
            array_flip(['previousMonth', 'nextMonth']),
        ));

        $this->assertSame(['2027-02', null], $steps(null));
        $this->assertSame(['2027-02', null], $steps('2027-03'));
        $this->assertSame(['2027-01', '2027-03'], $steps('2027-02'));
        $this->assertSame([null, '2027-02'], $steps('2027-01'));

        foreach (['2026-12', '2027-04', '0000-01', '9999-12', '2027-13', '2027-00', '2027-1', 'abc'] as $month) {
            $this->get("/calendar/{$month}")->assertNotFound();
        }
    }

    public function test_months_follow_the_timezone_of_the_household(): void
    {
        // Already February in Auckland, and still January in Lisbon.
        $this->travelTo(Carbon::parse('2027-01-31T12:00:00Z'));
        $auckland = Household::factory()->create(['timezone' => 'Pacific/Auckland']);
        $member = Member::factory()->admin()->for($auckland)->create();

        $props = $this->calendar(viewer: $member);
        $this->assertSame(['2027-02', null, '2027-02-01'], [$props['month'], $props['previousMonth'], $props['today']]);
        $this->get(route('calendar', '2027-01'))->assertNotFound();

        $this->assertSame('2027-01', $this->calendar()['month']);
        $this->get(route('calendar', '2027-02'))->assertNotFound();
    }

    public function test_a_removed_member_keeps_the_days_they_led(): void
    {
        $this->done($this->ana, $this->bathroom, '2027-01-05');
        $color = $this->ana->color->value;
        $this->actingAs($this->pedro->user)->delete(route('member.destroy', $this->ana))->assertSessionHasNoErrors();
        $this->actingAs($this->pedro->user)->delete(route('member.destroy', $this->rui))->assertSessionHasNoErrors();

        $props = $this->calendar();

        $this->assertSame([$this->ana->id], $props['days'][0]['leaders']);
        $this->assertSame([
            [$this->ana->id, 'Ana', $color],
            [$this->pedro->id, 'Pedro', $this->pedro->color->value],
        ], array_map(fn (array $member): array => [$member['id'], $member['name'], $member['color']], $props['members']));
    }

    public function test_a_closed_month_keeps_the_names_and_colours_it_ended_with(): void
    {
        $this->done($this->ana, $this->dishes, '2027-01-05', ['logged_by_member_id' => $this->pedro->id]);
        $color = $this->ana->color->value;
        $this->travelTo(Carbon::parse('2027-02-10T09:00:00Z'));
        $this->calendar('2027-01');

        $this->ana->update(['name' => 'Ana Maria', 'color' => 'gray', 'emoji' => '🐢']);
        $this->pedro->update(['name' => 'Pedro Miguel']);
        $this->dishes->update(['name' => 'Loiça', 'emoji' => '🧽', 'points' => 50]);
        $eva = Member::factory()->for($this->household)->create(['name' => 'Eva']);

        $props = $this->calendar('2027-01');
        $members = array_column($props['members'], null, 'id');
        $this->assertSame(['Ana', $color, null], [
            $members[$this->ana->id]['name'], $members[$this->ana->id]['color'], $members[$this->ana->id]['emoji'],
        ]);
        $this->assertArrayNotHasKey($eva->id, $members);
        $record = $props['days'][0]['members'][0]['records'][0];
        $this->assertSame(['Lavar a loiça', '🍽️', 3, 'Pedro'], [
            $record['name'], $record['emoji'], $record['points'], $record['logged_by_name'],
        ]);

        // The open month has the current ones.
        $this->assertContains('Ana Maria', array_column($this->calendar()['members'], 'name'));
    }

    public function test_another_household_never_appears(): void
    {
        $task = Task::factory()->for($this->other->household)->create();
        $this->done($this->other, $task, '2027-01-05');
        $this->done($this->ana, $this->dishes, '2027-01-06');

        foreach ([null, '2027-01'] as $month) {
            $props = $this->calendar($month);
            $this->assertSame(['2027-01-06'], array_column($props['days'], 'day'));
            $this->assertNotContains($this->other->id, array_column($props['members'], 'id'));

            $foreign = $this->calendar($month, $this->other);
            $this->assertSame(['2027-01-05'], array_column($foreign['days'], 'day'));
            $this->assertSame([$this->other->id], array_column($foreign['members'], 'id'));
        }
    }

    public function test_an_older_household_does_not_open_months_for_a_newer_one(): void
    {
        $this->travelTo(Carbon::parse('2027-02-10T09:00:00Z'));
        $newer = Member::factory()->admin()->create();

        $this->calendar('2027-01');
        $this->actingAs($newer->user)->get(route('calendar', '2027-01'))->assertNotFound();
    }

    public function test_a_busy_month_takes_no_more_queries_than_a_quiet_one(): void
    {
        $this->done($this->ana, $this->dishes, '2027-01-05');
        $this->calendar();
        $count = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->calendar();

            return count(DB::getQueryLog());
        };
        $quiet = $count();

        foreach (range(1, 20) as $day) {
            $this->done($this->rui, $this->bathroom, sprintf('2027-01-%02d', $day), ['logged_by_member_id' => $this->pedro->id]);
        }

        $this->assertSame($quiet, $count());
    }

    /**
     * @return array<string, mixed>
     */
    private function calendar(?string $month = null, ?Member $viewer = null): array
    {
        return $this->actingAs(($viewer ?? $this->pedro)->user()->sole())->get(route('calendar', $month))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('calendar/Index'))
            ->inertiaProps();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function done(Member $member, Task $task, string $day, array $attributes = []): Completion
    {
        return Completion::factory()->by($member, $task)->create(['done_on' => $day, ...$attributes]);
    }
}
