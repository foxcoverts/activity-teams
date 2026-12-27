<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\BookingAttendeeResponse;
use App\Enums\BookingAttendeeStatus;
use App\Support\Palette;
use Filament\Support\Icons\Heroicon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingAttendeeStatusTest extends TestCase
{
    public function test_status_colors_and_icons_match_the_roster_badges(): void
    {
        $this->assertSame(Palette::positive(), BookingAttendeeStatus::Accepted->getColor());
        $this->assertSame(Heroicon::CheckCircle, BookingAttendeeStatus::Accepted->getIcon());

        $this->assertSame(Palette::uncertain(), BookingAttendeeStatus::Tentative->getColor());
        $this->assertSame(Heroicon::CheckCircle, BookingAttendeeStatus::Tentative->getIcon());

        $this->assertSame(Palette::destructive(), BookingAttendeeStatus::Declined->getColor());
        $this->assertSame(Heroicon::XCircle, BookingAttendeeStatus::Declined->getIcon());

        $this->assertSame(Palette::uncertain(), BookingAttendeeStatus::NeedsAction->getColor());
        $this->assertSame(Heroicon::QuestionMarkCircle, BookingAttendeeStatus::NeedsAction->getIcon());
    }

    public function test_a_response_maps_to_the_attendance_status(): void
    {
        $this->assertSame(BookingAttendeeStatus::Accepted, BookingAttendeeResponse::Yes->toStatus());
        $this->assertSame(BookingAttendeeStatus::Declined, BookingAttendeeResponse::No->toStatus());
        $this->assertSame(BookingAttendeeStatus::Tentative, BookingAttendeeResponse::Maybe->toStatus());

        $this->assertSame(BookingAttendeeResponse::Yes, BookingAttendeeResponse::tryFromStatus(BookingAttendeeStatus::Accepted));
        $this->assertSame(BookingAttendeeResponse::No, BookingAttendeeResponse::tryFromStatus(BookingAttendeeStatus::Declined));
        $this->assertSame(BookingAttendeeResponse::Maybe, BookingAttendeeResponse::tryFromStatus(BookingAttendeeStatus::Tentative));
        $this->assertNull(BookingAttendeeResponse::tryFromStatus(BookingAttendeeStatus::NeedsAction));

        $this->assertSame(Palette::uncertain(), BookingAttendeeResponse::Maybe->getColor());
        $this->assertSame(Heroicon::QuestionMarkCircle, BookingAttendeeResponse::Maybe->getIcon());
    }

    /**
     * @return \Iterator<string, array{BookingAttendeeStatus, BookingAttendeeStatus, BookingAttendeeStatus}>
     */
    public static function reconcileCases(): \Iterator
    {
        yield 'same answer' => [
            BookingAttendeeStatus::Accepted,
            BookingAttendeeStatus::Accepted,
            BookingAttendeeStatus::Accepted,
        ];
        yield 'other unanswered' => [
            BookingAttendeeStatus::Accepted,
            BookingAttendeeStatus::NeedsAction,
            BookingAttendeeStatus::Accepted,
        ];
        yield 'account unanswered' => [
            BookingAttendeeStatus::NeedsAction,
            BookingAttendeeStatus::Declined,
            BookingAttendeeStatus::Declined,
        ];
        yield 'both unanswered' => [
            BookingAttendeeStatus::NeedsAction,
            BookingAttendeeStatus::NeedsAction,
            BookingAttendeeStatus::NeedsAction,
        ];
        yield 'conflicting accepted and declined' => [
            BookingAttendeeStatus::Declined,
            BookingAttendeeStatus::Accepted,
            BookingAttendeeStatus::NeedsAction,
        ];
        yield 'conflicting accepted and tentative' => [
            BookingAttendeeStatus::Accepted,
            BookingAttendeeStatus::Tentative,
            BookingAttendeeStatus::NeedsAction,
        ];
    }

    #[DataProvider('reconcileCases')]
    public function test_reconcile_merges_two_attendance_statuses(
        BookingAttendeeStatus $account,
        BookingAttendeeStatus $placeholder,
        BookingAttendeeStatus $expected,
    ): void {
        $this->assertSame($expected, $account->reconcile($placeholder));
    }

    /**
     * @return \Iterator<string, array{string, BookingAttendeeStatus|null}>
     */
    public static function partStatCases(): \Iterator
    {
        yield 'ACCEPTED' => ['ACCEPTED', BookingAttendeeStatus::Accepted];
        yield 'DECLINED' => ['DECLINED', BookingAttendeeStatus::Declined];
        yield 'NEEDS-ACTION' => ['NEEDS-ACTION', BookingAttendeeStatus::NeedsAction];
        yield 'TENTATIVE' => ['TENTATIVE', BookingAttendeeStatus::Tentative];
        yield 'unknown' => ['UNKNOWN', null];
    }

    #[DataProvider('partStatCases')]
    public function test_try_from_partstat(string $partStat, ?BookingAttendeeStatus $expected): void
    {
        $this->assertSame($expected, BookingAttendeeStatus::tryFromPartstat($partStat));
    }
}
