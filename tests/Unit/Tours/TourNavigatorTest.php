<?php

namespace Tests\Unit\Tours;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Teams\Resources\Bookings\Pages\ListBookings;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Tours\TourNavigator;
use App\Tours\TourStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Tours\Fixtures\FakeTour;

class TourNavigatorTest extends TestCase
{
    private const string ListPage = ListBookings::class;

    private const string ViewPage = ViewBooking::class;

    private const string OtherPage = Dashboard::class;

    /**
     * @return array<string, array{list<class-string>, ?string, bool}>
     */
    public static function pageMatches(): array
    {
        return [
            'global tour on any page' => [[], self::OtherPage, true],
            'global tour without a page' => [[], null, false],
            'global tour with an empty page' => [[], '', false],
            'listed page' => [[self::ListPage, self::ViewPage], self::ViewPage, true],
            'unlisted page' => [[self::ListPage], self::OtherPage, false],
            'listed tour without a page' => [[self::ListPage], null, false],
        ];
    }

    /**
     * @param  list<class-string>  $pages
     */
    #[DataProvider('pageMatches')]
    public function test_matches_page(array $pages, ?string $pageClass, bool $expected): void
    {
        $tour = new FakeTour(pages: $pages);

        $this->assertSame($expected, (new TourNavigator)->matchesPage($tour, $pageClass));
    }

    public function test_first_step_index_for_page_skips_steps_on_other_pages(): void
    {
        $tour = new FakeTour(steps: [
            TourStep::make(null, 'List intro', 'Body')->page(self::ListPage),
            TourStep::make('member.list', 'List', 'Body')->page(self::ListPage),
            TourStep::make(null, 'View intro', 'Body')->page(self::ViewPage),
        ]);
        $navigator = new TourNavigator;

        $this->assertSame(0, $navigator->firstStepIndexForPage($tour, self::ListPage));
        $this->assertSame(2, $navigator->firstStepIndexForPage($tour, self::ViewPage));
    }

    public function test_first_step_index_for_page_accepts_steps_without_a_page(): void
    {
        $tour = new FakeTour(steps: [
            TourStep::make(null, 'List intro', 'Body')->page(self::ListPage),
            TourStep::make(null, 'Anywhere', 'Body'),
        ]);

        $this->assertSame(1, (new TourNavigator)->firstStepIndexForPage($tour, self::OtherPage));
    }

    public function test_first_step_index_for_page_falls_back_to_the_first_step(): void
    {
        $tour = new FakeTour(steps: [
            TourStep::make(null, 'List intro', 'Body')->page(self::ListPage),
        ]);

        $this->assertSame(0, (new TourNavigator)->firstStepIndexForPage($tour, self::OtherPage));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function searches(): array
    {
        return [
            'label' => ['respond', true],
            'label in another case' => ['RESPOND', true],
            'keyword' => ['rsvp', true],
            'part of a keyword' => ['invit', true],
            'surrounding spaces' => ['  rsvp  ', true],
            'unrelated' => ['equipment', false],
            'blank' => ['   ', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('searches')]
    public function test_matches_search_on_label_and_keywords(string $search, bool $expected): void
    {
        $tour = new FakeTour(label: 'Respond to a booking', keywords: ['RSVP', 'Invitation']);

        $this->assertSame($expected, (new TourNavigator)->matchesSearch($tour, $search));
    }

    public function test_matches_search_ignores_blank_and_non_string_keywords(): void
    {
        $tour = new FakeTour(label: 'Respond to a booking', keywords: ['', null, 42, 'RSVP']);
        $navigator = new TourNavigator;

        $this->assertTrue($navigator->matchesSearch($tour, 'rsvp'));
        $this->assertFalse($navigator->matchesSearch($tour, '42'));
    }
}
