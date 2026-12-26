<?php

declare(strict_types=1);

namespace Tests\Feature\Filament\Support\Infolists;

use App\Filament\Support\Infolists\TeamEntry;
use App\Models\Team;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Component;
use Tests\TestCase;

final class TeamEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_entry_renders_a_rounded_team_mark_and_name(): void
    {
        $team = Team::factory()->create(['name' => 'Climbing']);

        $livewire = new class extends Component implements HasSchemas
        {
            use InteractsWithSchemas;
        };

        $schema = Schema::make($livewire)
            ->record($team)
            ->components([
                TeamEntry::make('name'),
            ]);

        $entry = $schema->getComponent('name');

        $this->assertInstanceOf(TeamEntry::class, $entry);

        $html = $entry->toEmbeddedHtml();

        $this->assertStringContainsString('Climbing', $html);
        $this->assertStringContainsString(e((string) $team->getFilamentAvatarUrl()), $html);
        $this->assertStringContainsString('rounded-md', $html);
        $this->assertStringNotContainsString('fi-circular', $html);
    }
}
