<?php

namespace Tests\Feature;

use App\Enums\MemberColor;
use App\Models\Completion;
use App\Models\Member;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The name, the colour and the emoji a member is recognised by.
 */
class MemberIdentityTest extends TestCase
{
    use RefreshDatabase;

    private Member $admin;

    private Member $other;

    private Member $ana;

    /** Has no account. */
    private Member $rui;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-01-20T09:30:00Z'));

        [$this->admin, $this->other] = $this->createTwoHouseholds();
        $this->admin->update(['name' => 'Pedro']);
        $this->ana = Member::factory()->for($this->admin->household)->create(['name' => 'Ana']);
        $this->rui = Member::factory()->withoutAccount()->for($this->admin->household)->create(['name' => 'Rui']);
    }

    public function test_a_member_changes_their_own_name_colour_and_emoji(): void
    {
        $this->actingAs($this->ana->user);

        $this->change($this->ana, ['name' => '  Ana   Maria ', 'color' => 'teal', 'emoji' => '🐢'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('household.show'));

        $this->assertIdentity($this->ana, 'Ana Maria', 'teal', '🐢');
        $this->signInAgain($this->ana);
        $this->get(route('household.show'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.member.name', 'Ana Maria')
            ->where('auth.member.color', 'teal')
            ->where('auth.member.emoji', '🐢')
            ->where('members.1.color', 'teal')
            ->where('members.0.canUpdate', false)
            ->where('members.1.canUpdate', true)
            ->where('members.1.canRemove', false)
            ->where('members.2.canUpdate', false),
        );
    }

    public function test_the_admin_changes_anyone(): void
    {
        $this->actingAs($this->admin->user);

        $this->change($this->rui, ['name' => 'Rui', 'color' => 'red', 'emoji' => '🦊'])->assertSessionHasNoErrors();
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'gray', 'emoji' => ''])->assertSessionHasNoErrors();
        $this->change($this->admin, ['name' => 'Pedro', 'color' => 'brown', 'emoji' => '🐻'])->assertSessionHasNoErrors();

        $this->assertIdentity($this->rui, 'Rui', 'red', '🦊');
        $this->assertIdentity($this->ana, 'Ana', 'gray', null);
        $this->assertIdentity($this->admin, 'Pedro', 'brown', '🐻');
    }

    public function test_nobody_else_changes_a_member(): void
    {
        $input = ['name' => 'Intruso', 'color' => 'gray', 'emoji' => '👻'];
        $this->change($this->rui, $input)->assertRedirect(route('login'));

        $this->actingAs($this->ana->user);
        $this->change($this->rui, $input)->assertForbidden();
        $this->change($this->admin, $input)->assertForbidden();
        // Changing themselves does not open the rest.
        $this->delete(route('member.destroy', $this->ana))->assertForbidden();
        $this->post(route('member.invite', $this->ana))->assertForbidden();

        $this->actingAs($this->other->user);
        foreach ([$this->rui, $this->ana, $this->admin] as $member) {
            $this->change($member, $input)->assertNotFound();
        }

        $this->assertIdentity($this->rui, 'Rui', 'green', null);
        $this->assertIdentity($this->ana, 'Ana', 'orange', null);
        $this->assertIdentity($this->admin, 'Pedro', 'blue', null);
    }

    public function test_a_colour_belongs_to_one_active_member(): void
    {
        $this->actingAs($this->ana->user);

        // Nothing of a refused change is kept.
        $this->change($this->ana, ['name' => 'Anita', 'color' => $this->rui->color->value, 'emoji' => '🐢'])
            ->assertSessionHasErrors(['color' => __('member.color_taken')]);
        $this->assertIdentity($this->ana, 'Ana', 'orange', null);

        // Their own colour is not taken, and another household does not count.
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'orange'])->assertSessionHasNoErrors();
        $this->other->update(['color' => MemberColor::Purple]);
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'purple'])->assertSessionHasNoErrors();

        // A removed member frees theirs.
        $this->rui->update(['removed_at' => now()]);
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'green'])->assertSessionHasNoErrors();
        $this->assertIdentity($this->ana, 'Ana', 'green', null);
    }

    public function test_two_members_cannot_take_the_same_free_colour_at_once(): void
    {
        $raced = false;

        // The admin gives the colour to Rui while the request of Ana waits
        // for the lock of the household.
        DB::listen(function ($query) use (&$raced): void {
            if (! $raced && str_starts_with($query->sql, 'select * from "households"') && DB::transactionLevel() > 1) {
                $raced = true;
                DB::table('members')->where('id', $this->rui->id)->update(['color' => 'teal']);
            }
        });

        $this->actingAs($this->ana->user);
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'teal'])
            ->assertSessionHasErrors(['color' => __('member.color_taken')]);

        $this->assertTrue($raced);
        $this->assertIdentity($this->ana, 'Ana', 'orange', null);
    }

    public function test_a_member_removed_while_the_request_waits_does_not_change(): void
    {
        $raced = false;
        DB::listen(function ($query) use (&$raced): void {
            if (! $raced && str_starts_with($query->sql, 'select * from "households"') && DB::transactionLevel() > 1) {
                $raced = true;
                DB::table('members')->where('id', $this->rui->id)->update(['removed_at' => now()]);
            }
        });

        $this->actingAs($this->admin->user);
        $this->change($this->rui, ['name' => 'Fantasma', 'color' => 'gray'])->assertNotFound();

        $this->assertTrue($raced);
        $this->assertIdentity($this->rui, 'Rui', 'green', null);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'two emojis' => ['emoji', '🚗🚗'],
            'a letter' => ['emoji', 'a'],
            'a digit' => ['emoji', '7'],
            'an emoji with text' => ['emoji', '🚗a'],
            'a list of emojis' => ['emoji', ['🚗']],
            'markup' => ['emoji', '<b>'],
            'a colour outside the palette' => ['color', 'magenta'],
            'a hex value' => ['color', '#ff0000'],
            'no colour' => ['color', ''],
            'a list of colours' => ['color', ['gray']],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_refused(string $field, mixed $value): void
    {
        $this->actingAs($this->ana->user);

        $this->change($this->ana, ['name' => 'Ana Maria', 'color' => 'gray', 'emoji' => '🐢', $field => $value])
            ->assertSessionHasErrors([$field => __($field === 'emoji' ? 'field.emoji_invalid' : 'member.color_invalid')]);

        $this->assertIdentity($this->ana, 'Ana', 'orange', null);
    }

    public function test_an_emoji_made_of_several_parts_is_one_emoji(): void
    {
        $this->actingAs($this->ana->user);

        foreach (['🧑‍🌾', '🇵🇹', '1️⃣', '👍🏽', '☀'] as $emoji) {
            $this->change($this->ana, ['name' => 'Ana', 'emoji' => $emoji])->assertSessionHasNoErrors();
            $this->assertIdentity($this->ana, 'Ana', 'orange', $emoji);
        }

        // Without the field it stays, and an empty one removes it.
        $this->change($this->ana, ['name' => 'Ana'])->assertSessionHasNoErrors();
        $this->assertIdentity($this->ana, 'Ana', 'orange', '☀');
        $this->change($this->ana, ['name' => 'Ana', 'emoji' => ''])->assertSessionHasNoErrors();
        $this->assertIdentity($this->ana, 'Ana', 'orange', null);
    }

    public function test_a_name_of_another_active_member_is_refused(): void
    {
        $this->actingAs($this->ana->user);

        $this->change($this->ana, ['name' => 'RUI', 'color' => 'gray'])
            ->assertSessionHasErrors(['name' => __('member.name_taken')]);

        $this->assertIdentity($this->ana, 'Ana', 'orange', null);
    }

    public function test_only_these_fields_change(): void
    {
        $this->actingAs($this->ana->user);
        $this->change($this->ana, [
            'name' => 'Ana', 'role' => 'admin', 'user_id' => $this->other->user_id,
            'household_id' => $this->other->household_id, 'removed_at' => '2027-01-01',
        ])->assertSessionHasNoErrors();

        $before = $this->ana->only(['role', 'user_id', 'household_id', 'removed_at']);
        $this->assertSame($before, $this->ana->refresh()->only(['role', 'user_id', 'household_id', 'removed_at']));
    }

    public function test_a_change_shows_everywhere_in_the_open_month(): void
    {
        $this->done($this->ana, '2027-01-14');
        $this->actingAs($this->ana->user);
        $this->change($this->ana, ['name' => 'Ana Maria', 'color' => 'teal', 'emoji' => '🐢'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin->user);
        $lists = [
            $this->get(route('dashboard'))->inertiaProps('standings'),
            $this->get(route('leaderboard'))->inertiaProps('standings'),
            $this->get(route('calendar'))->inertiaProps('members'),
            $this->get(route('household.show'))->inertiaProps('members'),
        ];

        foreach ($lists as $list) {
            $member = array_column($list, null, 'id')[$this->ana->id];
            $this->assertSame(['Ana Maria', 'teal', '🐢'], [$member['name'], $member['color'], $member['emoji']]);
        }
        $this->assertSame('Ana Maria', $this->get(route('completions'))->inertiaProps('completions')[0]['member_name']);
    }

    public function test_closed_months_keep_the_name_colour_and_emoji_they_ended_with(): void
    {
        $this->actingAs($this->ana->user);
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'teal', 'emoji' => '🐢'])->assertSessionHasNoErrors();
        $this->done($this->ana, '2027-01-14');
        $this->travelTo(Carbon::parse('2027-02-03T09:00:00Z'));
        $this->signInAgain($this->ana);

        $id = $this->get(route('results'))->inertiaProps('results')[0]['id'];
        $read = fn (): array => [
            'months' => $this->get(route('results'))->inertiaProps('results'),
            'recap' => $this->get(route('result.show', $id))->inertiaProps(),
            'calendar' => $this->get(route('calendar', '2027-01'))->inertiaProps(),
            'today' => $this->get(route('dashboard'))->inertiaProps('lastResult'),
        ];
        // The signed-in member is in the props of every page and does change.
        $withoutShared = function (array $pages): array {
            unset($pages['recap']['auth'], $pages['recap']['flash'], $pages['calendar']['auth'], $pages['calendar']['flash']);

            return $pages;
        };
        $before = $withoutShared($read());
        $january = array_column($before['calendar']['members'], null, 'id')[$this->ana->id];
        $this->assertSame(['Ana', 'teal', '🐢'], [$january['name'], $january['color'], $january['emoji']]);

        $this->change($this->ana, ['name' => 'Ana Maria', 'color' => 'gray', 'emoji' => '🦊'])->assertSessionHasNoErrors();
        // Someone else takes the colour that January shows for Ana.
        $this->signInAgain($this->admin);
        $this->change($this->rui, ['name' => 'Rui', 'color' => 'teal', 'emoji' => '🐢'])->assertSessionHasNoErrors();
        $this->signInAgain($this->ana);

        $this->assertSame($before, $withoutShared($read()));
        $february = array_column($this->get(route('calendar'))->inertiaProps('members'), null, 'id')[$this->ana->id];
        $this->assertSame(['Ana Maria', 'gray', '🦊'], [$february['name'], $february['color'], $february['emoji']]);
    }

    public function test_a_change_that_opens_the_month_does_not_reach_the_last_one(): void
    {
        $this->done($this->ana, '2027-01-14');
        $this->travelTo(Carbon::parse('2027-02-01T00:00:00Z'));

        $this->actingAs($this->ana->user);
        $this->change($this->ana, ['name' => 'Ana', 'color' => 'gray', 'emoji' => '🦊'])->assertSessionHasNoErrors();

        $winner = $this->admin->household->monthResults()->sole()->standings[0];
        $this->assertSame(['Ana', 'orange', null], [$winner['name'], $winner['color'], $winner['emoji']]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function change(Member $member, array $input): TestResponse
    {
        return $this->patch(route('member.update', $member), $input);
    }

    private function done(Member $member, string $day): Completion
    {
        $task = Task::factory()->for($member->household)->create();

        return Completion::factory()->by($member, $task)->create(['done_on' => $day]);
    }

    /** Without the member that the account had loaded before. */
    private function signInAgain(Member $member): void
    {
        $this->actingAs(User::query()->findOrFail($member->user_id));
    }

    private function assertIdentity(Member $member, string $name, string $color, ?string $emoji): void
    {
        $member->refresh();

        $this->assertSame([$name, $color, $emoji], [$member->name, $member->color->value, $member->emoji]);
    }
}
