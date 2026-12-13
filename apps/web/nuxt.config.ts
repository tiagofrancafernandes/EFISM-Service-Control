import tailwindcss from '@tailwindcss/vite';

// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
    compatibilityDate: '2025-07-15',
    devtools: { enabled: true },
    ssr: false,
    modules: ['@nuxtjs/i18n', 'nuxt-auth-sanctum', '@nuxt/icon', '@saas/config/nuxt/devtools-open-in-editor'],
    css: ['~/assets/css/main.css'],
    app: {
        head: {
            meta: [
                { name: 'viewport', content: 'width=device-width, initial-scale=1, viewport-fit=cover' },
                { name: 'theme-color', content: '#2563eb' },
                { name: 'mobile-web-app-capable', content: 'yes' },
                { name: 'apple-mobile-web-app-capable', content: 'yes' },
                { name: 'apple-mobile-web-app-title', content: 'EFISM' },
            ],
            link: [
                { rel: 'manifest', href: '/manifest.webmanifest' },
                { rel: 'apple-touch-icon', href: '/icons/apple-touch-icon.png' },
            ],
        },
    },
    vite: {
        plugins: [tailwindcss()],
        server: {
            allowedHosts: true,
            fs: {
                strict: false,
            },
        },
    },
    devServer: {
        port: 1803,
    },
    sanctum: {
        baseUrl: process.env.NUXT_PUBLIC_SANCTUM_BASE_URL || 'http://localhost:1800',
        origin: process.env.NUXT_PUBLIC_APP_URL || 'http://localhost:1803',
        userStateKey: 'sanctum.user.web',
        globalMiddleware: {
            enabled: false,
        },
        redirect: {
            onAuthOnly: '/login',
            onGuestOnly: '/',
        },
        endpoints: {
            csrf: '/sanctum/csrf-cookie',
            login: '/api/login',
            logout: '/api/logout',
            user: '/api/user',
        },
        csrf: {
            cookie: 'XSRF-TOKEN',
            header: 'X-XSRF-TOKEN',
        },
    },
    i18n: {
        strategy: 'no_prefix',
        defaultLocale: 'en',
        lazy: true,
        langDir: 'locales',
        locales: [
            {
                code: 'pt-BR',
                name: 'Português (BR)',
                file: 'pt-BR.json',
            },
            {
                code: 'en',
                name: 'English (US)',
                file: 'en.json',
            },
        ],
    },
});
