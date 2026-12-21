<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Models\Team;
use App\Support\InboundMailAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InboundMailAddressTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbound_team_address_uses_slug_and_parses_legacy_ulid(): void
    {
        $team = Team::factory()->create(['slug' => 'climbing']);

        $address = InboundMailAddress::forTeam($team);

        $this->assertSame('team+climbing@'.InboundMailAddress::domain(), $address);
        $this->assertTrue($team->is(InboundMailAddress::findResource($address)));

        $legacy = InboundMailAddress::make(InboundMailAddress::LEGACY_TEAMS, $team->id);

        $this->assertTrue($team->is(InboundMailAddress::findResource($legacy)));
    }

    public function test_inbound_team_address_falls_back_to_id_without_slug(): void
    {
        $team = Team::factory()->create();
        $team->forceFill(['slug' => ''])->syncOriginal();

        $address = InboundMailAddress::forTeam($team);

        $this->assertSame('team+'.$team->id.'@'.InboundMailAddress::domain(), $address);
        $this->assertTrue($team->is(InboundMailAddress::findResource($address)));
    }
}
