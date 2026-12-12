export interface PublicAppConfig {
    webUrl?: string;
    faqUrl?: string;
    adminUrl?: string;
    mobileUrl?: string;
    apiUrl?: string;
}

export interface AppLinks {
    web: string;
    portal: string;
    faq: string;
    admin: string;
    mobile: string;
    api: string;
    login: string;
    register: string;
}

export const DEFAULT_APP_URLS = {
    web: 'http://localhost:1803',
    faq: 'http://localhost:1805',
    admin: 'http://localhost:1802',
    mobile: 'http://localhost:1804',
    api: 'http://localhost:1800',
} as const;

export function normalizeUrl(value: unknown, fallback: string): string {
    if (typeof value !== 'string') {
        return fallback;
    }

    const trimmed = value.trim();

    if (trimmed === '') {
        return fallback;
    }

    if (!/^https?:\/\//i.test(trimmed)) {
        return fallback;
    }

    return trimmed.replace(/\/+$/, '');
}

export function buildAppLinks(config: PublicAppConfig | undefined | null): AppLinks {
    const source: PublicAppConfig = config ?? {};

    const web = normalizeUrl(source.webUrl, DEFAULT_APP_URLS.web);

    return {
        web,
        portal: `${web}/portal`,
        faq: normalizeUrl(source.faqUrl, DEFAULT_APP_URLS.faq),
        admin: normalizeUrl(source.adminUrl, DEFAULT_APP_URLS.admin),
        mobile: normalizeUrl(source.mobileUrl, DEFAULT_APP_URLS.mobile),
        api: normalizeUrl(source.apiUrl, DEFAULT_APP_URLS.api),
        login: `${web}/login`,
        register: `${web}/register`,
    };
}
