import { useI18n } from 'vue-i18n';
import { useSeoMeta } from '#imports';

export function useSiteSeo(): void {
    const { t, locale } = useI18n();

    useSeoMeta({
        title: () => t('seo.title'),
        description: () => t('seo.description'),
        ogTitle: () => t('seo.title'),
        ogDescription: () => t('seo.description'),
        ogType: 'website',
        ogLocale: () => locale.value.replace('-', '_'),
        twitterCard: 'summary_large_image',
        twitterTitle: () => t('seo.title'),
        twitterDescription: () => t('seo.description'),
    });
}
