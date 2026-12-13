export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface HttpRequestOptions {
    body?: unknown;
    query?: Record<string, string | number | boolean | Array<string | number> | undefined>;
    /** When false, the bearer token is not sent and 401 does not trigger the unauthorized handler. */
    authenticated?: boolean;
    /** `blob` returns the raw body of a successful response (e.g. a PDF); errors are still parsed as JSON/text. */
    responseType?: 'json' | 'blob';
}

export interface HttpClientOptions {
    baseUrl: string;
    getToken: () => string | null;
    getTenantId: () => string | null;
    onUnauthorized: () => void;
    onSubscriptionReadOnly: () => void;
    onSubscriptionWarning: (message: string) => void;
    fetchImpl?: typeof fetch;
}

export class HttpError extends Error {
    readonly status: number;
    readonly code: string | null;
    readonly data: unknown;

    constructor(status: number, message: string, code: string | null, data: unknown) {
        super(message);
        this.name = 'HttpError';
        this.status = status;
        this.code = code;
        this.data = data;
    }
}

export interface HttpClient {
    request<T>(method: HttpMethod, path: string, options?: HttpRequestOptions): Promise<T>;
    get<T>(path: string, options?: HttpRequestOptions): Promise<T>;
    post<T>(path: string, body?: unknown, options?: HttpRequestOptions): Promise<T>;
    put<T>(path: string, body?: unknown, options?: HttpRequestOptions): Promise<T>;
    patch<T>(path: string, body?: unknown, options?: HttpRequestOptions): Promise<T>;
    delete<T>(path: string, options?: HttpRequestOptions): Promise<T>;
}

const SUBSCRIPTION_READ_ONLY_CODE = 'SUBSCRIPTION_READ_ONLY';
const SUBSCRIPTION_WARNING_HEADER = 'x-subscription-warning';

function buildUrl(baseUrl: string, path: string, query?: HttpRequestOptions['query']): string {
    const normalizedBase = baseUrl.replace(/\/+$/, '');
    const normalizedPath = path.startsWith('/') ? path : `/${path}`;
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(query ?? {})) {
        if (value === undefined) {
            continue;
        }

        if (Array.isArray(value)) {
            if (value.length > 0) {
                params.set(key, value.join(','));
            }

            continue;
        }

        params.set(key, String(value));
    }

    const queryString = params.toString();

    if (queryString.length === 0) {
        return `${normalizedBase}${normalizedPath}`;
    }

    return `${normalizedBase}${normalizedPath}?${queryString}`;
}

async function parseBody(response: Response): Promise<unknown> {
    const text = await response.text();

    if (text.length === 0) {
        return null;
    }

    try {
        return JSON.parse(text);
    } catch {
        return text;
    }
}

function extractField(data: unknown, field: 'message' | 'error'): string | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    const value = (data as Record<string, unknown>)[field];

    if (typeof value !== 'string') {
        return null;
    }

    return value;
}

/**
 * Single HTTP client for the front-end apps (native fetch).
 * Interceptors: 401 -> onUnauthorized, 403 SUBSCRIPTION_READ_ONLY -> onSubscriptionReadOnly,
 * X-Subscription-Warning header -> onSubscriptionWarning.
 */
export function createHttpClient(options: HttpClientOptions): HttpClient {
    const fetchImpl = options.fetchImpl ?? ((...args: Parameters<typeof fetch>) => fetch(...args));

    async function request<T>(method: HttpMethod, path: string, requestOptions: HttpRequestOptions = {}): Promise<T> {
        const isAuthenticated = requestOptions.authenticated !== false;
        const headers: Record<string, string> = { Accept: 'application/json' };
        const token = options.getToken();
        const tenantId = options.getTenantId();

        if (isAuthenticated && token) {
            headers.Authorization = `Bearer ${token}`;
        }

        if (tenantId) {
            headers['X-Tenant-ID'] = tenantId;
        }

        const init: RequestInit = { method, headers };

        if (requestOptions.body instanceof FormData) {
            // The browser sets the multipart Content-Type (with boundary) itself.
            init.body = requestOptions.body;
        }

        if (requestOptions.body !== undefined && !(requestOptions.body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(requestOptions.body);
        }

        const response = await fetchImpl(buildUrl(options.baseUrl, path, requestOptions.query), init);
        const warning = response.headers.get(SUBSCRIPTION_WARNING_HEADER);

        if (warning) {
            options.onSubscriptionWarning(warning);
        }

        if (response.ok && requestOptions.responseType === 'blob') {
            return (await response.blob()) as T;
        }

        const data = await parseBody(response);

        if (response.ok) {
            return data as T;
        }

        const code = extractField(data, 'error');
        const message = extractField(data, 'message') ?? `Request failed with status ${response.status}`;

        if (response.status === 401 && isAuthenticated) {
            options.onUnauthorized();
        }

        if (response.status === 403 && code === SUBSCRIPTION_READ_ONLY_CODE) {
            options.onSubscriptionReadOnly();
        }

        throw new HttpError(response.status, message, code, data);
    }

    return {
        request,
        get: (path, requestOptions) => request('GET', path, requestOptions),
        post: (path, body, requestOptions) => request('POST', path, { ...requestOptions, body }),
        put: (path, body, requestOptions) => request('PUT', path, { ...requestOptions, body }),
        patch: (path, body, requestOptions) => request('PATCH', path, { ...requestOptions, body }),
        delete: (path, requestOptions) => request('DELETE', path, requestOptions),
    };
}
