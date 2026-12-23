<?php

namespace Tests\Feature;

use App\Enums\MemberColor;
use App\Enums\MemberRole;
use App\Models\Household;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class HouseholdTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        return [
            'today' => ['dashboard', 'Dashboard'],
            'calendar' => ['calendar', 'calendar/Index'],
            'leaderboard' => ['leaderboard', 'leaderboard/Index'],
            'tasks' => ['tasks', 'tasks/Index'],
            'household' => ['household.show', 'household/Show'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function routes(): array
    {
        return array_map(fn (array $page): array => [$page[0]], self::pages());
    }

    #[DataProvider('pages')]
    public function test_a_member_opens_the_page(string $route, string $component): void
    {
        [$own] = $this->createTwoHouseholds();

        $this->actingAs($own->user)
            ->get(route($route))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('auth.household', [
                    'id' => $own->household->id,
                    'name' => $own->household->name,
                    'timezone' => 'Europe/Lisbon',
                ])
                ->where('auth.member.id', $own->id)
                ->where('auth.member.role', 'admin')
                ->missing('auth.user.member'),
            );
    }

    #[DataProvider('routes')]
    public function test_a_person_without_a_household_is_sent_to_the_welcome_screen(string $route): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route($route))
            ->assertRedirect(route('household.create'));
    }

    #[DataProvider('routes')]
    public function test_guests_and_unverified_people_do_not_open_the_page(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create())
            ->get(route($route))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_the_welcome_screen_creates_the_household_with_its_admin(): void
    {
        $user = User::factory()->create(['name' => 'Ana Exemplo']);

        $this->actingAs($user)
            ->get(route('household.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('household/Create')
                ->where('auth.household', null),
            );

        $this->post(route('household.store'), ['name' => '  Casa da Conceição '])
            ->assertRedirect(route('dashboard'));

        $household = Household::sole();
        $member = $household->members()->sole();

        $this->assertSame('Casa da Conceição', $household->name);
        $this->assertSame('Europe/Lisbon', $household->timezone);
        $this->assertSame($user->id, $member->user_id);
        $this->assertSame('Ana Exemplo', $member->name);
        $this->assertSame(MemberRole::Admin, $member->role);
        $this->assertSame(MemberColor::cases()[0], $member->color);
        $this->assertNull($member->emoji);

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_guests_and_unverified_people_cannot_create_a_household(): void
    {
        $this->post(route('household.store'), ['name' => 'Casa'])->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create())
            ->post(route('household.store'), ['name' => 'Casa'])
            ->assertRedirect(route('verification.notice'));

        $this->assertDatabaseEmpty('households');
    }

    public function test_the_household_name_is_required_and_limited(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('household.store'), ['name' => '  '])
            ->assertSessionHasErrors(['name' => 'O campo nome da casa é obrigatório.']);
        $this->post(route('household.store'), ['name' => str_repeat('a', 61)])
            ->assertSessionHasErrors('name');
        $this->post(route('household.store'), ['name' => ['Casa']])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseEmpty('households');
    }

    public function test_no_household_is_left_behind_when_the_member_cannot_be_created(): void
    {
        Member::creating(fn () => throw new RuntimeException('Simulated failure.'));

        $this->actingAs(User::factory()->create())
            ->post(route('household.store'), ['name' => 'Casa'])
            ->assertServerError();

        $this->assertDatabaseEmpty('households');
        $this->assertDatabaseEmpty('members');
    }

    public function test_a_second_household_is_refused(): void
    {
        [$own] = $this->createTwoHouseholds();
        $this->actingAs($own->user);

        $this->get(route('household.create'))->assertRedirect(route('dashboard'));
        $this->post(route('household.store'), ['name' => 'Segunda casa'])->assertForbidden();

        $this->assertDatabaseMissing('households', ['name' => 'Segunda casa']);
        $this->assertDatabaseCount('members', 2);
    }

    public function test_a_household_created_at_the_same_moment_is_refused(): void
    {
        [$other] = $this->createTwoHouseholds();
        $user = User::factory()->create();
        $raced = false;

        // The other request commits after this one was authorised.
        Household::creating(function () use ($user, $other, &$raced): void {
            if (! $raced) {
                $raced = true;
                $other->household->members()->create([
                    'user_id' => $user->id,
                    'name' => 'Rival',
                    'role' => MemberRole::Member,
                    'color' => MemberColor::Gray,
                ]);
            }
        });

        $this->actingAs($user)
            ->post(route('household.store'), ['name' => 'Segunda casa'])
            ->assertForbidden();

        $this->assertTrue($raced);
        $this->assertDatabaseMissing('households', ['name' => 'Segunda casa']);
    }

    public function test_the_database_allows_one_membership_per_user(): void
    {
        [$own, $other] = $this->createTwoHouseholds();

        Member::factory()->withoutAccount()->count(2)->for($own->household)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        Member::factory()->for($other->household)->for($own->user)->create();
    }

    public function test_members_get_the_first_free_colour(): void
    {
        $household = Household::factory()->create();
        $members = collect(range(1, 10))->map(
            fn () => Member::factory()->withoutAccount()->for($household)->create(),
        );

        $this->assertSame(MemberColor::cases(), $members->pluck('color')->all());
        $this->assertNull($household->nextColor());

        $members[3]->delete();

        $this->assertSame(MemberColor::cases()[3], $household->nextColor());
    }

    public function test_the_admin_renames_the_household(): void
    {
        [$own, $other] = $this->createTwoHouseholds();
        $this->actingAs($own->user);

        $this->get(route('household.show'))
            ->assertInertia(fn (Assert $page) => $page->where('canUpdate', true));
        $this->patch(route('household.update', $own->household), ['name' => 'Casa nova'])
            ->assertRedirect(route('household.show'));

        $this->assertSame('Casa nova', $own->household->refresh()->name);
        $this->assertNotSame('Casa nova', $other->household->refresh()->name);

        $this->patch(route('household.update', $own->household), ['name' => ''])
            ->assertSessionHasErrors('name');
    }

    public function test_a_plain_member_cannot_rename_the_household(): void
    {
        [$admin] = $this->createTwoHouseholds();
        $member = Member::factory()->for($admin->household)->create();
        $this->actingAs($member->user);

        $this->get(route('household.show'))
            ->assertInertia(fn (Assert $page) => $page->where('canUpdate', false));
        $this->patch(route('household.update', $admin->household), ['name' => 'Tomada'])
            ->assertForbidden();

        $this->assertDatabaseMissing('households', ['name' => 'Tomada']);
    }

    public function test_another_or_unknown_household_is_not_found(): void
    {
        [$own, $other] = $this->createTwoHouseholds();

        foreach ([$own->user, User::factory()->create()] as $user) {
            $this->actingAs($user);

            $this->patch(route('household.update', $other->household), ['name' => 'Tomada'])->assertNotFound();
            // Invalid input does not reveal that the household exists.
            $this->patch(route('household.update', $other->household), ['name' => ''])->assertNotFound();
            $this->patch(route('household.update', 999999), ['name' => 'Tomada'])->assertNotFound();
        }

        $this->assertDatabaseMissing('households', ['name' => 'Tomada']);
    }

    public function test_signed_in_people_skip_the_public_page(): void
    {
        $this->get(route('home'))->assertOk();

        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_deleting_the_last_account_deletes_the_household(): void
    {
        [$own, $other] = $this->createTwoHouseholds();
        $withoutAccount = Member::factory()->withoutAccount()->for($own->household)->create();

        $this->actingAs($own->user)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertModelMissing($own->household);
        $this->assertDatabaseMissing('members', ['id' => $withoutAccount->id]);
        $this->assertModelExists($other->household);
    }

    public function test_deleting_an_account_keeps_the_member_while_others_use_the_household(): void
    {
        [$admin] = $this->createTwoHouseholds();
        $member = Member::factory()->for($admin->household)->create();

        $this->actingAs($member->user)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertDatabaseMissing('users', ['id' => $member->user_id]);
        $this->assertDatabaseHas('members', ['id' => $member->id, 'user_id' => null, 'name' => $member->name]);
        $this->assertModelExists($admin->household);
    }
}
