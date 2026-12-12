import { HttpError } from '@saas/ui';

export type ApiErrorKind =
    'unauthorized' | 'forbidden' | 'readOnly' | 'notFound' | 'validation' | 'conflict' | 'network' | 'unknown';

export interface MappedApiError {
    kind: ApiErrorKind;
    /** i18n key with a user friendly message. */
    messageKey: string;
    /** First validation message per field (422). */
    fieldErrors: Record<string, string>;
    /** First validation message of the response, when there is one. */
    serverMessage: string | null;
}

const READ_ONLY_CODE = 'SUBSCRIPTION_READ_ONLY';

function extractFieldErrors(data: unknown): Record<string, string> {
    if (typeof data !== 'object' || data === null) {
        return {};
    }

    const errors = (data as Record<string, unknown>).errors;

    if (typeof errors !== 'object' || errors === null) {
        return {};
    }

    const result: Record<string, string> = {};

    for (const [field, messages] of Object.entries(errors)) {
        if (Array.isArray(messages) && typeof messages[0] === 'string') {
            result[field] = messages[0];
        }
    }

    return result;
}

function build(kind: ApiErrorKind, error: HttpError | null): MappedApiError {
    const fieldErrors = error === null ? {} : extractFieldErrors(error.data);
    const firstField = Object.values(fieldErrors)[0] ?? null;

    return {
        kind,
        messageKey: `errors.${kind}`,
        fieldErrors,
        serverMessage: firstField,
    };
}

/**
 * Maps any thrown value to a UI friendly shape (401/403/404/409/422, read-only subscription, network).
 */
export function mapApiError(error: unknown): MappedApiError {
    if (!(error instanceof HttpError)) {
        if (error instanceof TypeError) {
            return build('network', null);
        }

        return build('unknown', null);
    }

    if (error.status === 401) {
        return build('unauthorized', error);
    }

    if (error.status === 403 && error.code === READ_ONLY_CODE) {
        return build('readOnly', error);
    }

    if (error.status === 403) {
        return build('forbidden', error);
    }

    if (error.status === 404) {
        return build('notFound', error);
    }

    if (error.status === 409) {
        return build('conflict', error);
    }

    if (error.status === 422) {
        return build('validation', error);
    }

    return build('unknown', error);
}
