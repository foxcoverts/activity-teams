const retryDelay = 60_000;

export interface BookingWeather {
    weatherLoading: boolean;
    weatherExpired: boolean;
    weatherAge: string;
    weatherStatus: string;
    $root: HTMLElement;
    $wire: {
        refreshBookingWeather: () => Promise<void>;
    };
    init: () => void;
    destroy: () => void;
    updateAge: () => boolean;
    checkWeather: () => Promise<void>;
}

export function bookingWeather(): BookingWeather {
    const listeners = new AbortController();
    let retryAfter = 0;

    const component: BookingWeather = {
        weatherLoading: false,
        weatherExpired: false,
        weatherAge: '',
        $root: document.createElement('div'),
        $wire: {
            refreshBookingWeather: () => Promise.resolve(),
        },

        get weatherStatus() {
            if (this.weatherExpired) {
                return this.weatherLoading ? 'Looking up weather…' : '';
            }

            return [this.weatherAge, this.weatherLoading ? 'Updating…' : ''].filter(Boolean).join(' · ');
        },

        init() {
            const options = { signal: listeners.signal };
            const check = () => {
                void this.checkWeather();
            };
            document.addEventListener('visibilitychange', check, options);
            window.addEventListener('focus', check, options);
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) {
                    check();
                }
            }, options);
            check();
        },

        destroy() {
            listeners.abort();
        },

        updateAge(): boolean {
            const { weatherFetchedAt, weatherFreshUntil, weatherExpiresAt, weatherEndsAt } = this.$root.dataset;
            const now = Date.now() / 1000;
            const ended = now > Number(weatherEndsAt);
            const stale = now >= Number(weatherFreshUntil);

            this.weatherExpired = ended || (Number(weatherFetchedAt) > 0 && now >= Number(weatherExpiresAt));
            this.weatherAge = '';
            if (stale && Number(weatherFetchedAt) && !this.weatherExpired) {
                const hours = Math.floor((now - Number(weatherFetchedAt)) / 3600);
                this.weatherAge = hours === 1 ? '1 hour old' : `${String(hours)} hours old`;
            }

            return stale || ended;
        },

        async checkWeather() {
            if (document.hidden || this.weatherLoading || !this.updateAge() || Date.now() < retryAfter) {
                return;
            }

            this.weatherLoading = true;
            try {
                await this.$wire.refreshBookingWeather();
            } catch (error) {
                // Livewire rejects cancelled or failed requests with a status payload.
                if ((error as { status?: unknown } | null)?.status === undefined) {
                    throw error;
                }
            } finally {
                // Livewire has morphed the section; read the replacement deadlines, not the initial ones.
                this.weatherLoading = false;
                if (!listeners.signal.aborted) {
                    retryAfter = this.updateAge() ? Date.now() + retryDelay : 0;
                }
            }
        },
    };

    return component;
}

document.addEventListener('alpine:init', () => {
    window.Alpine?.data('bookingWeather', bookingWeather);
}, { once: true });
