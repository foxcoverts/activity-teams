<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Member\Resources\Qualifications\QualificationResource;
use App\Models\Qualification;
use App\Models\User;
use App\Support\Mobile\MobileUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Tests\TestCase;

final class MobileQualificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('mobile.qualifications'))->assertRedirect();
        $this->get(route('mobile.data.qualifications'))->assertRedirect();
    }

    public function test_member_sees_own_qualifications_grouped_current_then_expired(): void
    {
        $this->travelTo(Date::parse('2026-11-10 12:00:00', 'Europe/London'));

        $member = User::factory()->teamMember()->create();
        $other = User::factory()->teamMember()->create();

        $never = Qualification::factory()->forMember($member)->mountainTraining()->create();
        $later = Qualification::factory()->forMember($member)->girlguiding()->create(['expires_on' => '2028-01-01']);
        $sooner = Qualification::factory()->forMember($member)->archery()->create(['expires_on' => '2027-01-01']);
        $lapsed = Qualification::factory()->forMember($member)->scoutPermit()->create(['expires_on' => '2025-01-01']);
        $hidden = Qualification::factory()->forMember($other)->nsra()->create();

        $this->actingAs($member)
            ->get(route('mobile.qualifications'))
            ->assertOk()
            ->assertSeeInOrder([
                __('Current'),
                $sooner->summary,
                $later->summary,
                $never->summary,
                __('Expired'),
                $lapsed->summary,
            ])
            ->assertDontSee($hidden->summary)
            ->assertSeeHtml(MobileUrl::fullSite(QualificationResource::getUrl(panel: 'member')));

        $data = $this->getJson(route('mobile.data.qualifications'))->assertOk();

        $this->assertEquals(
            [$sooner->getKey(), $later->getKey(), $never->getKey()],
            array_column($data->json('qualifications.current'), 'id'),
        );
        $this->assertEquals([$lapsed->getKey()], array_column($data->json('qualifications.expired'), 'id'));
    }

    public function test_empty_state(): void
    {
        $this->actingAs(User::factory()->teamMember()->create())
            ->get(route('mobile.qualifications'))
            ->assertOk()
            ->assertSee(__('No qualifications recorded.'));
    }

    public function test_more_menu_opens_qualifications_in_app(): void
    {
        $this->actingAs(User::factory()->teamMember()->create())
            ->get(route('mobile.more'))
            ->assertOk()
            ->assertSeeHtml('href="'.route('mobile.qualifications').'"');
    }

    public function test_filament_qualification_urls_map_to_mobile_and_back(): void
    {
        $this->assertSame('/m/qualifications', MobileUrl::toMobile(QualificationResource::getUrl(panel: 'member')));
        $this->assertSame(
            QualificationResource::getUrl(panel: 'member'),
            MobileUrl::toFilament(route('mobile.qualifications')),
        );
    }
}
