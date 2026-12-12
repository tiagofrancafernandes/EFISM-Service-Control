import tailwindcss from '@tailwindcss/vite';

export default defineNuxtConfig({
    compatibilityDate: '2025-07-15',
    devtools: { enabled: true },
    modules: ['nuxt-auth-sanctum', '@nuxt/icon'],
    devServer: {
        port: 1804,
    },
    sanctum: {
        baseUrl: process.env.NUXT_PUBLIC_SANCTUM_BASE_URL || 'http://localhost:1800',
        origin: process.env.NUXT_PUBLIC_APP_URL || 'http://localhost:1804',
        userStateKey: 'sanctum.user.mobile',
        globalMiddleware: {
            enabled: true,
        },
        redirect: {
            onAuthOnly: '/login',
            onGuestOnly: '/',
        },
        endpoints: {
            csrf: '/sanctum/csrf-cookie',
            login: '/api/mobile/login',
            logout: '/api/mobile/logout',
            user: '/api/mobile/me',
        },
        csrf: {
            cookie: 'XSRF-TOKEN',
            header: 'X-XSRF-TOKEN',
        },
    },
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
    runtimeConfig: {
        public: {
            apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:1800/api',
        },
    },
});
