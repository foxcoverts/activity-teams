<?php

namespace Tests\Unit;

use App\Models\Team;
use App\Support\InboundMailAddress;
use App\Support\TeamMailIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Tests\TestCase;

class TeamMailIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_mail_from_helpers_use_custom_values_and_defaults(): void
    {
        config(['mail.from.address' => 'hello@example.test']);

        $team = Team::factory()->create([
            'name' => 'Climbing Club',
            'slug' => 'climbing',
            'mail_from_name' => 'Fox Coverts Climbing',
            'mail_from_local' => 'club.climbing',
        ]);

        $this->assertSame('Fox Coverts Climbing', $team->mailFromName());
        $this->assertSame('club.climbing', $team->mailFromLocal());
        $this->assertSame('club.climbing@example.test', $team->mailFromAddress());

        $blankLocal = Team::factory()->create([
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
        $oneWord = Team::factory()->create([
            'name' => 'Testing',
            'mail_from_name' => null,
        ]);
        $blankFallsBackToTeamName = Team::factory()->create([
            'name' => 'Fox Coverts',
            'mail_from_name' => null,
        ]);
        $twoWordOverride = Team::factory()->create([
            'name' => 'Testing',
            'mail_from_name' => 'Fox Coverts',
        ]);
        $oneWordOverride = Team::factory()->create([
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

        $named = Team::factory()->create([
            'name' => 'Climbing Club',
            'mail_from_name' => 'Fox Coverts Climbing',
        ]);
        $unnamed = Team::factory()->create([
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

        $team = Team::factory()->create([
            'name' => 'Climbing Club',
            'mail_from_name' => 'Fox Coverts Climbing',
            'mail_from_local' => 'club.climbing',
        ]);
        $message = new MailMessage;

        TeamMailIdentity::applyToMailMessage($message, $team);

        $this->assertSame(['club.climbing@example.test', 'Fox Coverts Climbing'], $message->from);
        $this->assertTrue($team->is($message->viewData['team'] ?? null));
    }

    public function test_inbound_team_address_uses_slug_and_parses_legacy_ulid(): void
    {
        $team = Team::factory()->create(['slug' => 'climbing']);

        $address = InboundMailAddress::forTeam($team);

        $this->assertSame('team+climbing@'.InboundMailAddress::domain(), $address);
        $this->assertTrue($team->is(InboundMailAddress::findResource($address)));

        $legacy = InboundMailAddress::make(InboundMailAddress::LEGACY_TEAMS, $team->getKey());

        $this->assertTrue($team->is(InboundMailAddress::findResource($legacy)));
    }

    public function test_inbound_team_address_falls_back_to_id_without_slug(): void
    {
        $team = Team::factory()->create();
        $team->forceFill(['slug' => ''])->syncOriginal();

        $address = InboundMailAddress::forTeam($team);

        $this->assertSame('team+'.$team->getKey().'@'.InboundMailAddress::domain(), $address);
        $this->assertTrue($team->is(InboundMailAddress::findResource($address)));
    }
}
