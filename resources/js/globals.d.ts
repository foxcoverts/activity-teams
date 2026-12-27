export {};

declare global {
    interface Navigator {
        connection?: {
            saveData?: boolean;
        };
    }

    interface AlpineComponent {
        $wire: {
            refreshBookingWeather: () => Promise<void>;
        };
    }
}
