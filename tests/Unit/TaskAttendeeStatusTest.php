<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\TaskAttendeeStatus;
use App\Support\Palette;
use Filament\Support\Icons\Heroicon;
use PHPUnit\Framework\TestCase;

final class TaskAttendeeStatusTest extends TestCase
{
    public function test_status_colors_and_icons_match_the_response_badges(): void
    {
        $this->assertSame(Palette::uncertain(), TaskAttendeeStatus::NeedsAction->getColor());
        $this->assertSame(Heroicon::OutlinedClock, TaskAttendeeStatus::NeedsAction->getIcon());

        $this->assertSame(Palette::positive(), TaskAttendeeStatus::Accepted->getColor());
        $this->assertSame(Heroicon::CheckCircle, TaskAttendeeStatus::Accepted->getIcon());

        $this->assertSame(Palette::uncertain(), TaskAttendeeStatus::Tentative->getColor());
        $this->assertSame(Heroicon::QuestionMarkCircle, TaskAttendeeStatus::Tentative->getIcon());

        $this->assertSame(Palette::destructive(), TaskAttendeeStatus::Declined->getColor());
        $this->assertSame(Heroicon::XCircle, TaskAttendeeStatus::Declined->getIcon());

        $this->assertSame(Palette::uncertain(), TaskAttendeeStatus::InProcess->getColor());
        $this->assertSame(Heroicon::OutlinedArrowPath, TaskAttendeeStatus::InProcess->getIcon());

        $this->assertSame(Palette::positive(), TaskAttendeeStatus::Completed->getColor());
        $this->assertSame(Heroicon::CheckCircle, TaskAttendeeStatus::Completed->getIcon());
    }
}
