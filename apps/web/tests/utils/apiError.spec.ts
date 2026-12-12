import { describe, expect, it } from 'vitest';
import { HttpError } from '@saas/ui';
import { mapApiError } from '../../utils/apiError';

describe('mapApiError', () => {
    it('maps the HTTP statuses used by the API to a kind and an i18n key', () => {
        expect(mapApiError(new HttpError(401, 'x', null, null))).toMatchObject({
            kind: 'unauthorized',
            messageKey: 'errors.unauthorized',
        });
        expect(mapApiError(new HttpError(403, 'x', null, null)).kind).toBe('forbidden');
        expect(mapApiError(new HttpError(404, 'x', null, null)).kind).toBe('notFound');
        expect(mapApiError(new HttpError(409, 'x', null, null)).kind).toBe('conflict');
        expect(mapApiError(new HttpError(500, 'x', null, null)).kind).toBe('unknown');
    });

    it('distinguishes the read-only subscription 403 from a permission 403', () => {
        expect(mapApiError(new HttpError(403, 'x', 'SUBSCRIPTION_READ_ONLY', null)).kind).toBe('readOnly');
        expect(mapApiError(new HttpError(403, 'x', 'FORBIDDEN', null)).kind).toBe('forbidden');
    });

    it('extracts the first message per field from a 422 payload', () => {
        const mapped = mapApiError(
            new HttpError(422, 'Invalid', null, {
                message: 'Invalid',
                errors: { content: ['Too short', 'Other'], channel: ['Bad channel'] },
            })
        );

        expect(mapped.kind).toBe('validation');
        expect(mapped.fieldErrors).toEqual({ content: 'Too short', channel: 'Bad channel' });
        expect(mapped.serverMessage).toBe('Too short');
    });

    it('survives a 422 without a parseable errors object', () => {
        expect(mapApiError(new HttpError(422, 'x', null, 'oops')).fieldErrors).toEqual({});
        expect(mapApiError(new HttpError(422, 'x', null, { errors: 'nope' })).serverMessage).toBeNull();
    });

    it('maps network failures (fetch TypeError) and unknown values', () => {
        expect(mapApiError(new TypeError('Failed to fetch')).kind).toBe('network');
        expect(mapApiError('boom').kind).toBe('unknown');
    });
});
