import tailwindcss from '@tailwindcss/vite';

// https://nuxt.com/docs/api/configuration/nuxt-config
export default defineNuxtConfig({
    compatibilityDate: '2025-07-15',
    devtools: { enabled: true },
    modules: ['@nuxtjs/i18n', 'nuxt-auth-sanctum', '@nuxt/icon'],
    css: ['~/assets/css/main.css'],
    vite: {
        plugins: [tailwindcss()],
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
    devServer: {
        port: 1802,
    },
    sanctum: {
        baseUrl: process.env.NUXT_PUBLIC_SANCTUM_BASE_URL || 'http://localhost:1800',
        origin: process.env.NUXT_PUBLIC_APP_URL || 'http://localhost:1802',
        userStateKey: 'sanctum.user.admin',
        globalMiddleware: {
            enabled: true,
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
