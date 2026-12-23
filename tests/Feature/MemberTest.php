<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MemberTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $other;

    private Member $member;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->member = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
    }

    public function test_everyone_in_the_household_sees_its_members(): void
    {
        foreach ([[$this->admin, true], [$this->member, false]] as [$viewer, $isAdmin]) {
            $this->actingAs($viewer->user)
                ->get(route('household.show'))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('members', 2)
                    ->where('members.0.id', $this->admin->id)
                    ->where('members.0.role', 'admin')
                    ->where('members.0.canUpdate', $isAdmin)
                    ->where('members.0.canRemove', false)
                    ->where('members.1', [
                        'id' => $this->member->id,
                        'name' => 'Ana',
                        'role' => 'member',
                        'color' => $this->member->color->value,
                        'emoji' => null,
                        'hasAccount' => true,
                        // The admin, and Ana for herself.
                        'canUpdate' => true,
                        'canRemove' => $isAdmin,
                    ]),
                );
        }
    }

    public function test_a_removed_member_loses_access_at_once_and_their_row_stays(): void
    {
        $user = $this->member->user;
        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $this->actingAs($this->admin->user)
            ->delete(route('member.destroy', $this->member))
            ->assertRedirect(route('household.show'));

        $this->member->refresh();
        $this->assertNotNull($this->member->removed_at);
        $this->assertSame('Ana', $this->member->name);
        $this->get(route('household.show'))->assertInertia(fn (Assert $page) => $page->has('members', 1));

        $this->actingAs($user->refresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('household.create'));
        $this->get(route('household.create'))->assertOk();
        $this->post(route('household.store'), ['name' => 'Casa nova'])->assertRedirect(route('dashboard'));
    }

    public function test_a_removed_member_cannot_be_removed_again(): void
    {
        $this->freezeSecond();
        $this->member->update(['user_id' => null, 'removed_at' => now()->subDay()]);

        $this->actingAs($this->admin->user)
            ->delete(route('member.destroy', $this->member))
            ->assertNotFound();

        $this->assertTrue($this->member->refresh()->removed_at->equalTo(now()->subDay()));
    }

    public function test_the_admin_cannot_remove_themselves(): void
    {
        $this->actingAs($this->admin->user)
            ->delete(route('member.destroy', $this->admin))
            ->assertForbidden();

        $this->assertNull($this->admin->refresh()->removed_at);
    }

    public function test_only_the_admin_of_the_household_removes_members(): void
    {
        $this->delete(route('member.destroy', $this->member))->assertRedirect(route('login'));

        $this->actingAs($this->member->user);
        $this->delete(route('member.destroy', $this->admin))->assertForbidden();
        $this->delete(route('member.destroy', $this->member))->assertForbidden();

        $this->actingAs($this->other->user);
        $this->delete(route('member.destroy', $this->member))->assertNotFound();

        $this->assertNull($this->admin->refresh()->removed_at);
        $this->assertNull($this->member->refresh()->removed_at);
    }

    public function test_the_admin_cannot_delete_their_account_while_others_use_the_household(): void
    {
        $this->actingAs($this->admin->user)
            ->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('account');

        $this->assertAuthenticatedAs($this->admin->user);
        $this->assertModelExists($this->admin->user);
        $this->assertNotNull($this->admin->refresh()->user_id);

        $this->delete(route('member.destroy', $this->member));
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertGuest();
        $this->assertModelMissing($this->admin->household);
    }
}
