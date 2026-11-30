<?php

namespace App\Filament\Tours;

use App\Tours\Contracts\Tour;
use App\Tours\TourRegistry;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Blade;

final class ToursPlugin implements Plugin
{
    private static bool $hooksRegistered = false;

    /**
     * @param  list<class-string<Tour>>  $tours
     */
    public function __construct(
        private array $tours = [],
    ) {}

    public static function make(): static
    {
        return new self;
    }

    /**
     * @param  list<class-string<Tour>>  $tours
     */
    public function tours(array $tours): static
    {
        $this->tours = $tours;

        return $this;
    }

    public function getId(): string
    {
        return 'app-tours';
    }

    public function register(Panel $panel): void
    {
        //
    }

    public function boot(Panel $panel): void
    {
        app(TourRegistry::class)->registerTours($this->tours);

        if (self::$hooksRegistered) {
            return;
        }

        self::$hooksRegistered = true;

        FilamentView::registerRenderHook(
            PanelsRenderHook::GLOBAL_SEARCH_AFTER,
            fn (): string => Blade::render('@livewire(\'filament.tours.tour-host\')'),
        );

        FilamentView::registerRenderHook(
            PanelsRenderHook::SCRIPTS_AFTER,
            fn (): string => Blade::render('@vite(\'resources/js/tours.js\')'),
        );
    }
}
