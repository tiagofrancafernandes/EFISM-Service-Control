import tailwindcss from '@tailwindcss/vite';

export default defineNuxtConfig({
    compatibilityDate: '2025-07-15',
    devtools: { enabled: true },
    modules: ['@nuxtjs/i18n', 'nuxt-auth-sanctum', '@nuxt/icon'],
    ssr: false,
    devServer: {
        port: 1805,
    },
    sanctum: {
        baseUrl: process.env.NUXT_PUBLIC_SANCTUM_BASE_URL || 'http://localhost:1800',
        origin: process.env.NUXT_PUBLIC_APP_URL || 'http://localhost:1805',
        userStateKey: 'sanctum.user.faq',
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
    css: ['~/assets/css/main.css'],
    vite: {
        plugins: [tailwindcss()],
        vue: {
            template: {
                compilerOptions: {
                    isCustomElement: (tag: string) => tag === 'iconify-icon',
                },
            },
        },
        server: {
            allowedHosts: true,
            proxy: {
                '/__open-in-editor': {
                    target: [
                        process.env.OPEN_IN_EDITOR_URL || 'http://host.docker.internal:3333',
                        `?project_root=${encodeURIComponent(process.cwd())}&editor=${process.env.LAUNCH_EDITOR || 'code'}&dry_run=0`,
                    ].join(''),
                    changeOrigin: true,
                },
            },
            fs: {
                strict: false,
            },
        },
    },
    runtimeConfig: {
        public: {
            apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:1800/api',
            // Optional: when empty the tenant is resolved by the API from the request host (registered domain).
            tenantId: process.env.NUXT_PUBLIC_TENANT_ID || '',
            // Customer portal (apps/web) used by the "open a ticket" links.
            webUrl: process.env.NUXT_PUBLIC_WEB_URL || '',
        },
    },
    i18n: {
        strategy: 'no_prefix',
        defaultLocale: 'pt-BR',
        detectBrowserLanguage: false,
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
