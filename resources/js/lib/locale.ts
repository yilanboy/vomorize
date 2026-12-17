import { page, router } from '@inertiajs/svelte';
import type { SupportedLocale } from '@/types/ui';

export type { SupportedLocale };

export function getSupportedLocales(): readonly SupportedLocale[] {
    return page.props.supportedLocales ?? [];
}

export function getDefaultLocale(): SupportedLocale {
    return page.props.defaultLocale ?? page.props.locale ?? '';
}

export function isSupportedLocale(value: unknown): value is SupportedLocale {
    return typeof value === 'string' && getSupportedLocales().includes(value);
}

export function setLocale(locale: SupportedLocale): void {
    if (typeof document !== 'undefined') {
        const maxAge = 365 * 24 * 60 * 60;
        document.cookie = `locale=${locale};path=/;max-age=${maxAge};SameSite=Lax`;
        document.documentElement.lang = locale.replace('_', '-');
    }

    router.reload();
}
