<?php

namespace Tests\Feature;

use App\Actions\AcceptInvitation;
use App\Enums\MemberColor;
use App\Enums\MemberRole;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberWithoutAccountTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $other;

    private Member $rui;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->admin->update(['name' => 'Marta']);
        $this->rui = Member::factory()->withoutAccount()->for($this->admin->household)->create(['name' => 'Rui']);
    }

    public function test_the_admin_adds_a_person_by_name(): void
    {
        $this->actingAs($this->admin->user)
            ->post(route('member.store'), ['name' => '  Zé   Exemplo '])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('household.show'));

        $member = Member::query()->latest('id')->firstOrFail();
        $this->assertSame('Zé Exemplo', $member->name);
        $this->assertNull($member->user_id);
        $this->assertSame(MemberRole::Member, $member->role);
        $this->assertSame(MemberColor::cases()[2], $member->color);
        $this->assertSame($this->admin->household_id, $member->household_id);

        $this->get(route('household.show'))->assertInertia(fn (Assert $page) => $page
            ->has('members', 3)
            ->where('members.0.hasAccount', true)
            ->where('members.2.name', 'Zé Exemplo')
            ->where('members.2.hasAccount', false)
            ->where('members.2.canUpdate', true)
            ->where('members.2.canRemove', true),
        );
    }

    public function test_the_name_is_required_and_has_a_limit(): void
    {
        $this->actingAs($this->admin->user);

        foreach (['', '   ', str_repeat('a', 61), ['Ana']] as $name) {
            $this->post(route('member.store'), ['name' => $name])->assertSessionHasErrors('name');
            $this->patch(route('member.update', $this->rui), ['name' => $name])->assertSessionHasErrors('name');
        }

        $this->assertDatabaseCount('members', 3);
        $this->assertSame('Rui', $this->rui->refresh()->name);
    }

    public function test_active_members_cannot_share_a_name(): void
    {
        $this->rui->update(['name' => 'Érica']);
        $this->actingAs($this->admin->user);

        foreach (['Érica', 'éRICA', 'marta'] as $name) {
            $this->post(route('member.store'), ['name' => $name])
                ->assertSessionHasErrors(['name' => __('member.name_taken')]);
        }
        $this->patch(route('member.update', $this->rui), ['name' => 'MARTA'])->assertSessionHasErrors('name');
        $this->assertDatabaseCount('members', 3);

        // Their own name in another case is fine.
        $this->patch(route('member.update', $this->rui), ['name' => 'érica'])->assertSessionHasNoErrors();
        $this->assertSame('érica', $this->rui->refresh()->name);

        // Other households and removed members do not hold a name.
        $this->other->update(['name' => 'Sara']);
        $this->actingAs($this->other->user)->post(route('member.store'), ['name' => 'Érica'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin->user)->delete(route('member.destroy', $this->rui));
        $this->post(route('member.store'), ['name' => 'Érica'])->assertSessionHasNoErrors();
    }

    public function test_a_person_who_joins_with_a_taken_name_gets_a_number(): void
    {
        foreach (['Rui 2', 'rui 3'] as $expected) {
            $user = User::factory()->create(['name' => strtok($expected, ' ')]);
            $invitation = Invitation::factory()->from($this->admin)->create();

            $this->assertTrue(app(AcceptInvitation::class)->handle($invitation, $user));
            $this->assertSame($expected, $user->refresh()->member->name);
        }
    }

    public function test_an_eleventh_member_cannot_be_added(): void
    {
        $this->actingAs($this->admin->user);
        foreach (range(3, 10) as $number) {
            $this->post(route('member.store'), ['name' => "Pessoa {$number}"])->assertSessionHasNoErrors();
        }

        $this->post(route('member.store'), ['name' => 'Pessoa 11'])
            ->assertSessionHasErrors(['name' => __('member.household_full')]);

        $this->assertSame(10, $this->admin->household->activeMembers()->count());
        $this->assertCount(10, $this->admin->household->activeMembers()->pluck('color')->unique());
    }

    public function test_the_admin_renames_and_removes_a_member_without_an_account(): void
    {
        [$invitation] = $this->invite();
        $this->actingAs($this->admin->user);

        $this->patch(route('member.update', $this->rui), ['name' => 'Rui Exemplo'])
            ->assertRedirect(route('household.show'));
        $this->assertSame('Rui Exemplo', $this->rui->refresh()->name);

        $this->delete(route('member.destroy', $this->rui))->assertRedirect(route('household.show'));
        $this->assertNotNull($this->rui->refresh()->removed_at);
        $this->assertNotNull($invitation->refresh()->revoked_at);

        $this->patch(route('member.update', $this->rui), ['name' => 'Fantasma'])->assertNotFound();
        $this->post(route('member.invite', $this->rui))->assertNotFound();
        $this->assertSame('Rui Exemplo', $this->rui->refresh()->name);
    }

    public function test_only_the_admin_of_the_household_adds_renames_and_invites(): void
    {
        $plain = Member::factory()->for($this->admin->household)->create();
        $requests = [
            ['post', route('member.store'), ['name' => 'Intruso']],
            ['patch', route('member.update', $this->rui), ['name' => 'Intruso']],
            ['post', route('member.invite', $this->rui), []],
        ];

        foreach ($requests as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertRedirect(route('login'));
        }

        $this->actingAs($plain->user);
        foreach ($requests as [$method, $url, $data]) {
            $this->{$method}($url, $data)->assertForbidden();
        }

        $this->actingAs($this->other->user);
        $this->patch(route('member.update', $this->rui), ['name' => 'Intruso'])->assertNotFound();
        $this->post(route('member.invite', $this->rui))->assertNotFound();
        // The admin of another household only ever adds to their own.
        $this->post(route('member.store'), ['name' => 'Intruso', 'household_id' => $this->admin->household_id]);
        $this->assertSame(2, $this->other->household->members()->count());

        $this->assertSame(3, $this->admin->household->members()->count());
        $this->assertSame('Rui', $this->rui->refresh()->name);
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_the_admin_creates_a_personal_invitation(): void
    {
        $this->freezeSecond();
        $this->actingAs($this->admin->user)
            ->post(route('member.invite', $this->rui))
            ->assertRedirect(route('household.show'));

        $invitation = Invitation::query()->sole();
        $this->assertSame($this->rui->id, $invitation->member_id);
        $this->assertTrue($invitation->expires_at->equalTo(now()->addDays(7)));
        $this->assertSame('Rui', session('inertia.flash_data.invitationFor'));
        $this->assertSame(
            $invitation->token_hash,
            Invitation::hashToken(basename((string) session('inertia.flash_data.invitationUrl'))),
        );

        $this->get(route('household.show'))
            ->assertInertia(fn (Assert $page) => $page->where('invitations.0.member_id', $this->rui->id));

        $this->delete(route('invitation.destroy', $invitation));
        $this->assertNotNull($invitation->refresh()->revoked_at);
    }

    public function test_a_member_with_an_account_gets_no_personal_invitation(): void
    {
        $this->rui->update(['user_id' => User::factory()->create()->id]);

        $this->actingAs($this->admin->user)
            ->post(route('member.invite', $this->rui))
            ->assertRedirect(route('household.show'));

        $this->assertSame('error', session('inertia.flash_data.toast.type'));
        $this->assertNull(session('inertia.flash_data.invitationUrl'));
        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_whoever_accepts_takes_over_the_same_member(): void
    {
        [$invitation, $token] = $this->invite();
        [$spare] = $this->invite();
        $ordinary = Invitation::factory()->from($this->admin)->create();
        $user = User::factory()->create(['name' => 'Rui Conta']);

        $this->actingAs($user)->get(route('invitation.open', $token));
        $this->get(route('invitation.show'))->assertInertia(fn (Assert $page) => $page
            ->where('memberName', 'Rui')
            ->where('refusal', null),
        );
        $this->post(route('invitation.accept'))->assertRedirect(route('dashboard'));

        $member = $user->refresh()->member;
        $this->assertTrue($member?->is($this->rui));
        $this->assertSame('Rui', $member->name);
        $this->assertSame($this->rui->color, $member->color);
        $this->assertDatabaseCount('members', 3);
        $this->assertNotNull($invitation->refresh()->accepted_at);
        $this->assertNotNull($spare->refresh()->revoked_at);
        $this->assertNull($ordinary->refresh()->revoked_at);
        $this->get(route('household.show'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.member.id', $this->rui->id)
            ->where('members.1.hasAccount', true),
        );

        $this->actingAs(User::factory()->create())->get(route('invitation.open', $token));
        $this->assertRefused('used');
    }

    public function test_a_place_can_be_claimed_in_a_full_household(): void
    {
        foreach (range(3, 10) as $number) {
            Member::factory()->withoutAccount()->for($this->admin->household)->create(['name' => "Pessoa {$number}"]);
        }
        [$invitation] = $this->invite();
        $user = User::factory()->create();

        $this->assertTrue(app(AcceptInvitation::class)->handle($invitation, $user));
        $this->assertTrue($user->refresh()->member?->is($this->rui));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function closedInvitations(): array
    {
        return [
            'used' => [['accepted_at' => '2026-01-01'], 'used'],
            'revoked' => [['revoked_at' => '2026-01-01'], 'revoked'],
            'expired' => [['expires_at' => '2026-01-01'], 'expired'],
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    #[DataProvider('closedInvitations')]
    public function test_a_closed_personal_invitation_hands_nothing_over(array $state, string $refusal): void
    {
        $this->travelTo('2026-06-01');
        [$invitation, $token] = $this->invite();
        $invitation->update($state);

        $this->actingAs(User::factory()->create())->get(route('invitation.open', $token));

        $this->assertRefused($refusal);
        $this->assertNull($this->rui->refresh()->user_id);
    }

    public function test_a_place_that_is_taken_or_removed_cannot_be_claimed(): void
    {
        [, $token] = $this->invite();
        $owner = User::factory()->create();
        $this->actingAs(User::factory()->create())->get(route('invitation.open', $token));

        $this->rui->update(['user_id' => $owner->id]);
        $this->assertRefused('revoked');
        $this->assertSame($owner->id, $this->rui->refresh()->user_id);

        $this->rui->update(['user_id' => null, 'removed_at' => now()]);
        $this->assertRefused('revoked');
        $this->assertNull($this->rui->refresh()->user_id);
    }

    public function test_a_person_with_a_household_cannot_claim_a_place(): void
    {
        [$invitation, $token] = $this->invite();

        $this->actingAs($this->other->user)->get(route('invitation.open', $token));

        $this->assertRefused('already_member');
        $this->assertNull($invitation->refresh()->accepted_at);
        $this->assertNull($this->rui->refresh()->user_id);
    }

    public function test_two_people_cannot_take_the_same_place_at_the_same_moment(): void
    {
        [$invitation] = $this->invite();
        $rival = User::factory()->create();
        $raced = false;

        // Another request takes the place, with another link, after this one
        // has checked that it is free.
        DB::listen(function ($query) use ($rival, &$raced): void {
            if (! $raced && str_contains($query->sql, '"user_id" is null') && str_starts_with($query->sql, 'select')) {
                $raced = true;
                DB::table('members')->where('id', $this->rui->id)->update(['user_id' => $rival->id]);
            }
        });

        $this->assertFalse(app(AcceptInvitation::class)->handle($invitation, User::factory()->create()));

        $this->assertTrue($raced);
        $this->assertSame($rival->id, $this->rui->refresh()->user_id);
        $this->assertNull($invitation->refresh()->accepted_at);
        $this->assertDatabaseCount('members', 3);
    }

    public function test_removing_a_member_who_has_just_claimed_the_place_frees_the_account(): void
    {
        $user = User::factory()->create();
        $raced = false;

        // The person takes the place after the request has loaded the member.
        DB::listen(function ($query) use ($user, &$raced): void {
            if (! $raced && str_contains($query->sql, 'from "members" where "id" = ?')) {
                $raced = true;
                DB::table('members')->where('id', $this->rui->id)->update(['user_id' => $user->id]);
            }
        });

        $this->actingAs($this->admin->user)->delete(route('member.destroy', $this->rui));

        $this->assertTrue($raced);
        $this->assertNotNull($this->rui->refresh()->removed_at);
        $this->assertNull($this->rui->user_id);
    }

    /**
     * A personal invitation for Rui and the token of its link.
     *
     * @return array{Invitation, string}
     */
    private function invite(): array
    {
        $token = Invitation::newToken();

        return [
            Invitation::factory()->from($this->admin)->withToken($token)->create(['member_id' => $this->rui->id]),
            $token,
        ];
    }

    private function assertRefused(string $refusal): void
    {
        $this->get(route('invitation.show'))->assertInertia(fn (Assert $page) => $page
            ->where('householdName', null)
            ->where('memberName', null)
            ->where('refusal', $refusal),
        );
        $this->post(route('invitation.accept'))->assertRedirect(route('invitation.show'));
        $this->assertDatabaseCount('members', 3);
    }
}
