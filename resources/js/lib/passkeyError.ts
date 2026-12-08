import {
    InvalidDomainError,
    NotSupportedError,
    PasskeyExistsError,
    ServerError,
    UnexpectedResponseError,
    UserCancelledError,
    type PasskeyError,
} from '@laravel/passkeys';
import { t } from '@/lib/i18n';

type Translator = typeof t;

const GENERIC_SERVER_ERROR_PATTERN = /^Request failed with status \d+$/;

const PASSKEY_ERROR_KEY_MAP: ReadonlyArray<
    readonly [abstract new (...args: never[]) => PasskeyError, string]
> = [
    [UserCancelledError, 'auth.passkey_errors.cancelled'],
    [PasskeyExistsError, 'auth.passkey_errors.already_registered'],
    [NotSupportedError, 'auth.passkey_errors.not_supported'],
    [InvalidDomainError, 'auth.passkey_errors.invalid_domain'],
    [UnexpectedResponseError, 'auth.passkey_errors.unexpected_response'],
];

/**
 * Resolve a localized user-facing error message from a passkey ceremony error.
 */
export function resolvePasskeyErrorMessage(
    errorInstance: PasskeyError | null,
    fallbackError: string | null,
    translate: Translator = t,
): string | null {
    if (!errorInstance && !fallbackError) {
        return null;
    }

    if (errorInstance instanceof ServerError) {
        if (errorInstance.status === 419) {
            return translate('auth.passkey_errors.session_expired');
        }

        if (
            errorInstance.message.trim() !== '' &&
            !GENERIC_SERVER_ERROR_PATTERN.test(errorInstance.message)
        ) {
            return errorInstance.message;
        }

        return translate('auth.passkey_errors.unknown');
    }

    for (const [ErrorClass, translationKey] of PASSKEY_ERROR_KEY_MAP) {
        if (errorInstance instanceof ErrorClass) {
            return translate(translationKey);
        }
    }

    return translate('auth.passkey_errors.unknown');
}
