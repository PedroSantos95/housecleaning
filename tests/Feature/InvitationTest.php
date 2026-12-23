<?php

namespace Tests\Feature;

use App\Actions\AcceptInvitation;
use App\Enums\MemberColor;
use App\Enums\MemberRole;
use App\Models\Household;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $other;

    private string $token;

    private Invitation $invitation;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->token = Invitation::newToken();
        $this->invitation = Invitation::factory()->from($this->admin)->withToken($this->token)->create();
    }

    public function test_the_admin_creates_an_invitation_and_sees_its_link_once(): void
    {
        $this->freezeSecond();
        $this->actingAs($this->admin->user);

        $this->post(route('invitation.store'))->assertRedirect(route('household.show'));

        $invitation = $this->admin->household->hasMany(Invitation::class)->latest('id')->firstOrFail();
        $url = session('inertia.flash_data.invitationUrl');
        $token = basename((string) $url);

        $this->assertSame(route('invitation.open', $token), $url);
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertSame($this->admin->id, $invitation->created_by_id);
        $this->assertNull($invitation->member_id);
        $this->assertTrue($invitation->expires_at->equalTo(now()->addDays(7)));

        $this->get(route('household.show'))->assertSee($token);
        $this->get(route('household.show'))
            ->assertDontSee($token)
            ->assertDontSee($invitation->token_hash);
    }

    public function test_the_admin_sees_only_pending_invitations_of_their_household(): void
    {
        Invitation::factory()->from($this->other)->create();
        Invitation::factory()->from($this->admin)->create(['accepted_at' => now()]);
        Invitation::factory()->from($this->admin)->create(['revoked_at' => now()]);
        Invitation::factory()->from($this->admin)->create(['expires_at' => now()]);

        $this->actingAs($this->admin->user)
            ->get(route('household.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('invitations', 1)
                ->where('invitations.0.id', $this->invitation->id)
                ->has('invitations.0.expires_at'),
            );
    }

    public function test_a_new_person_joins_after_registering_and_verifying(): void
    {
        $this->openLink()->assertInertia(fn (Assert $page) => $page
            ->component('invitation/Show')
            ->where('householdName', $this->admin->household->name)
            ->where('refusal', null),
        );
        $this->get(route('register'))
            ->assertInertia(fn (Assert $page) => $page->where('invitedTo', $this->admin->household->name));

        $user = $this->register();

        $this->assertNull($user->member);
        $this->assertNull($this->invitation->refresh()->accepted_at);
        $this->get(route('invitation.show'))->assertRedirect(route('verification.notice'));

        $this->get($this->verificationUrl($user));

        $this->assertJoined($user);
        $this->get(route('household.create'))->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('invitation.show'))->assertRedirect(route('home'));
    }

    public function test_the_invitation_survives_verifying_in_another_browser(): void
    {
        $this->openLink();
        $user = $this->register();
        $this->post(route('logout'));
        $this->flushSession();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertNull($user->refresh()->member);
        $this->get($this->verificationUrl($user));

        $this->assertJoined($user);
    }

    public function test_a_person_whose_invitation_stops_working_before_verifying_is_told(): void
    {
        $this->openLink();
        $user = $this->register();
        $this->invitation->update(['revoked_at' => now()]);

        $this->get($this->verificationUrl($user));

        $this->get(route('dashboard'))->assertRedirect(route('invitation.show'));
        $this->get(route('household.create'))->assertRedirect(route('invitation.show'));
        $this->assertRefused($this->get(route('invitation.show')), 'revoked');

        $this->delete(route('invitation.dismiss'))->assertRedirect(route('home'));
        $this->get(route('dashboard'))->assertRedirect(route('household.create'));
        $this->get(route('household.create'))->assertOk();
        $this->assertNull($user->refresh()->member);
        $this->assertNull($user->invitation_id);
    }

    public function test_a_person_with_an_account_joins_by_signing_in(): void
    {
        $user = User::factory()->create();

        $this->openLink();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('invitation.show'));

        $this->assertJoined($user);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_a_signed_in_person_without_a_household_confirms_before_joining(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->openLink()->assertInertia(fn (Assert $page) => $page->where('refusal', null));
        $this->assertNull($user->refresh()->member);

        $this->post(route('invitation.accept'))->assertRedirect(route('dashboard'));

        $this->assertJoined($user);
    }

    public function test_a_guest_cannot_accept_without_signing_in(): void
    {
        $this->openLink();

        $this->post(route('invitation.accept'))->assertRedirect(route('login'));

        $this->assertNull($this->invitation->refresh()->accepted_at);
    }

    public function test_an_unverified_person_cannot_accept(): void
    {
        $this->actingAs(User::factory()->unverified()->create());
        $this->get(route('invitation.open', $this->token));

        $this->post(route('invitation.accept'))->assertRedirect(route('verification.notice'));

        $this->assertNull($this->invitation->refresh()->accepted_at);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function closedInvitations(): array
    {
        return [
            'used' => ['accepted_at', 'used'],
            'revoked' => ['revoked_at', 'revoked'],
            'expired' => ['expires_at', 'expired'],
        ];
    }

    #[DataProvider('closedInvitations')]
    public function test_a_closed_invitation_explains_itself_and_joins_nobody(string $column, string $refusal): void
    {
        $this->invitation->update([$column => now()]);

        $this->assertRefused($this->openLink(), $refusal);

        $this->actingAs(User::factory()->create());

        $this->assertRefused($this->openLink(), $refusal);
        $this->post(route('invitation.accept'))->assertRedirect(route('invitation.show'));
        $this->assertDatabaseCount('members', 2);
    }

    public function test_an_invitation_works_until_seven_days_have_passed(): void
    {
        $this->freezeSecond();
        $this->actingAs($this->admin->user)->post(route('invitation.store'));
        $invitation = Invitation::query()->latest('id')->firstOrFail();

        $this->travel(7 * 24 * 60 * 60 - 1)->seconds();
        $this->assertNull($invitation->refusalFor(null));

        $this->travel(1)->seconds();
        $this->assertSame('expired', $invitation->refusalFor(null)?->value);
    }

    public function test_an_unknown_link_explains_itself(): void
    {
        $this->assertRefused($this->get(route('invitation.open', 'unknown')), 'unknown');
        $this->assertRefused($this->get(route('invitation.open', $this->invitation->token_hash)), 'unknown');
    }

    public function test_an_invitation_is_used_once(): void
    {
        $this->actingAs(User::factory()->create());
        $this->openLink();
        $this->post(route('invitation.accept'));

        $this->actingAs(User::factory()->create());
        $this->assertRefused($this->openLink(), 'used');
        $this->post(route('invitation.accept'))->assertRedirect(route('invitation.show'));

        $this->assertSame(2, $this->admin->household->members()->count());
    }

    public function test_two_people_with_the_same_link_cannot_both_join(): void
    {
        $user = User::factory()->create();
        $raced = false;

        // Another request takes the invitation after this one has checked it.
        DB::listen(function ($query) use (&$raced): void {
            if (! $raced && str_starts_with($query->sql, 'select count(*)')) {
                $raced = true;
                DB::table('invitations')->update(['accepted_at' => now()]);
            }
        });

        $this->assertFalse(app(AcceptInvitation::class)->handle($this->invitation, $user));

        $this->assertTrue($raced);
        $this->assertDatabaseCount('members', 2);
    }

    public function test_the_invitation_stays_unused_when_the_person_joins_elsewhere_at_the_same_moment(): void
    {
        $user = User::factory()->create();
        $raced = false;

        Member::creating(function () use ($user, &$raced): void {
            if (! $raced) {
                $raced = true;
                $this->other->household->members()->create([
                    'user_id' => $user->id,
                    'name' => 'Rival',
                    'role' => MemberRole::Member,
                    'color' => MemberColor::Gray,
                ]);
            }
        });

        $this->assertFalse(app(AcceptInvitation::class)->handle($this->invitation, $user));

        $this->assertTrue($raced);
        $this->assertNull($this->invitation->refresh()->accepted_at);
    }

    public function test_a_person_with_a_household_cannot_join_a_second_one(): void
    {
        $this->post(route('logout'));
        $this->openLink();
        $this->post(route('login.store'), ['email' => $this->other->user->email, 'password' => 'password'])
            ->assertRedirect(route('invitation.show'));

        $this->assertRefused($this->get(route('invitation.show')), 'already_member');
        $this->post(route('invitation.accept'))->assertRedirect(route('invitation.show'));

        $this->assertNull($this->invitation->refresh()->accepted_at);
        $this->assertSame($this->other->household_id, $this->other->user->refresh()->member->household_id);
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_the_eleventh_member_is_refused(): void
    {
        foreach (range(2, 9) as $ignored) {
            Member::factory()->withoutAccount()->for($this->admin->household)->create();
        }
        $removed = Member::factory()->withoutAccount()->for($this->admin->household)->create(['removed_at' => now()]);

        $tenth = User::factory()->create();
        $this->assertTrue(app(AcceptInvitation::class)->handle($this->invitation, $tenth));
        // A removed member frees their place and their colour.
        $this->assertSame($removed->color, $tenth->member->color);

        $this->token = Invitation::newToken();
        $this->invitation = Invitation::factory()->from($this->admin)->withToken($this->token)->create();
        $this->actingAs(User::factory()->create());

        $this->assertRefused($this->openLink(), 'full');
        $this->post(route('invitation.accept'))->assertRedirect(route('invitation.show'));
        $this->assertNull($this->invitation->refresh()->accepted_at);
        $this->assertSame(10, $this->admin->household->activeMembers()->count());
    }

    public function test_the_admin_revokes_an_invitation(): void
    {
        $this->actingAs($this->admin->user)
            ->delete(route('invitation.destroy', $this->invitation))
            ->assertRedirect(route('household.show'));

        $this->assertNotNull($this->invitation->refresh()->revoked_at);
    }

    public function test_a_used_invitation_cannot_be_revoked(): void
    {
        $this->invitation->update(['accepted_at' => now()]);

        $this->actingAs($this->admin->user)->delete(route('invitation.destroy', $this->invitation));

        $this->assertNull($this->invitation->refresh()->revoked_at);
    }

    public function test_a_plain_member_cannot_manage_invitations(): void
    {
        $member = Member::factory()->for($this->admin->household)->create();
        $this->actingAs($member->user);

        $this->get(route('household.show'))
            ->assertInertia(fn (Assert $page) => $page->where('invitations', null));
        $this->post(route('invitation.store'))->assertForbidden();
        $this->delete(route('invitation.destroy', $this->invitation))->assertForbidden();

        $this->assertDatabaseCount('invitations', 1);
        $this->assertNull($this->invitation->refresh()->revoked_at);
    }

    public function test_another_household_cannot_revoke_the_invitation(): void
    {
        $this->actingAs($this->other->user)
            ->delete(route('invitation.destroy', $this->invitation))
            ->assertNotFound();

        $this->assertNull($this->invitation->refresh()->revoked_at);
    }

    public function test_guests_cannot_manage_invitations(): void
    {
        $this->post(route('invitation.store'))->assertRedirect(route('login'));
        $this->delete(route('invitation.destroy', $this->invitation))->assertRedirect(route('login'));

        $this->assertNull($this->invitation->refresh()->revoked_at);
    }

    public function test_the_address_with_the_token_is_left_at_once_and_rate_limited(): void
    {
        $this->get(route('invitation.open', $this->token))->assertRedirect(route('invitation.show'));

        foreach (range(2, 30) as $ignored) {
            $this->get(route('invitation.open', 'guess'))->assertOk();
        }

        $this->get(route('invitation.open', $this->token))->assertTooManyRequests();
    }

    public function test_deleting_the_household_deletes_its_invitations(): void
    {
        $this->actingAs($this->admin->user)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertModelMissing($this->invitation);
        $this->assertSame(1, Household::count());
        $this->assertRefused($this->get(route('invitation.open', $this->token)), 'unknown');
    }

    /**
     * @return TestResponse<Response>
     */
    private function openLink(): TestResponse
    {
        $this->get(route('invitation.open', $this->token))->assertRedirect(route('invitation.show'));

        return $this->get(route('invitation.show'))->assertOk();
    }

    private function register(): User
    {
        $this->post(route('register.store'), [
            'name' => 'Ana Exemplo',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();

        return User::where('email', 'ana@example.com')->sole();
    }

    private function verificationUrl(User $user): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)],
        );
    }

    private function assertJoined(User $user): void
    {
        $member = $user->refresh()->member;

        $this->assertSame($this->admin->household_id, $member?->household_id);
        $this->assertSame(MemberRole::Member, $member->role);
        $this->assertSame($user->name, $member->name);
        $this->assertSame(MemberColor::cases()[1], $member->color);
        $this->assertNotNull($this->invitation->refresh()->accepted_at);
        $this->assertNull($user->invitation_id);
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function assertRefused(TestResponse $response, string $refusal): void
    {
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('invitation/Show')
            ->where('householdName', null)
            ->where('refusal', $refusal),
        );
    }
}
