<script setup>
import { computed } from 'vue';
import CoinIcon from '@/Components/Common/CoinIcon.vue';

const props = defineProps({
    count: {
        type: Number,
        default: 1,
    },
    color: {
        type: String,
        default: 'blue',
        validator: (v) => ['blue', 'pink'].includes(v),
    },
    size: {
        type: [String, Number],
        default: 'md',
    },
});

const safeCount = computed(() => Math.max(1, Math.floor(Number(props.count) || 1)));

const stepPx = computed(() => {
    const n = safeCount.value;
    if (n <= 2) return 10;
    if (n === 3) return 9;
    return 8;
});

const baseCoinPx = computed(() => {
    if (typeof props.size === 'number') {
        return Math.round(props.size * 1.5);
    }
    const map = { xs: 18, sm: 21, md: 24, lg: 30, xl: 36 };
    return map[props.size] || 24;
});

const containerStyle = computed(() => ({
    width: `${baseCoinPx.value + (safeCount.value - 1) * stepPx.value}px`,
    height: `${baseCoinPx.value + Math.min(4, safeCount.value - 1)}px`,
}));

const getCoinStyle = (index) => {
    const n = safeCount.value;
    if (n === 1) return {};

    const distFromFront = (n - 1) - index;
    return {
        position: 'absolute',
        left: `${index * stepPx.value}px`,
        top: `${Math.min(4, distFromFront)}px`,
        zIndex: index + 1,
        opacity: distFromFront === 0 ? 1 : Number((1 - distFromFront * 0.09).toFixed(2)),
        transform: distFromFront === 0 ? undefined : `scale(${(1 - distFromFront * 0.06).toFixed(2)})`,
        filter: index > 0 ? 'drop-shadow(-2px 2px 3px rgba(0, 0, 0, 0.45))' : undefined,
    };
};
</script>

<template>
    <div class="coin-stack" :style="containerStyle">
        <CoinIcon
            v-for="i in safeCount"
            :key="i"
            :color="color"
            :size="size"
            :style="getCoinStyle(i - 1)"
        />
    </div>
</template>

<style scoped>
.coin-stack {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
</style>
