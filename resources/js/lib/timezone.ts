import { router } from '@inertiajs/svelte';

export function detectBrowserTimezone(): string | null {
    if (
        typeof Intl === 'undefined' ||
        typeof Intl.DateTimeFormat !== 'function'
    ) {
        return null;
    }

    const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

    return typeof timeZone === 'string' && timeZone.length > 0
        ? timeZone
        : null;
}

function readTimezoneCookie(): string | null {
    if (typeof document === 'undefined' || !document.cookie) {
        return null;
    }

    const entry = document.cookie
        .split(';')
        .map((part) => part.trim())
        .find((part) => part.startsWith('timezone='));

    if (!entry) {
        return null;
    }

    try {
        return decodeURIComponent(entry.slice('timezone='.length)) || null;
    } catch {
        return null;
    }
}

export function initializeTimezone(): void {
    if (typeof document === 'undefined') {
        return;
    }

    const timeZone = detectBrowserTimezone();
    if (!timeZone) {
        return;
    }

    const previousTimezone = readTimezoneCookie();
    const maxAge = 365 * 24 * 60 * 60;
    document.cookie = `timezone=${encodeURIComponent(timeZone)};path=/;max-age=${maxAge};SameSite=Lax`;

    if (previousTimezone !== timeZone) {
        const stopListening = router.on('navigate', (event) => {
            stopListening();

            if (event.detail.page.props?.stats !== undefined) {
                router.reload({ only: ['stats'] });
            }
        });
    }
}
