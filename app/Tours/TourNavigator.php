<?php

namespace App\Tours;

use App\Models\User;
use App\Tours\Contracts\Tour;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

final class TourNavigator
{
    /**
     * Whether this tour may run on the given Filament page class.
     * An empty pages() list matches every page (header-chrome tours).
     */
    public function matchesPage(Tour $tour, ?string $pageClass): bool
    {
        if ($pageClass === null || $pageClass === '') {
            return false;
        }

        $pages = $tour->pages();

        if ($pages === []) {
            return true;
        }

        return in_array($pageClass, $pages, true);
    }

    /**
     * Prefer a tour-specific destination (e.g. a booking that satisfies gating),
     * else pages()[0] — may differ from Start’s entryPages().
     * Global tours (empty pages()) stay on the current page when known.
     */
    public function tourUrl(Tour $tour, User $user, ?string $pageClass): ?string
    {
        $recovery = $this->recoveryUrl($tour, $user, $pageClass);

        if ($recovery !== null) {
            return $recovery;
        }

        if ($tour->pages() === []) {
            return $this->urlForPage($pageClass);
        }

        return $this->urlForPage($tour->pages()[0] ?? null);
    }

    /**
     * Resolve a start URL and the page class that URL actually serves (keeps
     * handoff expectedPage aligned with the destination).
     *
     * @return array{url: string, pageClass: class-string}|null
     */
    public function tourEntry(Tour $tour, User $user, ?string $pageClass): ?array
    {
        if ($tour->pages() === []) {
            if (! is_string($pageClass) || $pageClass === '') {
                return null;
            }

            $url = $this->urlForPage($pageClass);

            return $url === null ? null : [
                'url' => $url,
                'pageClass' => $pageClass,
            ];
        }

        $recovery = $this->recoveryUrl($tour, $user, $pageClass);
        $recoveryPage = $tour->pages()[0] ?? null;

        if ($recovery !== null && is_string($recoveryPage) && $recoveryPage !== '') {
            return [
                'url' => $recovery,
                'pageClass' => $recoveryPage,
            ];
        }

        /** @var list<class-string> $candidates */
        $candidates = method_exists($tour, 'entryPages') && $tour->entryPages() !== []
            ? $tour->entryPages()
            : array_values(array_filter([$tour->pages()[0] ?? null]));

        foreach ($candidates as $candidate) {
            $url = $this->urlForPage($candidate);

            if ($url === null) {
                continue;
            }

            return [
                'url' => $url,
                'pageClass' => $candidate,
            ];
        }

        return null;
    }

    /**
     * Start destination from Help: Referer page when it belongs to the tour,
     * otherwise the usual tour entry.
     *
     * @return array{url: string, pageClass: class-string}|null
     */
    public function startEntryFromContext(Tour $tour, User $user, ?string $contextPageClass, ?string $contextUrl = null): ?array
    {
        if ($this->matchesPage($tour, $contextPageClass)) {
            $url = is_string($contextUrl) && $contextUrl !== ''
                ? $contextUrl
                : $this->urlForPage($contextPageClass);

            if ($url !== null) {
                return [
                    'url' => $url,
                    'pageClass' => $contextPageClass,
                ];
            }
        }

        return $this->tourEntry($tour, $user, $contextPageClass);
    }

    /**
     * First step that belongs on $pageClass (null page = any page).
     */
    public function firstStepIndexForPage(Tour $tour, string $pageClass): int
    {
        foreach ($tour->steps() as $index => $step) {
            if ($step->page === null || $step->page === $pageClass) {
                return $index;
            }
        }

        return 0;
    }

    public function recoveryUrl(Tour $tour, User $user, ?string $pageClass): ?string
    {
        if (method_exists($tour, 'recoveryUrl')) {
            $url = $tour->recoveryUrl($user, $pageClass);

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    public function recoveryLabel(Tour $tour): string
    {
        if (method_exists($tour, 'recoveryLabel')) {
            $label = $tour->recoveryLabel();

            if (is_string($label) && $label !== '') {
                return $label;
            }
        }

        return __('Open page');
    }

    public function unavailableHint(Tour $tour, User $user, ?string $pageClass): string
    {
        if (method_exists($tour, 'unavailableHint')) {
            $hint = $tour->unavailableHint($user, $pageClass);

            if (is_string($hint) && $hint !== '') {
                return $hint;
            }
        }

        return __('Not available on this page');
    }

    /**
     * @param  class-string|null  $pageClass
     */
    public function urlForPage(?string $pageClass): ?string
    {
        if ($pageClass === null || $pageClass === '' || ! method_exists($pageClass, 'getUrl')) {
            return null;
        }

        foreach ($this->panelOrderForPage($pageClass) as $panelId) {
            try {
                $url = $panelId === 'teams'
                    ? $pageClass::getUrl(panel: $panelId, tenant: Filament::getTenant())
                    : $pageClass::getUrl(panel: $panelId);
            } catch (\Throwable) {
                continue;
            }

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return null;
    }

    /**
     * Prefer the panel that owns the page class. Asking Member\ListKeys for a
     * teams-panel URL wrongly yields /teams/{tenant}/keys (403 for non-managers).
     *
     * @param  class-string  $pageClass
     * @return list<string>
     */
    public function panelOrderForPage(string $pageClass): array
    {
        $current = filament()->getCurrentPanel()?->getId() ?? 'member';

        $home = match (true) {
            str_contains($pageClass, '\\Filament\\Member\\') => 'member',
            str_contains($pageClass, '\\Filament\\Teams\\') => 'teams',
            str_contains($pageClass, '\\Filament\\Admin\\') => 'admin',
            default => $current,
        };

        return array_values(array_unique([$home, $current, 'member', 'teams', 'admin']));
    }

    public function pageClassFromRoute(?Route $route): ?string
    {
        $controller = $route?->getControllerClass();

        if (! is_string($controller) || $controller === '' || ! is_subclass_of($controller, Page::class)) {
            return null;
        }

        return $controller;
    }

    public function pageClassFromUrl(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return null;
        }

        try {
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }

        return $this->pageClassFromRoute($route);
    }

    /**
     * Prior page for Help list/view: Referer when it resolves to a Filament page.
     *
     * @return class-string|null
     */
    public function contextPageClassFromReferer(?string $referer = null): ?string
    {
        return $this->pageClassFromUrl($referer ?? request()->headers->get('Referer'));
    }

    public function matchesSearch(Tour $tour, string $search): bool
    {
        $needle = mb_strtolower(trim($search));

        if ($needle === '') {
            return false;
        }

        $haystacks = [
            mb_strtolower($tour->label()),
            ...array_map(
                mb_strtolower(...),
                array_values(array_filter(
                    $tour->keywords(),
                    fn (mixed $keyword): bool => is_string($keyword) && $keyword !== '',
                )),
            ),
        ];

        foreach ($haystacks as $haystack) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
