<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Key;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\EmailBouncedNotification;
use App\Notifications\InboundReviewNotification;
use App\Notifications\KeyHolderLeavingNotification;
use App\Notifications\KeyPassedToNotification;
use App\Notifications\KeyReturnedToCupboardNotification;
use App\Notifications\LastManagerLeavingNotification;
use App\Notifications\TeamInvitationDeclinedNotification;
use App\Notifications\TeamInvitationNotification;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OutboundMailContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.name' => 'Activity Teams']);
    }

    public function test_a_team_invitation_explains_the_invite_without_repeating_the_link(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing Club']);
        $invitation = TeamInvitation::factory()->for($team)->create();

        $html = (string) (new TeamInvitationNotification($invitation))->toMail($invitation->user)->render();

        $this->assertStringContainsString('Activity Teams is inviting you to join Climbing Club.', $html);
        $this->assertStringContainsString('Accepting this invitation lets you sign in and take part with the team.', $html);
        $this->assertStringContainsString('This invitation expires on', $html);
        $this->assertStringContainsString('View invitation', $html);
        $this->assertStringNotContainsString('copy and paste the URL', $html);
    }

    public function test_a_site_invitation_names_the_access_being_offered(): void
    {
        $invitation = TeamInvitation::factory()->siteAccess()->create();

        $html = (string) (new TeamInvitationNotification($invitation))->toMail($invitation->user)->render();

        $this->assertStringContainsString('Activity Teams is inviting you to join as a system administrator.', $html);
        $this->assertStringContainsString('Accepting this invitation gives you that access on the site.', $html);
        $this->assertStringNotContainsString('copy and paste the URL', $html);
    }

    public function test_action_mails_explain_what_to_do_and_do_not_repeat_the_link(): void
    {
        $admin = User::factory()->systemAdmin()->create(['name' => 'Alex Admin']);
        $team = Team::factory()->create(['name' => 'Climbing Club']);
        $manager = User::factory()->teamManager($team)->create(['name' => 'Casey Manager']);
        $member = User::factory()->teamMember($team)->create(['name' => 'Sam Member']);
        $ring = Key::factory()->create(['name' => 'Store cupboard']);

        $review = (string) (new InboundReviewNotification(2, 'watermark'))->toMail($admin)->render();
        $bounce = (string) (new EmailBouncedNotification($member))->toMail($manager)->render();
        $passed = (string) (new KeyPassedToNotification($ring, $member))->toMail($manager)->render();

        $this->assertStringContainsString('Open the queue and decide what to do with each message.', $review);
        $this->assertStringContainsString('Update their contact details so they do not miss invitations.', $bounce);
        $this->assertStringContainsString('Please look after the key.', $passed);
        $this->assertStringNotContainsString('copy and paste the URL', $review);
        $this->assertStringNotContainsString('copy and paste the URL', $bounce);
        $this->assertStringNotContainsString('copy and paste the URL', $passed);
    }

    public function test_previously_one_sentence_mails_include_what_the_news_means(): void
    {
        $admin = User::factory()->systemAdmin()->create(['name' => 'Alex Admin']);
        $team = Team::factory()->create(['name' => 'Climbing Club']);
        $manager = User::factory()->teamManager($team)->create(['name' => 'Casey Manager']);
        $member = User::factory()->teamMember($team)->create(['name' => 'Sam Member']);
        $invitation = TeamInvitation::factory()->for($team)->create();
        $ring = Key::factory()->create(['name' => 'Store cupboard']);
        $keys = new EloquentCollection([$ring]);
        $teams = new EloquentCollection([$team]);

        $declined = implode(' ', (new TeamInvitationDeclinedNotification($invitation))->toMail($manager)->introLines);
        $lastManager = implode(' ', (new LastManagerLeavingNotification($member, $teams))->toMail($admin)->introLines);
        $keyHolder = implode(' ', (new KeyHolderLeavingNotification($member, $keys, $team))->toMail($manager)->introLines);
        $returned = implode(' ', (new KeyReturnedToCupboardNotification($ring, null))->toMail($manager)->introLines);
        $returnedFromHolder = implode(' ', (new KeyReturnedToCupboardNotification($ring, $member))->toMail($manager)->introLines);

        $this->assertStringContainsString('They still have no account, and the invitation is closed.', $declined);
        $this->assertStringContainsString('The team has no manager until someone is appointed.', $lastManager);
        $this->assertStringContainsString('A manager needs to record where the keys are now.', $keyHolder);
        $this->assertStringContainsString('It is available to pass out again.', $returned);
        $this->assertStringContainsString('It was previously held by', $returnedFromHolder);
        $this->assertStringNotContainsString('It is available to pass out again.', $returnedFromHolder);
    }
}
