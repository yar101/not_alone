import { ref, watch, onBeforeUnmount, toValue } from 'vue';

/**
 * Delays showing a skeleton placeholder until loading has lasted at least `delayMs` (default 4000ms).
 * During the initial window, callers display a simple spinner loader.
 */
export function useDelayedSkeleton(isLoadingSource, delayMs = 4000) {
    const showSkeleton = ref(false);
    let timer = null;

    function clear() {
        if (timer !== null) {
            clearTimeout(timer);
            timer = null;
        }
    }

    watch(
        () => Boolean(toValue(isLoadingSource)),
        (loading) => {
            clear();
            showSkeleton.value = false;
            if (loading && typeof window !== 'undefined') {
                timer = setTimeout(() => {
                    if (toValue(isLoadingSource)) {
                        showSkeleton.value = true;
                    }
                }, delayMs);
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(clear);

    return showSkeleton;
}
