import { useSeoMeta } from '#imports';
import { useI18n } from 'vue-i18n';

export interface FaqSeoSource {
    title: () => string;
    description: () => string;
    type?: 'website' | 'article';
}

export function useFaqSeo(source: FaqSeoSource): void {
    const { locale } = useI18n();

    useSeoMeta({
        title: source.title,
        description: source.description,
        ogTitle: source.title,
        ogDescription: source.description,
        ogType: source.type ?? 'website',
        ogLocale: () => locale.value.replace('-', '_'),
        twitterCard: 'summary',
        twitterTitle: source.title,
        twitterDescription: source.description,
    });
}
