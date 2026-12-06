<?php

declare(strict_types=1);

namespace Tests\Unit\Tours;

use App\Tours\TourEnsure;
use App\Tours\TourStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TourStepTest extends TestCase
{
    /**
     * @return \Iterator<string, array{string|null, string|null}>
     */
    public static function elements(): \Iterator
    {
        yield 'data-tour key' => ['member.example', '[data-tour="member.example"]'];
        yield 'class selector' => ['.fi-example', '.fi-example'];
        yield 'id selector' => ['#example', '#example'];
        yield 'attribute selector' => ['[data-example]', '[data-example]'];
        yield 'no element' => [null, null];
        yield 'empty element' => ['', null];
    }

    #[DataProvider('elements')]
    public function test_element_resolves_data_tour_keys_and_keeps_raw_selectors(?string $element, ?string $expected): void
    {
        $this->assertSame($expected, TourStep::make($element, 'Title', 'Body')->toArray()['element']);
    }

    public function test_page_is_optional_in_the_payload(): void
    {
        $this->assertNull(TourStep::make(null, 'Title', 'Body')->toArray()['page']);
        $this->assertSame(self::class, TourStep::make('member.example', 'Title', 'Body')->page(self::class)->toArray()['page']);
    }

    public function test_skip_if_missing_is_off_unless_requested(): void
    {
        $this->assertFalse(TourStep::make(null, 'Title', 'Body')->toArray()['skipIfMissing']);
        $this->assertTrue(TourStep::make('member.example', 'Title', 'Body')->skipIfMissing()->toArray()['skipIfMissing']);
    }

    public function test_modifiers_keep_earlier_settings(): void
    {
        $step = TourStep::make('member.example', 'Title', 'Body', 'left')
            ->allowPageInteraction()
            ->advanceOn('click')
            ->ensure(TourEnsure::UserMenuOpen)
            ->page(self::class)
            ->skipIfMissing()
            ->toArray();

        $this->assertSame('left', $step['side']);
        $this->assertTrue($step['allowPageInteraction']);
        $this->assertSame('click', $step['advanceOn']);
        $this->assertSame(TourEnsure::UserMenuOpen, $step['ensure']);
        $this->assertSame(self::class, $step['page']);
        $this->assertTrue($step['skipIfMissing']);
    }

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

    public function test_advance_on_choice_allows_page_interaction_and_survives_later_modifiers(): void
    {
        $plain = TourStep::make('member.example', 'Title', 'Body')->toArray();
        $choice = TourStep::make('member.example', 'Title', 'Body')
            ->advanceOnChoice()
            ->skipIfMissing()
            ->toArray();

        $this->assertFalse($plain['advanceOnChoice']);
        $this->assertTrue($choice['advanceOnChoice']);
        $this->assertTrue($choice['allowPageInteraction']);
        $this->assertTrue($choice['skipIfMissing']);
    }

    public function test_only_when_disabled_is_an_optional_step(): void
    {
        $plain = TourStep::make('member.example', 'Title', 'Body')->toArray();
        $disabled = TourStep::make('member.example', 'Title', 'Body')->onlyWhenDisabled()->toArray();

        $this->assertFalse($plain['onlyWhenDisabled']);
        $this->assertTrue($disabled['onlyWhenDisabled']);
        $this->assertTrue($disabled['skipIfMissing']);
    }

    public function test_plain_steps_are_not_soft_modals(): void
    {
        $this->assertFalse(TourStep::make('member.pass', 'Pass', 'Description')->toArray()['softModal']);
    }
}
