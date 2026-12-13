import { registerServiceWorker } from '../utils/registerServiceWorker';

export default defineNuxtPlugin(() => {
    if (typeof window === 'undefined') {
        return;
    }

    window.addEventListener('load', () => {
        void registerServiceWorker(navigator, import.meta.dev === true);
    });
});
