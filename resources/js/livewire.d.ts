/**
 * Narrow Livewire 4 and tour globals. Livewire injects `window.Livewire` and
 * `window.Alpine`; this app does not import the Livewire or Alpine runtimes.
 */

export {};

interface LivewireLazyInstance {
    isLazy?: boolean;
    hasBeenLazyLoaded?: boolean;
}

interface LivewireComponent {
    __instance?: LivewireLazyInstance;
    __lazyLoad: (encoded: string) => void;
    loadLazySchema: (schemaKey: string) => void;
    refreshBookingWeather?: () => Promise<void>;
}

interface LivewireApi {
    dispatch: (event: string, ...params: unknown[]) => void;
    find: (id: string) => LivewireComponent | undefined;
}

interface TourWire {
    set: (key: string, value: unknown) => void;
    call: (method: string, ...args: unknown[]) => unknown;
}

type TourProgress = import('./tours/logic.js').TourProgress;

interface TourHandoffPayload {
    key?: string;
    url?: string;
    expectedPage?: string;
    expectedPages?: unknown;
    stepIndex?: number;
}

interface TourBootstrapContext {
    pageClass?: string | null;
    autoStart?: unknown;
}

interface AlpineRosterState {
    expanded?: boolean;
}

declare global {
    interface Window {
        Alpine?: import('alpinejs').Alpine & {
            $data: (element: Element) => AlpineRosterState | null;
        };
        Livewire?: LivewireApi;
        clearAppTourProgress: () => void;
        getAppTourProgress: () => TourProgress | null;
        beginAppTourHandoff: (payload: TourHandoffPayload | null) => void;
        bootstrapAppTour: (context: TourBootstrapContext | null, component: TourWire | null) => void;
        runAppTour: (config: unknown, component: TourWire | null, startIndex?: number | null) => void;
    }
}
