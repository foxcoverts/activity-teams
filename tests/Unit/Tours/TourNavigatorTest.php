<?php

declare(strict_types=1);

namespace Tests\Unit\Tours;

use App\Filament\Member\Pages\Dashboard;
use App\Filament\Teams\Resources\Bookings\Pages\ListBookings;
use App\Filament\Teams\Resources\Bookings\Pages\ViewBooking;
use App\Tours\TourNavigator;
use App\Tours\TourStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Tours\Fixtures\FakeTour;

final class TourNavigatorTest extends TestCase
{
    private const string ListPage = ListBookings::class;

    private const string ViewPage = ViewBooking::class;

    private const string OtherPage = Dashboard::class;

    /**
     * @return \Iterator<string, array{list<class-string>, string|null, bool}>
     */
    public static function pageMatches(): \Iterator
    {
        yield 'global tour on any page' => [[], self::OtherPage, true];
        yield 'global tour without a page' => [[], null, false];
        yield 'global tour with an empty page' => [[], '', false];
        yield 'listed page' => [[self::ListPage, self::ViewPage], self::ViewPage, true];
        yield 'unlisted page' => [[self::ListPage], self::OtherPage, false];
        yield 'listed tour without a page' => [[self::ListPage], null, false];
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
     * @return \Iterator<string, array{string, bool}>
     */
    public static function searches(): \Iterator
    {
        yield 'label' => ['respond', true];
        yield 'label in another case' => ['RESPOND', true];
        yield 'keyword' => ['rsvp', true];
        yield 'part of a keyword' => ['invit', true];
        yield 'surrounding spaces' => ['  rsvp  ', true];
        yield 'unrelated' => ['equipment', false];
        yield 'blank' => ['   ', false];
        yield 'empty' => ['', false];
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
