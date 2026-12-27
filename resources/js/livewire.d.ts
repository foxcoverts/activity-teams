/**
 * Narrow Livewire 4 and tour globals. Livewire injects `window.Livewire` and
 * `window.Alpine`; this app does not import the Livewire or Alpine runtimes.
 */

export {};

type LivewireLazyInstance = {
    isLazy?: boolean;
    hasBeenLazyLoaded?: boolean;
};

type LivewireComponent = {
    __instance?: LivewireLazyInstance;
    __lazyLoad: (encoded: string) => void;
    loadLazySchema: (schemaKey: string) => void;
    refreshBookingWeather?: () => Promise<void>;
};

type LivewireApi = {
    dispatch: (event: string, ...params: unknown[]) => void;
    find: (id: string) => LivewireComponent | undefined;
};

type TourWire = {
    set: (key: string, value: unknown) => void;
    call: (method: string, ...args: unknown[]) => unknown;
};

type TourProgress = import('./tours/logic.js').TourProgress;

type TourHandoffPayload = {
    key?: string;
    url?: string;
    expectedPage?: string;
    expectedPages?: unknown;
    stepIndex?: number;
};

type TourBootstrapContext = {
    pageClass?: string | null;
    autoStart?: unknown;
};

type AlpineRosterState = {
    expanded?: boolean;
};

declare global {
    interface Window {
        Alpine: import('alpinejs').Alpine & {
            $data: (element: Element) => AlpineRosterState;
        };
        Livewire?: LivewireApi;
        clearAppTourProgress: () => void;
        getAppTourProgress: () => TourProgress | null;
        beginAppTourHandoff: (payload: TourHandoffPayload) => void;
        bootstrapAppTour: (context: TourBootstrapContext, component: TourWire) => void;
        runAppTour: (config: unknown, component: TourWire, startIndex?: number | null) => void;
    }
}
