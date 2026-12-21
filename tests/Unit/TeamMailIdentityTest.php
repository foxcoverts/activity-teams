<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Team;
use App\Support\TeamMailIdentity;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

final class TeamMailIdentityTest extends TestCase
{
    public function test_team_mail_from_helpers_use_custom_values_and_defaults(): void
    {
        config(['mail.from.address' => 'hello@example.test']);

        $team = new Team([
            'name' => 'Climbing Club',
            'slug' => 'climbing',
            'mail_from_name' => 'Fox Coverts Climbing',
            'mail_from_local' => 'club.climbing',
        ]);

        $this->assertSame('Fox Coverts Climbing', $team->mailFromName());
        $this->assertSame('club.climbing', $team->mailFromLocal());
        $this->assertSame('club.climbing@example.test', $team->mailFromAddress());

        $blankLocal = new Team([
            'name' => 'Archery Squad',
            'slug' => 'archery',
            'mail_from_local' => null,
        ]);

        $this->assertSame('team+archery', $blankLocal->defaultMailFromLocal());
        $this->assertSame('Archery Squad', $blankLocal->mailFromName());

        $provisional = new Team(['name' => 'River Canoe', 'slug' => null]);

        $this->assertSame('team+river-canoe', $provisional->defaultMailFromLocal());
    }

    public function test_mail_from_name_is_thin_until_it_has_two_words(): void
    {
        $oneWord = new Team([
            'name' => 'Testing',
            'mail_from_name' => null,
        ]);
        $blankFallsBackToTeamName = new Team([
            'name' => 'Fox Coverts',
            'mail_from_name' => null,
        ]);
        $twoWordOverride = new Team([
            'name' => 'Testing',
            'mail_from_name' => 'Fox Coverts',
        ]);
        $oneWordOverride = new Team([
            'name' => 'Fox Coverts',
            'mail_from_name' => 'Testing',
        ]);

        $this->assertSame('Testing', $oneWord->mailFromName());
        $this->assertTrue($oneWord->mailFromNameIsThin());
        $this->assertSame('Fox Coverts', $blankFallsBackToTeamName->mailFromName());
        $this->assertFalse($blankFallsBackToTeamName->mailFromNameIsThin());
        $this->assertFalse($twoWordOverride->mailFromNameIsThin());
        $this->assertTrue($oneWordOverride->mailFromNameIsThin());
    }

    public function test_thanks_name_prefers_mail_from_name_then_team_name_then_app_name(): void
    {
        config(['app.name' => 'Activity Teams']);

        $named = new Team([
            'name' => 'Climbing Club',
            'mail_from_name' => 'Fox Coverts Climbing',
        ]);
        $unnamed = new Team([
            'name' => 'Archery Squad',
            'mail_from_name' => null,
        ]);

        $this->assertSame('Fox Coverts Climbing', TeamMailIdentity::thanksName($named));
        $this->assertSame('Archery Squad', TeamMailIdentity::thanksName($unnamed));
        $this->assertSame('Activity Teams', TeamMailIdentity::thanksName(null));
    }

    public function test_apply_to_mail_message_sets_from_and_thanks_team(): void
    {
        config(['mail.from.address' => 'hello@example.test']);

        $team = new Team([
            'name' => 'Climbing Club',
            'mail_from_name' => 'Fox Coverts Climbing',
            'mail_from_local' => 'club.climbing',
        ]);
        $message = new MailMessage;

        TeamMailIdentity::applyToMailMessage($message, $team);

        $this->assertSame(['club.climbing@example.test', 'Fox Coverts Climbing'], $message->from);
        $this->assertTrue($team->is($message->viewData['team'] ?? null));
    }
}
