import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

const { onMock, reloadMock } = vi.hoisted(() => ({
    onMock: vi.fn(),
    reloadMock: vi.fn(),
}));

vi.mock('@inertiajs/svelte', () => ({
    router: {
        on: onMock,
        reload: reloadMock,
    },
}));

import { detectBrowserTimezone, initializeTimezone } from '@/lib/timezone';

describe('timezone cookie helper', () => {
    afterEach(() => {
        vi.clearAllMocks();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('detects the browser IANA timezone when available', () => {
        vi.spyOn(Intl, 'DateTimeFormat').mockReturnValue({
            resolvedOptions: () => ({ timeZone: 'Asia/Taipei' }),
        } as unknown as Intl.DateTimeFormat);

        expect(detectBrowserTimezone()).toBe('Asia/Taipei');
    });

    it('returns null when resolved timezone is empty', () => {
        vi.spyOn(Intl, 'DateTimeFormat').mockReturnValue({
            resolvedOptions: () => ({ timeZone: '' }),
        } as unknown as Intl.DateTimeFormat);

        expect(detectBrowserTimezone()).toBeNull();
    });

    it('writes URL-encoded timezone cookie and reloads dashboard stats once when cookie was missing', () => {
        const mockDocument = { cookie: '' };
        const unsubscribe = vi.fn();
        let navigateCallback:
            | ((event: {
                  detail: { page: { props?: { stats?: unknown } } };
              }) => void)
            | undefined;

        onMock.mockImplementation((_eventName, cb) => {
            navigateCallback = cb;
            return unsubscribe;
        });

        vi.stubGlobal('document', mockDocument);
        vi.spyOn(Intl, 'DateTimeFormat').mockReturnValue({
            resolvedOptions: () => ({ timeZone: 'Asia/Tokyo' }),
        } as unknown as Intl.DateTimeFormat);

        initializeTimezone();

        expect(mockDocument.cookie).toBe(
            'timezone=Asia%2FTokyo;path=/;max-age=31536000;SameSite=Lax',
        );
        expect(onMock).toHaveBeenCalledWith('navigate', expect.any(Function));

        navigateCallback?.({ detail: { page: { props: { stats: {} } } } });

        expect(unsubscribe).toHaveBeenCalledTimes(1);
        expect(reloadMock).toHaveBeenCalledTimes(1);
        expect(reloadMock).toHaveBeenCalledWith({ only: ['stats'] });
    });

    it('unsubscribes without reloading stats when initial page has no stats prop', () => {
        const mockDocument = { cookie: 'locale=zh_TW' };
        const unsubscribe = vi.fn();
        let navigateCallback:
            | ((event: {
                  detail: { page: { props?: { stats?: unknown } } };
              }) => void)
            | undefined;

        onMock.mockImplementation((_eventName, cb) => {
            navigateCallback = cb;
            return unsubscribe;
        });

        vi.stubGlobal('document', mockDocument);
        vi.spyOn(Intl, 'DateTimeFormat').mockReturnValue({
            resolvedOptions: () => ({ timeZone: 'Asia/Taipei' }),
        } as unknown as Intl.DateTimeFormat);

        initializeTimezone();
        navigateCallback?.({ detail: { page: { props: {} } } });

        expect(unsubscribe).toHaveBeenCalledTimes(1);
        expect(reloadMock).not.toHaveBeenCalled();
    });

    it('skips navigate listener and reload when cookie already matches browser timezone', () => {
        const mockDocument = {
            cookie: 'locale=zh_TW; timezone=Asia%2FTaipei',
        };
        vi.stubGlobal('document', mockDocument);
        vi.spyOn(Intl, 'DateTimeFormat').mockReturnValue({
            resolvedOptions: () => ({ timeZone: 'Asia/Taipei' }),
        } as unknown as Intl.DateTimeFormat);

        initializeTimezone();

        expect(onMock).not.toHaveBeenCalled();
        expect(reloadMock).not.toHaveBeenCalled();
    });

    it('does nothing during SSR when document is undefined', () => {
        vi.stubGlobal('document', undefined);

        expect(() => initializeTimezone()).not.toThrow();
        expect(onMock).not.toHaveBeenCalled();
    });
});
