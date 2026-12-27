<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Mobile\MobileUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MobileUrlTest extends TestCase
{
    #[DataProvider('filamentBookingPaths')]
    public function test_teams_booking_view_maps_to_mobile_booking(string $filament, string $mobile): void
    {
        $this->assertSame($mobile, MobileUrl::toMobile($filament));
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function filamentBookingPaths(): \Iterator
    {
        yield 'relative view' => ['/teams/foxes/bookings/01bookingulid0000000000000', '/m/bookings/01bookingulid0000000000000'];
        yield 'trailing slash stripped' => ['/teams/foxes/bookings/01bookingulid0000000000000/', '/m/bookings/01bookingulid0000000000000'];
        yield 'list' => ['/teams/foxes/bookings', '/m/bookings'];
        yield 'query ignored for path' => ['/teams/foxes/bookings/01bookingulid0000000000000?tab=comments', '/m/bookings/01bookingulid0000000000000'];
        yield 'comment query is kept' => ['/teams/foxes/bookings/01bookingulid0000000000000?comment=01commentulid000000000000', '/m/bookings/01bookingulid0000000000000?comment=01commentulid000000000000'];
    }

    #[DataProvider('memberPanelPaths')]
    public function test_member_panel_pages_map_to_mobile_tabs(string $filament, string $mobile): void
    {
        $this->assertSame($mobile, MobileUrl::toMobile($filament));
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function memberPanelPaths(): \Iterator
    {
        yield 'dashboard' => ['/dashboard', '/m'];
        yield 'bookings' => ['/bookings?tab=invites', '/m/bookings'];
        yield 'inbox' => ['/inbox', '/m/inbox'];
        yield 'inbox notice' => ['/inbox/01noticeulid00000000000000', '/m/inbox/01noticeulid00000000000000'];
        yield 'news' => ['/news', '/m/news'];
        yield 'team news post' => ['/teams/foxes/news/wall-reopens', '/m/news/foxes/wall-reopens'];
        yield 'keys' => ['/keys', '/m/keys'];
        yield 'key view' => ['/keys/01keyulid00000000000000000', '/m/keys/01keyulid00000000000000000'];
        yield 'qualifications' => ['/qualifications', '/m/qualifications'];
        yield 'qualification view' => ['/qualifications/01qualulid0000000000000000', '/m/qualifications'];
        yield 'tasks' => ['/tasks', '/m/tasks'];
        yield 'team task view' => ['/teams/foxes/tasks/01taskulid0000000000000000', '/m/tasks/01taskulid0000000000000000'];
        yield 'task comment query is kept' => ['/teams/foxes/tasks/01taskulid0000000000000000?comment=01commentulid000000000000', '/m/tasks/01taskulid0000000000000000?comment=01commentulid000000000000'];
    }

    public function test_booking_edit_and_create_stay_on_filament(): void
    {
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/bookings/01bookingulid0000000000000/edit'));
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/bookings/create'));
    }

    public function test_news_create_and_edit_stay_on_filament(): void
    {
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/news/create'));
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/news/wall-reopens/edit'));
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/news'));
        $this->assertNull(MobileUrl::toMobile('/news/wall-reopens'));
    }

    public function test_team_task_list_create_and_edit_stay_on_filament(): void
    {
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/tasks'));
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/tasks/create'));
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/tasks/01taskulid0000000000000000/edit'));
    }

    public function test_unmapped_and_external_urls_return_null(): void
    {
        $this->assertNull(MobileUrl::toMobile('/admin/users'));
        $this->assertNull(MobileUrl::toMobile('/'));
        $this->assertNull(MobileUrl::toMobile('/teams/foxes/keys'));
        $this->assertNull(MobileUrl::toMobile('/m/bookings/01bookingulid0000000000000'));
        $this->assertNull(MobileUrl::toMobile('https://example.com/teams/foxes/bookings/01bookingulid0000000000000'));
        $this->assertNull(MobileUrl::toMobile('mailto:lead@example.test'));
        $this->assertNull(MobileUrl::toMobile(null));
    }

    public function test_prefer_mobile_keeps_unmapped_urls_and_rewrites_bookings(): void
    {
        $this->assertSame(
            '/m/bookings/01bookingulid0000000000000',
            MobileUrl::preferMobile('/teams/foxes/bookings/01bookingulid0000000000000'),
        );
        $this->assertSame('/account/notifications', MobileUrl::preferMobile('/account/notifications'));
        $this->assertNull(MobileUrl::preferMobile(null));
        $this->assertTrue(MobileUrl::isMobileDestination('/teams/foxes/bookings/01bookingulid0000000000000'));
        $this->assertFalse(MobileUrl::isMobileDestination('/account/notifications'));
        $this->assertFalse(MobileUrl::isMobileDestination(null));
    }

    public function test_rewrite_html_rewrites_mapped_booking_hrefs_only(): void
    {
        $html = '<p><a href="/teams/foxes/bookings/01bookingulid0000000000000">Booking</a> '
            .'<a href="/teams/foxes/bookings/create">Create</a> '
            .'<a href="https://example.com">External</a></p>';

        $rewritten = MobileUrl::rewriteHtml($html);

        $this->assertStringContainsString('href="/m/bookings/01bookingulid0000000000000"', $rewritten);
        $this->assertStringContainsString('href="/teams/foxes/bookings/create"', $rewritten);
        $this->assertStringContainsString('href="https://example.com"', $rewritten);
    }
}
