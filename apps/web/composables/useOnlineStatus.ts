import { onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Reactive `navigator.onLine`. It is only a hint (a captive portal still reports online), so callers also handle
 * network failures of the actual requests.
 */
export function useOnlineStatus() {
    const isOnline = ref(typeof navigator === 'undefined' ? true : navigator.onLine);

    function update(): void {
        isOnline.value = navigator.onLine;
    }

    onMounted(() => {
        update();
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
    });

    onBeforeUnmount(() => {
        window.removeEventListener('online', update);
        window.removeEventListener('offline', update);
    });

    return { isOnline };
}
