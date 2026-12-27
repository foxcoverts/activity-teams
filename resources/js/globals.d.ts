export {};

declare global {
    interface Window {
        Alpine: any;
        Livewire: any;
        clearAppTourProgress: any;
        getAppTourProgress: any;
        beginAppTourHandoff: any;
        bootstrapAppTour: any;
        runAppTour: any;
    }

    interface Navigator {
        connection?: {
            saveData?: boolean;
        };
    }
}
