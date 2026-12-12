export interface FaqPublicConfig {
    apiBase?: string;
    tenantId?: string;
    webUrl?: string;
}

export interface FaqLinks {
    /** Customer portal URL, or null when the variable is missing or invalid (links are then hidden). */
    portal: string | null;
}

export function normalizeHttpUrl(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }

    const trimmed = value.trim();

    if (!/^https?:\/\/[^\s]+$/i.test(trimmed)) {
        return null;
    }

    return trimmed.replace(/\/+$/, '');
}

export function buildFaqLinks(config: FaqPublicConfig | undefined | null): FaqLinks {
    const web = normalizeHttpUrl(config?.webUrl);

    if (web === null) {
        return { portal: null };
    }

    return { portal: `${web}/portal` };
}

/**
 * The API base falls back to the same-origin `/api` path when the variable is missing or empty.
 */
export function resolveApiBase(config: FaqPublicConfig | undefined | null): string {
    const raw = config?.apiBase;

    if (typeof raw !== 'string' || raw.trim() === '') {
        return '/api';
    }

    return raw.trim().replace(/\/+$/, '');
}

/**
 * Returns the configured tenant identifier, or null so that the API resolves the tenant from the request host.
 */
export function resolveTenantId(config: FaqPublicConfig | undefined | null): string | null {
    const raw = config?.tenantId;

    if (typeof raw !== 'string' || raw.trim() === '') {
        return null;
    }

    return raw.trim();
}
