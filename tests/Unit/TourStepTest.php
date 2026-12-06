<?php

namespace Tests\Unit;

use App\Tours\TourEnsure;
use App\Tours\TourStep;
use PHPUnit\Framework\TestCase;

class TourStepTest extends TestCase
{
    public function test_soft_modal_targets_the_open_window_and_keeps_its_flag_through_modifiers(): void
    {
        $step = TourStep::softModal(TourEnsure::PassModalOpen, 'Title', 'Description')
            ->page(self::class)
            ->toArray();

        $this->assertTrue($step['softModal']);
        $this->assertSame(TourStep::FilamentModalWindow, $step['element']);
        $this->assertSame(TourEnsure::PassModalOpen, $step['ensure']);
        $this->assertTrue($step['allowPageInteraction']);
        $this->assertTrue($step['skipIfMissing']);
        $this->assertNull($step['advanceOn']);
        $this->assertSame(self::class, $step['page']);
    }

    public function test_plain_steps_are_not_soft_modals(): void
    {
        $this->assertFalse(TourStep::make('member.keys.pass', 'Pass', 'Description')->toArray()['softModal']);
    }
}
