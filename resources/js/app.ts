import { createInertiaApp, page } from '@inertiajs/svelte';
import AppLayout from '@/layouts/AppLayout.svelte';
import AuthLayout from '@/layouts/AuthLayout.svelte';
import QuizLayout from '@/layouts/QuizLayout.svelte';
import SettingsLayout from '@/layouts/settings/Layout.svelte';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializeProgressSync } from '@/lib/progressSync';
import { registerSrsRulesResolver } from '@/lib/srsProgress';
import { initializeTheme } from '@/lib/theme.svelte';
import { initializeTimezone } from '@/lib/timezone';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

const authPages = new Set([
    'login/Page',
    'register/Page',
    'forgot-password/Page',
    'reset-password/Page',
    'verify-email/Page',
    'confirm-password/Page',
    'two-factor-challenge/Page',
]);

const quizPages = new Set([
    'groups/intro/Page',
    'groups/quiz/Page',
    'quiz/play/Page',
]);

registerSrsRulesResolver(() => page.props?.srsRules);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case authPages.has(name):
                return AuthLayout;
            case quizPages.has(name):
                return QuizLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will sync the browser IANA timezone cookie for local midnight streak cutoffs...
initializeTimezone();

// This will listen for flash toast data from the server...
initializeFlashToast();

// This will automatically sync guest IndexedDB progress upon login or registration...
initializeProgressSync();
