export interface FaqCategory {
    id: number;
    name: string;
    articles_count: number;
}

export interface FaqArticle {
    id: number;
    title: string;
    slug: string;
    summary: string | null;
    content: string;
    category_id: number | null;
    category?: { id: number; name: string } | null;
    tags?: string[];
    published_at: string | null;
    updated_at: string | null;
    views_count: number;
}

export interface FaqPaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

export interface FaqArticlePage {
    data: FaqArticle[];
    meta?: FaqPaginationMeta;
}

export interface FaqArticleFilters {
    search?: string;
    categoryId?: number;
    tag?: string;
    perPage?: number;
    page?: number;
}

export type FaqErrorKind = 'tenantNotFound' | 'notFound' | 'validation' | 'server' | 'network';

export class FaqApiError extends Error {
    readonly kind: FaqErrorKind;
    readonly status: number;
    readonly fieldErrors: Record<string, string[]>;

    constructor(kind: FaqErrorKind, status: number, message: string, fieldErrors: Record<string, string[]> = {}) {
        super(message);
        this.name = 'FaqApiError';
        this.kind = kind;
        this.status = status;
        this.fieldErrors = fieldErrors;
    }
}
