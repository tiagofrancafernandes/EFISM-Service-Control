import { ref } from 'vue';
import type { PublicTicket } from '../types/api';
import { mapApiError, type MappedApiError } from '../utils/apiError';
import type { LookupPayload } from './usePortalApi';

export interface LookupApi {
    lookup(payload: LookupPayload): Promise<PublicTicket>;
}

export type LookupErrors = Partial<Record<'protocol' | 'email' | 'token', string>>;

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export function validateLookup(protocol: string, proof: 'email' | 'token', value: string): LookupErrors {
    const errors: LookupErrors = {};

    if (protocol.trim().length === 0) {
        errors.protocol = 'portal.validation.protocolRequired';
    }

    if (value.trim().length === 0) {
        errors[proof] = proof === 'email' ? 'validation.required' : 'portal.validation.tokenRequired';

        return errors;
    }

    if (proof === 'email' && !EMAIL_PATTERN.test(value.trim())) {
        errors.email = 'validation.email';
    }

    return errors;
}

/**
 * Protocol lookup: the protocol alone is never enough, the API also wants the registered e-mail or the secret token.
 * A wrong protocol and a wrong proof are indistinguishable on purpose (same 404).
 */
export function useProtocolLookup(api: LookupApi, initialEmail = '') {
    const protocol = ref('');
    const proof = ref<'email' | 'token'>('email');
    const email = ref(initialEmail);
    const token = ref('');
    const result = ref<PublicTicket | null>(null);
    const errors = ref<LookupErrors>({});
    const error = ref<MappedApiError | null>(null);
    const isLoading = ref(false);

    async function search(): Promise<boolean> {
        error.value = null;
        result.value = null;
        errors.value = validateLookup(protocol.value, proof.value, proof.value === 'email' ? email.value : token.value);

        if (Object.keys(errors.value).length > 0) {
            return false;
        }

        isLoading.value = true;

        try {
            const payload: LookupPayload = { protocol: protocol.value.trim() };

            if (proof.value === 'email') {
                payload.email = email.value.trim();
            }

            if (proof.value === 'token') {
                payload.token = token.value.trim();
            }

            result.value = await api.lookup(payload);

            return true;
        } catch (caught) {
            error.value = mapApiError(caught);

            return false;
        } finally {
            isLoading.value = false;
        }
    }

    return { protocol, proof, email, token, result, errors, error, isLoading, search };
}
