import {
    InvalidDomainError,
    NotSupportedError,
    PasskeyError,
    PasskeyExistsError,
    ServerError,
    UnexpectedResponseError,
    UserCancelledError,
} from '@laravel/passkeys';
import { describe, expect, it } from 'vite-plus/test';
import { resolvePasskeyErrorMessage } from '@/lib/passkeyError';

const identityTranslate = (key: string): string => key;

describe('resolvePasskeyErrorMessage', () => {
    it('returns null when both errorInstance and fallbackError are null', () => {
        expect(
            resolvePasskeyErrorMessage(null, null, identityTranslate),
        ).toBeNull();
    });

    it('preserves localized server validation messages for non-419 ServerError', () => {
        const error = new ServerError(
            '無法辨識此 Passkey，它可能已從您的帳號中移除。',
            422,
        );

        expect(
            resolvePasskeyErrorMessage(error, error.message, identityTranslate),
        ).toBe('無法辨識此 Passkey，它可能已從您的帳號中移除。');
    });

    it('returns localized session expired message for 419 ServerError', () => {
        const error = new ServerError('CSRF token mismatch.', 419);

        expect(
            resolvePasskeyErrorMessage(error, error.message, identityTranslate),
        ).toBe('auth.passkey_errors.session_expired');
    });

    it('falls back to unknown translation for generic status ServerError messages', () => {
        const error = new ServerError('Request failed with status 500', 500);

        expect(
            resolvePasskeyErrorMessage(error, error.message, identityTranslate),
        ).toBe('auth.passkey_errors.unknown');
    });

    it('maps client-side PasskeyError subclasses to localized translation keys', () => {
        expect(
            resolvePasskeyErrorMessage(
                new UserCancelledError(),
                'The passkey operation was cancelled.',
                identityTranslate,
            ),
        ).toBe('auth.passkey_errors.cancelled');

        expect(
            resolvePasskeyErrorMessage(
                new PasskeyExistsError(),
                'This device is already registered as a passkey.',
                identityTranslate,
            ),
        ).toBe('auth.passkey_errors.already_registered');

        expect(
            resolvePasskeyErrorMessage(
                new NotSupportedError(),
                'Passkeys are not supported in this browser.',
                identityTranslate,
            ),
        ).toBe('auth.passkey_errors.not_supported');

        expect(
            resolvePasskeyErrorMessage(
                new InvalidDomainError('example.test'),
                "Passkeys can't be used on example.test.",
                identityTranslate,
            ),
        ).toBe('auth.passkey_errors.invalid_domain');

        expect(
            resolvePasskeyErrorMessage(
                new UnexpectedResponseError('/dashboard', true),
                'The passkey request was redirected.',
                identityTranslate,
            ),
        ).toBe('auth.passkey_errors.unexpected_response');

        expect(
            resolvePasskeyErrorMessage(
                new PasskeyError('Unhandled failure'),
                'Unhandled failure',
                identityTranslate,
            ),
        ).toBe('auth.passkey_errors.unknown');
    });
});
