<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use App\Support\CurrentHousehold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use LogicException;
use Tests\Fixtures\OwnedNote;
use Tests\Fixtures\OwnedNotePolicy;
use Tests\TestCase;

class HouseholdIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Member $own;

    private Member $other;

    private OwnedNote $ownNote;

    private OwnedNote $otherNote;

    protected function setUp(): void
    {
        parent::setUp();

        OwnedNote::createTable();
        Gate::policy(OwnedNote::class, OwnedNotePolicy::class);

        Route::middleware(['web', 'auth'])->group(function (): void {
            Route::get('notes', fn () => OwnedNote::query()->pluck('body'));
            Route::get('notes/{note}', fn (OwnedNote $note) => $note->body);
            Route::patch('notes/{note}', function (Request $request, OwnedNote $note) {
                $note->update(['body' => $request->string('body')->value()]);

                return response()->noContent();
            });
            Route::delete('notes/{note}', function (OwnedNote $note) {
                $note->delete();

                return response()->noContent();
            });
        });

        [$this->own, $this->other] = $this->createTwoHouseholds();
        $this->ownNote = OwnedNote::create(['household_id' => $this->own->household_id, 'body' => 'own']);
        $this->otherNote = OwnedNote::create(['household_id' => $this->other->household_id, 'body' => 'other']);
    }

    public function test_a_member_reads_and_writes_the_records_of_their_household(): void
    {
        $this->actingAs($this->own->user);

        $this->get("notes/{$this->ownNote->id}")->assertOk()->assertSee('own');
        $this->patch("notes/{$this->ownNote->id}", ['body' => 'changed'])->assertNoContent();
        $this->assertDatabaseHas('owned_notes', ['id' => $this->ownNote->id, 'body' => 'changed']);
        $this->delete("notes/{$this->ownNote->id}")->assertNoContent();
        $this->assertDatabaseMissing('owned_notes', ['id' => $this->ownNote->id]);
    }

    public function test_another_household_record_is_not_found_on_reads_and_writes(): void
    {
        $this->actingAs($this->own->user);

        $this->get("notes/{$this->otherNote->id}")->assertNotFound();
        $this->patch("notes/{$this->otherNote->id}", ['body' => 'taken'])->assertNotFound();
        $this->delete("notes/{$this->otherNote->id}")->assertNotFound();

        $this->assertDatabaseHas('owned_notes', ['id' => $this->otherNote->id, 'body' => 'other']);
    }

    public function test_lists_only_hold_the_records_of_the_signed_in_household(): void
    {
        $this->actingAs($this->own->user)->get('notes')->assertExactJson(['own']);
        $this->actingAs($this->other->user)->get('notes')->assertExactJson(['other']);
    }

    public function test_members_are_scoped_like_every_other_record(): void
    {
        $this->assertSame(0, Member::query()->count());

        $this->actingAs($this->own->user);

        $this->assertSame([$this->own->id], Member::query()->pluck('id')->all());
        $this->assertNull(Member::find($this->other->id));
    }

    public function test_nothing_is_visible_without_a_household(): void
    {
        $this->assertSame(0, OwnedNote::query()->count());

        $this->actingAs(User::factory()->create());
        $this->assertSame(0, OwnedNote::query()->count());
    }

    public function test_the_current_member_is_the_signed_in_one(): void
    {
        $current = app(CurrentHousehold::class);

        $this->assertNull($current->member());

        $this->actingAs($this->own->user);

        $this->assertTrue($current->member()?->is($this->own));
        $this->assertNull($current->run($this->other->household, fn () => $current->member()));
    }

    public function test_code_without_a_person_can_name_the_household(): void
    {
        $current = app(CurrentHousehold::class);

        $bodies = $current->run($this->other->household, fn () => OwnedNote::query()->pluck('body')->all());

        $this->assertSame(['other'], $bodies);
        $this->assertNull($current->id());
    }

    public function test_new_records_take_the_household_of_the_member(): void
    {
        $this->actingAs($this->own->user);

        $this->assertSame($this->own->household_id, OwnedNote::create(['body' => 'new'])->household_id);
    }

    public function test_a_record_cannot_be_created_for_another_household(): void
    {
        $this->actingAs($this->own->user);

        $this->expectException(LogicException::class);
        OwnedNote::create(['household_id' => $this->other->household_id, 'body' => 'planted']);
    }

    public function test_a_record_cannot_be_created_without_a_household(): void
    {
        $this->expectException(LogicException::class);
        OwnedNote::create(['body' => 'orphan']);
    }

    public function test_a_record_cannot_move_to_another_household(): void
    {
        $this->actingAs($this->own->user);

        $this->expectException(LogicException::class);
        $this->ownNote->update(['household_id' => $this->other->household_id]);
    }

    public function test_the_base_policy_lets_the_admin_write_and_members_read(): void
    {
        $admin = Gate::forUser($this->own->user);
        $member = Gate::forUser(Member::factory()->for($this->own->household)->create()->user);

        foreach ([$admin, $member] as $gate) {
            $this->assertTrue($gate->allows('viewAny', OwnedNote::class));
            $this->assertTrue($gate->allows('view', $this->ownNote));
        }

        $this->assertTrue($admin->allows('create', OwnedNote::class));
        $this->assertTrue($member->denies('create', OwnedNote::class));

        foreach (['update', 'delete'] as $ability) {
            $this->assertTrue($admin->allows($ability, $this->ownNote));
            $this->assertTrue($member->denies($ability, $this->ownNote));
            $this->assertNull($member->inspect($ability, $this->ownNote)->status());
        }
    }

    public function test_the_base_policy_denies_foreign_records_as_not_found(): void
    {
        $member = Member::factory()->for($this->own->household)->create();

        foreach ([$this->own->user, $member->user, User::factory()->create()] as $user) {
            foreach (['view', 'update', 'delete'] as $ability) {
                $this->assertSame(404, Gate::forUser($user)->inspect($ability, $this->otherNote)->status());
            }
        }

        $this->assertTrue(Gate::forUser(User::factory()->create())->denies('viewAny', OwnedNote::class));
        $this->assertTrue(Gate::forUser(User::factory()->create())->denies('create', OwnedNote::class));
    }
}
