<script setup>
import { computed } from 'vue';
import CoinIcon from '@/Components/Common/CoinIcon.vue';
import { useTranslations } from '@/composables/useTranslations';
import { formatDisplayMoney } from '@/Utils/money';

const props = defineProps({
    min: {
        type: Number,
        default: 1,
    },
    max: {
        type: Number,
        default: null,
    },
    isLowRatingCapped: {
        type: Boolean,
        default: false,
    },
    threshold: {
        type: Number,
        default: 30,
    },
});

const { __ } = useTranslations();

const hasMin = computed(() => props.min !== null && props.min !== undefined && props.min > 1);
const hasMax = computed(() => props.max !== null && props.max !== undefined);
const visible = computed(() => hasMin.value || hasMax.value || props.isLowRatingCapped);
</script>

<template>
    <div v-if="visible" class="price-limit-hint">
        <span class="price-limit-hint__range inline-flex items-center gap-1">
            <template v-if="hasMin && hasMax">
                {{ __('common.price_limit_range', { min: formatDisplayMoney(min), max: formatDisplayMoney(max) }) }}
            </template>
            <template v-else-if="hasMin">
                {{ __('common.price_limit_min', { min: formatDisplayMoney(min) }) }}
            </template>
            <template v-else-if="hasMax">
                {{ __('common.price_limit_max', { max: formatDisplayMoney(max) }) }}
            </template>
            <CoinIcon color="blue" size="xs" />
        </span>
        <span v-if="isLowRatingCapped" class="price-limit-hint__low">
            {{ __('common.price_limit_low_rating', { threshold }) }}
        </span>
    </div>
</template>

<style scoped>
.price-limit-hint {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.35rem;
    font-size: 0.78rem;
    line-height: 1.3;
    color: rgba(255, 255, 255, 0.58);
    margin-top: 0.3rem;
}

.price-limit-hint__low {
    color: #fbbf24;
    font-size: 0.75rem;
}
</style>
