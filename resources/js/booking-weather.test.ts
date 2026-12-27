import { afterEach, beforeEach, describe, expect, it, vi, type Mock } from 'vitest';
import { bookingWeather } from './booking-weather.js';

describe('booking weather', () => {
    let section: HTMLElement;
    let weather: ReturnType<typeof bookingWeather>;
    let refresh: Mock<() => Promise<void>>;

    function setForecast(ageMinutes: number) {
        const fetched = Date.now() / 1000 - ageMinutes * 60;
        section.dataset.weatherFetchedAt = String(fetched);
        section.dataset.weatherFreshUntil = String(fetched + 3600);
        section.dataset.weatherExpiresAt = String(fetched + 21600);
    }

    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-06-10T10:00:00Z'));
        section = document.createElement('div');
        section.dataset.weatherEndsAt = String(Date.now() / 1000 + 86400);
        refresh = vi.fn(() => {
            setForecast(0);

            return Promise.resolve();
        });
        weather = bookingWeather();
        weather.$root = section;
        weather.$wire = { refreshBookingWeather: refresh };
    });

    afterEach(() => {
        weather.destroy();
        vi.restoreAllMocks();
        vi.useRealTimers();
    });

    it('checks fetch age on return and coalesces focus, visibility and history events', async () => {
        setForecast(59);
        weather.init();
        window.dispatchEvent(new Event('focus'));
        expect(refresh).not.toHaveBeenCalled();

        vi.setSystemTime(Date.now() + 120_000);
        const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
        document.dispatchEvent(new Event('visibilitychange'));
        expect(refresh).not.toHaveBeenCalled();

        hidden.mockReturnValue(false);
        document.dispatchEvent(new Event('visibilitychange'));
        window.dispatchEvent(new Event('focus'));
        expect(weather.weatherStatus).toBe('1 hour old · Updating…');
        await Promise.resolve();
        expect(weather.weatherStatus).toBe('');
        window.dispatchEvent(new Event('focus'));
        expect(refresh).toHaveBeenCalledTimes(1);
    });

    it('keeps one lookup in flight across repeated returns and recovers after a disconnect', async () => {
        setForecast(90);
        const pending = Promise.withResolvers<undefined>();
        refresh.mockReturnValueOnce(pending.promise);
        weather.init();
        vi.setSystemTime(Date.now() + 90_000);
        window.dispatchEvent(new Event('focus'));
        document.dispatchEvent(new Event('visibilitychange'));
        expect(refresh).toHaveBeenCalledTimes(1);

        pending.reject({ status: null });
        await Promise.resolve();
        expect(weather.weatherStatus).toBe('1 hour old');
        vi.setSystemTime(Date.now() + 61_000);
        window.dispatchEvent(new Event('focus'));
        await Promise.resolve();
        expect(weather.weatherStatus).toBe('');
        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('keeps the original age after failure and hides expired data during the next lookup', async () => {
        setForecast(359);
        refresh.mockResolvedValueOnce(undefined);
        weather.init();
        await Promise.resolve();
        expect(weather.weatherStatus).toBe('5 hours old');
        expect(weather.weatherExpired).toBe(false);
        window.dispatchEvent(new Event('focus'));
        expect(refresh).toHaveBeenCalledTimes(1);

        vi.setSystemTime(Date.now() + 60_000);
        window.dispatchEvent(new Event('pageshow'));
        expect(refresh).toHaveBeenCalledTimes(1);
        window.dispatchEvent(Object.assign(new Event('pageshow'), { persisted: true }));
        expect(weather.weatherExpired).toBe(true);
        expect(weather.weatherStatus).toBe('Looking up weather…');
        await Promise.resolve();
        expect(weather.weatherExpired).toBe(false);
        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('stops loading on a cold miss and retries only on a later return', async () => {
        section.dataset.weatherFetchedAt = '0';
        section.dataset.weatherFreshUntil = '0';
        section.dataset.weatherExpiresAt = '0';
        refresh.mockResolvedValueOnce(undefined);
        weather.init();
        expect(weather.weatherLoading).toBe(true);
        await Promise.resolve();
        expect(weather.weatherLoading).toBe(false);
        window.dispatchEvent(new Event('focus'));
        expect(refresh).toHaveBeenCalledTimes(1);

        vi.setSystemTime(Date.now() + 61_000);
        window.dispatchEvent(new Event('focus'));
        expect(refresh).toHaveBeenCalledTimes(2);
    });

    it('checks a finished booking even with fresh data and removes listeners on navigation', async () => {
        setForecast(0);
        section.dataset.weatherEndsAt = String(Date.now() / 1000 + 60);
        weather.init();
        vi.setSystemTime(Date.now() + 61_000);
        window.dispatchEvent(new Event('focus'));
        expect(weather.weatherExpired).toBe(true);
        await Promise.resolve();
        weather.destroy();
        vi.setSystemTime(Date.now() + 120_000);
        window.dispatchEvent(new Event('focus'));
        document.dispatchEvent(new Event('visibilitychange'));
        expect(refresh).toHaveBeenCalledTimes(1);
    });
});
