import { configureAuthSession, createBrowserAuthStorage, LOGIN_PATH } from '@saas/ui';

export default defineNuxtPlugin(() => {
    const config = useRuntimeConfig();
    const apiBaseUrl = String(config.public.sanctum.baseUrl);
    const router = useRouter();

    configureAuthSession({
        apiBaseUrl,
        storage: createBrowserAuthStorage(window.localStorage),
        onSessionExpired: () => {
            if (router.currentRoute.value.path === LOGIN_PATH) {
                return;
            }

            void navigateTo(LOGIN_PATH);
        },
    });
});
