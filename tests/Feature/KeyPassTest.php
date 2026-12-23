<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\AcceptTeamInvitationAction;
use App\Actions\PassKeyAction;
use App\Enums\MembershipRole;
use App\Filament\Member\Resources\Keys\KeyResource as MemberKeyResource;
use App\Filament\Member\Resources\Keys\Pages\ListKeys as MemberListKeys;
use App\Filament\Support\Person;
use App\Filament\Teams\Resources\Keys\KeyResource as TeamsKeyResource;
use App\Filament\Teams\Resources\Keys\Pages\ListKeys as TeamsListKeys;
use App\Models\Activity;
use App\Models\Key;
use App\Models\Lock;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Models\Venue;
use App\Notifications\KeyPassedFromNotification;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\KeyReturnedToCupboardNotification;
use App\Support\InboundMailAddress;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

final class KeyPassTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_holder_passes_a_ring_to_a_member_and_only_the_new_holder_is_emailed(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create(['name' => 'Pat Holder']);
        $receiver = User::factory()->teamMember($team)->create(['name' => 'Alex Receiver']);
        $ring = $this->heldRing($holder, $key, 'Shared climbing');

        Filament::setCurrentPanel('member');
        $this->actingAs($holder);

        Livewire::test(MemberListKeys::class)
            ->callAction(TestAction::make('pass')->table($ring), [
                'holder_id' => $receiver->id,
            ]);

        $ring->refresh();

        $this->assertSame($receiver->id, $ring->holder_id);
        $this->assertTrue($ring->locks()->whereKey($key->id)->exists());
        Notification::assertSentTo($receiver, KeyPassedToNotification::class);
        Notification::assertNotSentTo($holder, KeyPassedToNotification::class);
        Notification::assertNotSentTo($holder, KeyPassedFromNotification::class);
        Notification::assertCount(1);

        $this->get(MemberKeyResource::getUrl('index'))
            ->assertOk()
            ->assertDontSee('Shared climbing');

        $this->actingAs($receiver);
        $this->get(MemberKeyResource::getUrl('index'))
            ->assertOk()
            ->assertSee('Shared climbing');
    }

    public function test_a_manager_passing_a_held_ring_emails_the_holders_and_not_the_actor(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create(['name' => 'Casey Manager']);
        $holder = User::factory()->teamMember($team)->create(['name' => 'Pat Holder']);
        $receiver = User::factory()->teamMember($team)->create(['name' => 'Alex Receiver']);
        $ring = $this->heldRing($holder, $key);

        (new PassKeyAction)($manager, $ring, $receiver->id);

        $this->assertSame($receiver->id, $ring->fresh()->holder_id);
        Notification::assertSentTo($receiver, KeyPassedToNotification::class);
        Notification::assertSentTo($holder, KeyPassedFromNotification::class);
        Notification::assertNotSentTo($manager, KeyPassedToNotification::class);
        Notification::assertNotSentTo($manager, KeyPassedFromNotification::class);
        Notification::assertCount(2);
    }

    public function test_passing_to_the_cupboard_emails_the_previous_holder_and_other_managers_once(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $actor = User::factory()->teamManager($team)->create(['name' => 'Casey Manager']);
        $otherManager = User::factory()->teamManager($team)->create(['name' => 'Riley Manager']);
        $holder = User::factory()->teamMember($team)->create(['name' => 'Pat Holder']);
        $ring = $this->heldRing($holder, $key);

        (new PassKeyAction)($actor, $ring, null);

        $this->assertNull($ring->fresh()->holder_id);
        Notification::assertSentTo($holder, KeyPassedFromNotification::class);
        Notification::assertNotSentTo($holder, KeyReturnedToCupboardNotification::class);
        Notification::assertSentTo($otherManager, KeyReturnedToCupboardNotification::class);
        Notification::assertNotSentTo($actor, KeyReturnedToCupboardNotification::class);
        Notification::assertNotSentTo($actor, KeyPassedFromNotification::class);
        Notification::assertCount(2);
    }

    public function test_a_holder_passing_to_the_cupboard_skips_their_own_mail(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamManager($team)->create(['name' => 'Pat Holder']);
        $otherManager = User::factory()->teamManager($team)->create(['name' => 'Riley Manager']);
        $ring = $this->heldRing($holder, $key);

        (new PassKeyAction)($holder, $ring, null);

        $this->assertNull($ring->fresh()->holder_id);
        Notification::assertNotSentTo($holder, KeyPassedFromNotification::class);
        Notification::assertNotSentTo($holder, KeyReturnedToCupboardNotification::class);
        Notification::assertSentTo($otherManager, KeyReturnedToCupboardNotification::class);
        Notification::assertCount(1);
    }

    public function test_a_holder_cannot_pass_to_a_member_of_a_team_that_does_not_need_the_keys(): void
    {
        [$team, $key] = $this->climbingTeam();
        $other = Team::factory()->create();
        $holder = User::factory()->teamMember($team)->create();
        $outsider = User::factory()->teamMember($other)->create();
        $ring = $this->heldRing($holder, $key);

        try {
            (new PassKeyAction)($holder, $ring, $outsider->id);
            $this->fail('Passed the ring to a member of an unrelated team.');
        } catch (ValidationException $validationException) {
            $this->assertSame(
                __('Choose a member who can hold this key.'),
                $validationException->validator->errors()->first('holder_id'),
            );
        }

        $this->assertSame($holder->id, $ring->fresh()->holder_id);
    }

    public function test_a_member_cannot_pass_someone_elses_ring(): void
    {
        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $ring = $this->heldRing($holder, $key);

        $this->expectException(AuthorizationException::class);

        (new PassKeyAction)($member, $ring, $receiver->id);
    }

    public function test_a_manager_can_pass_a_cupboard_ring_and_an_outsider_held_ring(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $outsider = User::factory()->create(['name' => 'Robin Outsider']);
        $cupboard = $this->heldRing(null, $key, 'Spare climbing');
        $held = $this->heldRing($outsider, $key, 'Shared climbing');

        (new PassKeyAction)($manager, $cupboard, $receiver->id);
        (new PassKeyAction)($manager, $held, $receiver->id);

        $this->assertSame($receiver->id, $cupboard->fresh()->holder_id);
        $this->assertSame($receiver->id, $held->fresh()->holder_id);
        Notification::assertSentTo($receiver, KeyPassedToNotification::class);
        Notification::assertSentTo($outsider, KeyPassedFromNotification::class);
        Notification::assertNotSentTo($manager, KeyPassedToNotification::class);
    }

    public function test_a_manager_of_an_unrelated_team_cannot_pass_the_ring(): void
    {
        [$team, $key] = $this->climbingTeam();
        $other = Team::factory()->create();
        $manager = User::factory()->teamManager($other)->create();
        $holder = User::factory()->teamMember($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $ring = $this->heldRing($holder, $key);

        $this->expectException(AuthorizationException::class);

        (new PassKeyAction)($manager, $ring, $receiver->id);
    }

    public function test_a_suspended_person_is_not_a_valid_recipient(): void
    {
        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $suspended = User::factory()->create(['suspended' => true, 'name' => 'Sam Suspended']);
        $team->grant($suspended, MembershipRole::Member);
        $ring = $this->heldRing($holder, $key);

        try {
            (new PassKeyAction)($holder, $ring, $suspended->id);
            $this->fail('Passed the ring to a suspended member.');
        } catch (ValidationException $validationException) {
            $this->assertSame(
                __('Choose a member who can hold this key.'),
                $validationException->validator->errors()->first('holder_id'),
            );
        }
    }

    public function test_a_manager_can_pass_to_and_from_a_declined_placeholder_without_emailing_them(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $placeholder = User::factory()->placeholder()->create(['name' => 'Sam Placeholder']);
        $team->grant($placeholder, MembershipRole::Member);
        TeamInvitation::factory()->declined()->create([
            'team_id' => $team->id,
            'user_id' => $placeholder->id,
        ]);
        $ring = $this->heldRing($receiver, $key);

        (new PassKeyAction)($manager, $ring, $placeholder->id);

        $this->assertSame($placeholder->id, $ring->fresh()->holder_id);
        Notification::assertNotSentTo($placeholder, KeyPassedToNotification::class);
        Notification::assertSentTo($receiver, KeyPassedFromNotification::class);

        Notification::fake();

        (new PassKeyAction)($manager, $ring->fresh(), $receiver->id);

        $this->assertSame($receiver->id, $ring->fresh()->holder_id);
        Notification::assertSentTo($receiver, KeyPassedToNotification::class);
        Notification::assertNotSentTo($placeholder, KeyPassedFromNotification::class);
    }

    public function test_adopting_a_placeholder_moves_their_rings_without_pass_mail(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $placeholder = User::factory()->placeholder()->create(['name' => 'Sam Placeholder']);
        $team->grant($placeholder, MembershipRole::Member);
        $invitation = TeamInvitation::factory()->create([
            'team_id' => $team->id,
            'user_id' => $placeholder->id,
        ]);
        $ring = $this->heldRing($placeholder, $key);
        $account = User::factory()->create();

        resolve(AcceptTeamInvitationAction::class)->claimWith($invitation, $account);

        $this->assertSame($account->id, $ring->fresh()->holder_id);
        Notification::assertNothingSent();
    }

    public function test_a_suspended_previous_holder_is_not_emailed(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $holder = User::factory()->create(['suspended' => true, 'name' => 'Sam Suspended']);
        $team->grant($holder, MembershipRole::Member);
        $ring = $this->heldRing($holder, $key);

        (new PassKeyAction)($manager, $ring, $receiver->id);

        Notification::assertSentTo($receiver, KeyPassedToNotification::class);
        Notification::assertNotSentTo($holder, KeyPassedFromNotification::class);
        Notification::assertCount(1);
    }

    public function test_passing_to_the_same_holder_or_cupboard_is_a_noop_without_mail(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $manager = User::factory()->teamManager($team)->create();
        $held = $this->heldRing($holder, $key, 'Held ring');
        $cupboard = $this->heldRing(null, $key, 'Cupboard ring');

        (new PassKeyAction)($holder, $held, $holder->id);
        (new PassKeyAction)($manager, $cupboard, null);

        $this->assertSame($holder->id, $held->fresh()->holder_id);
        $this->assertNull($cupboard->fresh()->holder_id);
        Notification::assertNothingSent();
    }

    public function test_a_holder_returns_a_ring_to_the_cupboard_from_the_pass_modal(): void
    {
        Notification::fake();

        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $holder = User::factory()->teamMember($team)->create();
        $ring = $this->heldRing($holder, $key);
        $returnToCupboard = [
            TestAction::make('pass')->table($ring),
            TestAction::make('returnToCupboard'),
        ];

        Filament::setCurrentPanel('member');
        $this->actingAs($holder);

        Livewire::test(MemberListKeys::class)
            ->mountAction($returnToCupboard)
            ->assertActionMounted($returnToCupboard)
            ->callMountedAction();

        $this->assertNull($ring->fresh()->holder_id);
        Notification::assertSentTo($manager, KeyReturnedToCupboardNotification::class);
    }

    public function test_a_ring_nobody_else_can_hold_offers_only_the_cupboard(): void
    {
        $holder = User::factory()->teamMember()->create();
        $ring = Key::factory()->heldBy($holder)->create();

        Filament::setCurrentPanel('member');
        $this->actingAs($holder);

        Livewire::test(MemberListKeys::class)
            ->mountAction(TestAction::make('pass')->table($ring))
            ->assertSchemaComponentExists('holder_id', checkComponentUsing: fn (Select $select): bool => $select->isHidden());

        Livewire::test(MemberListKeys::class)
            ->assertActionVisible([
                TestAction::make('pass')->table($ring),
                TestAction::make('returnToCupboard'),
            ]);
    }

    public function test_the_cupboard_is_not_offered_for_a_ring_already_there(): void
    {
        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $ring = $this->heldRing(null, $key);

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        Livewire::test(TeamsListKeys::class)
            ->assertActionVisible(TestAction::make('pass')->table($ring))
            ->assertActionHidden([
                TestAction::make('pass')->table($ring),
                TestAction::make('returnToCupboard'),
            ]);
    }

    public function test_the_pass_picker_lists_only_members_by_name_without_emails(): void
    {
        [$team, $key] = $this->climbingTeam();
        $manager = User::factory()->teamManager($team)->create();
        $holder = User::factory()->teamMember($team)->create(['name' => 'Pat Holder']);
        $receiver = User::factory()->teamMember($team)->create([
            'name' => 'Alex Receiver',
            'email' => 'alex-receiver@example.com',
        ]);
        $ring = $this->heldRing($holder, $key);

        Filament::setCurrentPanel('teams');
        $this->actingAs($manager);

        Livewire::test(TeamsListKeys::class)
            ->mountTableAction('pass', $ring)
            ->assertSchemaComponentExists('holder_id', checkComponentUsing: function (Select $select) use ($receiver, $holder): bool {
                $options = $select->getOptions();
                $label = $options[(string) $receiver->id] ?? null;

                return ! isset($options[Key::CUPBOARD])
                    && $label === Person::optionLabel($receiver)
                    && ! str_contains($label, 'alex-receiver@example.com')
                    && ! isset($options[(string) $holder->id]);
            });
    }

    public function test_pass_mail_replies_to_the_key_address(): void
    {
        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $receiver = User::factory()->teamMember($team)->create();
        $ring = $this->heldRing($holder, $key);
        $address = 'key+'.$ring->id.'@'.InboundMailAddress::domain();

        $to = (new KeyPassedToNotification($ring, $holder))->toMail($receiver);
        $from = (new KeyPassedFromNotification($ring, $receiver))->toMail($holder);

        $this->assertSame($address, $to->replyTo[0][0]);
        $this->assertSame($address, $from->replyTo[0][0]);
        $this->assertTrue($ring->is(InboundMailAddress::findResource($address)));
    }

    public function test_pass_mail_escapes_dangerous_names(): void
    {
        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create([
            'name' => "Pat <script>alert('from')</script>",
        ]);
        $receiver = User::factory()->teamMember($team)->create([
            'name' => "Alex <script>alert('to')</script>",
        ]);
        $ring = $this->heldRing($holder, $key, "Store <script>alert('ring')</script>");

        $html = (string) (new KeyPassedToNotification($ring, $holder))->toMail($receiver)->render();

        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString("<script>alert('from')</script>", $html);
        $this->assertStringNotContainsString("<script>alert('to')</script>", $html);
        $this->assertStringNotContainsString("<script>alert('ring')</script>", $html);
    }

    public function test_a_non_holder_member_is_refused_the_pass_pages(): void
    {
        [$team, $key] = $this->climbingTeam();
        $holder = User::factory()->teamMember($team)->create();
        $member = User::factory()->teamMember($team)->create();
        $ring = $this->heldRing($holder, $key);

        Filament::setCurrentPanel('member');
        $this->actingAs($member);

        $this->get(MemberKeyResource::getUrl('view', ['record' => $ring]))
            ->assertNotFound();

        Filament::setCurrentPanel('teams');
        $this->actingAs($member);

        $this->get(TeamsKeyResource::getUrl('index', tenant: $team))
            ->assertForbidden();
    }

    /**
     * @return array{0: Team, 1: Lock}
     */
    private function climbingTeam(): array
    {
        $team = Team::factory()->create();
        $activity = Activity::factory()->create(['name' => 'Scout climbing']);
        $venue = Venue::factory()->create(['name' => 'Campsite']);
        $team->activities()->sync([$activity->id]);
        $team->venues()->sync([$venue->id]);

        $key = Lock::factory()
            ->requiredFor($activity, $venue)
            ->create(['name' => 'Climbing store']);

        return [$team, $key];
    }

    private function heldRing(?User $holder, Lock $key, string $name = 'Shared climbing'): Key
    {
        $factory = Key::factory()->unlocks($key);

        return $holder instanceof User
            ? $factory->heldBy($holder)->create(['name' => $name])
            : $factory->create(['name' => $name]);
    }
}
