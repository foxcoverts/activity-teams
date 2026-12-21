<?php

declare(strict_types=1);

namespace Tests\Feature\Member;

use App\Filament\Member\Resources\Qualifications\Pages\ListQualifications;
use App\Filament\Member\Resources\Qualifications\Pages\ViewQualification;
use App\Models\Qualification;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class QualificationResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('member');
    }

    public function test_the_qualification_list_is_sorted_by_expiry(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $member = User::factory()->teamMember()->create();
        $later = Qualification::factory()->for($member)->create([
            'expires_on' => '2028-06-01',
        ]);
        $sooner = Qualification::factory()->for($member)->create([
            'expires_on' => '2027-01-01',
        ]);

        $this->actingAs($member);

        Livewire::test(ListQualifications::class)
            ->assertCanSeeTableRecords([$sooner, $later], inOrder: true)
            ->sortTable('expires_on', 'desc')
            ->assertCanSeeTableRecords([$later, $sooner], inOrder: true);
    }

    public function test_expired_only_excludes_qualifications_valid_until_today(): void
    {
        $this->travelTo('2026-12-01 12:00:00');
        $member = User::factory()->teamMember()->create();
        $expired = Qualification::factory()->for($member)->create(['expires_on' => '2026-11-30']);
        $current = Qualification::factory()->for($member)->create(['expires_on' => '2026-12-01']);

        $this->actingAs($member);

        Livewire::test(ListQualifications::class)
            ->filterTable('expired', false)
            ->assertCanSeeTableRecords([$expired])
            ->assertCanNotSeeTableRecords([$current]);
    }

    public function test_the_qualification_view_uses_a_sectioned_infolist(): void
    {
        $member = User::factory()->teamMember()->create();
        $permit = Qualification::factory()->for($member)->scoutPermit([
            'restrictions' => 'No night climbing',
        ])->create([
            'expires_on' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($member);

        Livewire::test(ViewQualification::class, ['record' => $permit->id])
            ->assertSee('Qualification')
            ->assertSee('Type')
            ->assertSee('Expires')
            ->assertSee('Climbing and Abseiling')
            ->assertSee('Artificial Top Rope')
            ->assertSee('Leadership')
            ->assertSee('No night climbing');
    }
}
