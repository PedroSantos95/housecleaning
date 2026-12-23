<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MonthlyPrize;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MonthlyPrizeTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $ana;

    private Member $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->ana = Member::factory()->for($this->admin->household)->create();
    }

    public function test_guests_cannot_set_a_prize(): void
    {
        $this->put(route('prize.update', '2027-01'), ['description' => 'Chocolates'])->assertRedirect(route('login'));

        $this->assertDatabaseEmpty('monthly_prizes');
    }

    public function test_everyone_sees_the_prize_the_admin_set(): void
    {
        $this->from(route('dashboard'));
        $this->set('2027-01', '  Chocolates 🍫 ')->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));

        $this->assertDatabaseHas('monthly_prizes', [
            'household_id' => $this->admin->household_id,
            'month' => '2027-01-01',
            'updated_by_member_id' => $this->admin->id,
        ]);
        $this->assertPrize($this->admin, 'Chocolates 🍫');
        $this->assertPrize($this->ana, 'Chocolates 🍫');
    }

    public function test_without_a_prize_only_the_admin_is_asked_for_one(): void
    {
        foreach ([[$this->admin, true], [$this->ana, false]] as [$member, $canSet]) {
            foreach (['dashboard', 'leaderboard'] as $page) {
                $this->actingAs($member->user)->get(route($page))->assertInertia(fn (Assert $props) => $props
                    ->where('prize', ['month' => '2027-01', 'description' => null, 'updated_at' => null])
                    ->where('canSetPrize', $canSet));
            }
        }
    }

    public function test_changing_the_prize_keeps_one_and_says_when(): void
    {
        $this->set('2027-01', 'Chocolates');
        $this->travelTo(Carbon::parse('2027-01-22T18:00:00Z'));
        $this->set('2027-01', 'Gelado');

        $this->assertDatabaseCount('monthly_prizes', 1);
        $this->assertPrize($this->ana, 'Gelado', '2027-01-22T18:00:00.000000Z');

        // Saving the same text is not a change.
        $this->travelTo(Carbon::parse('2027-01-23T18:00:00Z'));
        $this->set('2027-01', 'Gelado')->assertSessionHasNoErrors();
        $this->assertPrize($this->ana, 'Gelado', '2027-01-22T18:00:00.000000Z');
    }

    public function test_the_prize_of_next_month_waits_for_the_first_in_the_timezone_of_the_household(): void
    {
        $this->travelTo(Carbon::parse('2027-07-31T22:30:00Z'));
        $this->set('2027-07', 'Chocolates');
        $this->set('2027-08', 'Gelado')->assertSessionHasNoErrors();

        $this->assertPrize($this->ana, 'Chocolates');
        $this->get(route('leaderboard'))->assertInertia(fn (Assert $page) => $page->where('nextPrize', null));
        $this->actingAs($this->admin->user)->get(route('leaderboard'))->assertInertia(fn (Assert $page) => $page
            ->where('nextPrize.month', '2027-08')
            ->where('nextPrize.description', 'Gelado'));

        // Already 1 August in Lisbon.
        $this->travelTo(Carbon::parse('2027-07-31T23:30:00Z'));
        $this->assertPrize($this->ana, 'Gelado');
        $this->actingAs($this->admin->user)->get(route('leaderboard'))->assertInertia(fn (Assert $page) => $page
            ->where('nextPrize.month', '2027-09')
            ->where('nextPrize.description', null));
    }

    public function test_the_next_month_of_december_is_in_the_next_year(): void
    {
        $this->travelTo(Carbon::parse('2027-12-31T12:00:00Z'));

        $this->set('2028-01', 'Gelado')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('monthly_prizes', ['month' => '2028-01-01']);
    }

    #[DataProvider('closedMonths')]
    public function test_other_months_take_no_prize(string $month): void
    {
        $this->set($month, 'Chocolates')->assertSessionHasErrors(['description' => __('prize.month_not_open')]);

        $this->assertDatabaseEmpty('monthly_prizes');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function closedMonths(): array
    {
        return ['last month' => ['2026-12'], 'two months ahead' => ['2027-03'], 'a year ago' => ['2026-01']];
    }

    public function test_a_month_that_does_not_exist_is_not_found(): void
    {
        $this->actingAs($this->admin->user)->put('/prizes/2027-13', ['description' => 'Chocolates'])->assertNotFound();
    }

    #[DataProvider('invalidDescriptions')]
    public function test_an_invalid_prize_is_refused_and_the_old_one_stays(mixed $description): void
    {
        $this->set('2027-01', 'Chocolates');
        $this->set('2027-01', $description)->assertSessionHasErrors('description');

        $this->assertPrize($this->ana, 'Chocolates');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidDescriptions(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'only spaces' => ["  \t\n "],
            'only spaces that do not break or show' => ["\u{00A0}\u{200B}"],
            '121 characters' => [str_repeat('é', 121)],
            'a list' => [['Chocolates']],
        ];
    }

    public function test_a_prize_can_have_120_characters_with_emoji(): void
    {
        $prize = str_repeat('é', 119).'🍫';

        $this->set('2027-01', $prize)->assertSessionHasNoErrors();
        $this->assertPrize($this->ana, $prize);
    }

    public function test_html_in_the_prize_stays_text(): void
    {
        $html = '<script>alert(1)</script>';
        $this->set('2027-01', $html)->assertSessionHasNoErrors();

        $this->assertPrize($this->ana, $html);
        foreach (['dashboard', 'leaderboard'] as $page) {
            $this->get(route($page))->assertDontSee('<script>alert(1)', false);
        }
    }

    public function test_a_plain_member_cannot_set_or_change_a_prize(): void
    {
        $this->set('2027-01', 'Gelado', $this->ana)->assertForbidden();
        $this->assertDatabaseEmpty('monthly_prizes');

        $this->set('2027-01', 'Chocolates');
        $this->set('2027-01', 'Gelado', $this->ana)->assertForbidden();
        $this->set('2027-02', 'Gelado', $this->ana)->assertForbidden();
        $this->assertDatabaseCount('monthly_prizes', 1);
        $this->assertPrize($this->ana, 'Chocolates');
    }

    public function test_another_household_neither_reads_nor_changes_the_prize(): void
    {
        $this->set('2027-01', 'Chocolates');
        $this->set('2027-02', 'Gelado');

        $foreign = ['household' => $this->admin->household_id, 'household_id' => $this->admin->household_id];
        foreach (['dashboard', 'leaderboard'] as $page) {
            $this->actingAs($this->other->user)->get(route($page, $foreign))
                ->assertInertia(fn (Assert $props) => $props->where('prize.description', null))
                ->assertDontSee('Chocolates')
                ->assertDontSee('Gelado');
        }

        $this->put(route('prize.update', '2027-01'), ['description' => 'Pizza', ...$foreign])->assertSessionHasNoErrors();
        $this->assertPrize($this->other, 'Pizza');
        $this->assertPrize($this->ana, 'Chocolates');
    }

    public function test_the_database_refuses_a_second_prize_for_a_month(): void
    {
        MonthlyPrize::factory()->by($this->admin)->create();
        // Another household has its own.
        MonthlyPrize::factory()->by($this->other)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        MonthlyPrize::factory()->by($this->admin)->create();
    }

    public function test_two_requests_that_arrive_together_leave_one_prize(): void
    {
        // Another request saves right after this one looked and found none.
        $saved = false;
        DB::listen(function (QueryExecuted $query) use (&$saved): void {
            if ($saved || ! str_starts_with($query->sql, 'select * from "monthly_prizes"')) {
                return;
            }

            $saved = true;
            DB::table('monthly_prizes')->insert([
                'household_id' => $this->admin->household_id,
                'month' => '2027-01-01',
                'description' => 'Chocolates',
                'updated_by_member_id' => $this->admin->id,
            ]);
        });

        $this->set('2027-01', 'Gelado')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($saved);

        $this->assertDatabaseCount('monthly_prizes', 1);
        $this->assertPrize($this->ana, 'Gelado');
    }

    public function test_a_household_with_a_prize_can_be_deleted(): void
    {
        MonthlyPrize::factory()->by($this->other)->create();

        $this->other->household->delete();

        $this->assertDatabaseEmpty('monthly_prizes');
    }

    private function set(string $month, mixed $description, ?Member $by = null): TestResponse
    {
        return $this->actingAs(($by ?? $this->admin)->user)
            ->put(route('prize.update', $month), ['description' => $description]);
    }

    /**
     * Check both pages, which show the same prize.
     */
    private function assertPrize(Member $viewer, string $description, ?string $changedAt = null): void
    {
        foreach (['dashboard', 'leaderboard'] as $page) {
            $prize = $this->actingAs($viewer->user)->get(route($page))->assertOk()->inertiaProps('prize');

            $this->assertSame($description, $prize['description'], $page);
            if ($changedAt !== null) {
                $this->assertSame($changedAt, $prize['updated_at'], $page);
            }
        }
    }
}
