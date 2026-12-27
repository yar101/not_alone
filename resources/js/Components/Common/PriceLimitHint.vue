<script setup>
import { computed } from 'vue';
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
    onlyOnViolation: {
        type: Boolean,
        default: false,
    },
    violation: {
        type: String,
        default: null,
        validator: (v) => v === null || v === 'min' || v === 'max',
    },
});

const { __ } = useTranslations();

const hasMin = computed(() => props.min !== null && props.min !== undefined && props.min > 1);
const hasMax = computed(() => props.max !== null && props.max !== undefined);
const showMin = computed(() => {
    if (props.onlyOnViolation) {
        return props.violation === 'min' && props.min !== null && props.min !== undefined && props.min >= 1;
    }
    return hasMin.value;
});
const showMax = computed(() => {
    if (props.onlyOnViolation) {
        return props.violation === 'max' && hasMax.value;
    }
    return hasMax.value;
});
const showLowRating = computed(() => {
    if (props.onlyOnViolation) {
        return props.violation === 'max' && props.isLowRatingCapped;
    }
    return props.isLowRatingCapped;
});
const visible = computed(() => showMin.value || showMax.value || showLowRating.value);
</script>

<template>
    <div v-if="visible" class="price-limit-hint" :class="{ 'price-limit-hint--violation': onlyOnViolation && violation }">
        <span v-if="showMin || showMax" class="price-limit-hint__range inline-flex items-center gap-1">
            <template v-if="showMin && showMax">
                {{ __('common.price_limit_range', { min: formatDisplayMoney(min), max: formatDisplayMoney(max) }) }}
            </template>
            <template v-else-if="showMin">
                {{ __('common.price_limit_min', { min: formatDisplayMoney(min) }) }}
            </template>
            <template v-else-if="showMax">
                {{ __('common.price_limit_max', { max: formatDisplayMoney(max) }) }}
            </template>
            <span class="font-semibold">₽</span>
        </span>
        <span v-if="showLowRating" class="price-limit-hint__low">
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

.price-limit-hint--violation {
    color: #fbbf24;
}

.price-limit-hint__low {
    color: #fbbf24;
    font-size: 0.75rem;
}
</style>
