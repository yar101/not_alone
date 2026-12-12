<script setup>
import { computed, useAttrs, useId } from 'vue';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    modelValue: {
        type: [String, Number, Boolean],
        default: '',
    },
    options: {
        type: Array,
        default: () => [], // [{ value: '...', label: '...' }]
    },
    label: {
        type: String,
        default: '',
    },
    hint: {
        type: String,
        default: '',
    },
    required: {
        type: Boolean,
        default: false,
    },
    placeholder: {
        type: String,
        default: 'Выберите вариант...',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'md', // sm | md
    },
    id: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue', 'change']);

const attrs = useAttrs();
const fallbackId = useId();
const selectId = computed(() => props.id || `admin-select-${fallbackId}`);
const hintId = computed(() => (props.hint ? `${selectId.value}-hint` : null));
const errorId = computed(() => (props.error ? `${selectId.value}-error` : null));
const describedBy = computed(() => [hintId.value, errorId.value].filter(Boolean).join(' ') || undefined);

const rootClass = computed(() => attrs.class);
const selectAttrs = computed(() => {
    const { class: _c, ...rest } = attrs;
    return rest;
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'py-1.5 pl-2.5 pr-8 text-xs rounded-lg';
        case 'md':
        default:
            return 'py-2 pl-3.5 pr-10 text-sm rounded-lg';
    }
});
</script>

<template>
    <div class="w-full" :class="rootClass">
        <label
            v-if="label"
            :for="selectId"
            class="block text-xs font-semibold text-zinc-200 mb-1"
        >
            {{ label }}
            <span v-if="required && !label.includes('*')" class="text-rose-400" aria-hidden="true">*</span>
        </label>

        <p v-if="hint" :id="hintId" class="text-[11px] text-zinc-400 mb-1.5 leading-snug">
            {{ hint }}
        </p>

        <div class="relative w-full">
            <select
                v-bind="selectAttrs"
                :id="selectId"
                :value="modelValue"
                :disabled="disabled"
                :required="required"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="describedBy"
                class="block w-full bg-admin-card border border-admin-subtle text-admin-main transition-colors duration-150 focus:outline-none focus:ring-1 appearance-none cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                :class="[
                    sizeClasses,
                    error
                        ? 'border-rose-500 focus:border-rose-500 focus:ring-rose-500/30'
                        : 'hover:border-admin-theme focus:border-admin-primary focus:ring-admin-primary/30'
                ]"
                @change="emit('update:modelValue', $event.target.value); emit('change', $event.target.value)"
            >
                <option v-if="placeholder" value="" disabled selected class="bg-admin-card text-admin-muted">
                    {{ placeholder }}
                </option>
                <option
                    v-for="opt in options"
                    :key="opt.value"
                    :value="opt.value"
                    class="bg-admin-card text-admin-main py-1"
                >
                    {{ opt.label }}
                </option>
                <slot />
            </select>

            <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3 text-admin-muted">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </div>
        </div>

        <p v-if="error" :id="errorId" class="mt-1 text-xs text-rose-400 font-medium">
            {{ error }}
        </p>
    </div>
</template>
