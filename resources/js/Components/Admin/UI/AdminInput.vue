<script setup>
import { computed, useAttrs, useId } from 'vue';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    modelValue: {
        type: [String, Number],
        default: '',
    },
    type: {
        type: String,
        default: 'text',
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
        default: '',
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    readonly: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    size: {
        type: String,
        default: 'md', // sm | md | lg
    },
    id: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['update:modelValue', 'change', 'blur', 'focus']);

const attrs = useAttrs();
const fallbackId = useId();
const inputId = computed(() => props.id || `admin-input-${fallbackId}`);
const hintId = computed(() => (props.hint ? `${inputId.value}-hint` : null));
const errorId = computed(() => (props.error ? `${inputId.value}-error` : null));
const describedBy = computed(() => [hintId.value, errorId.value].filter(Boolean).join(' ') || undefined);

const rootClass = computed(() => attrs.class);
const inputAttrs = computed(() => {
    const { class: _c, ...rest } = attrs;
    return rest;
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'sm':
            return 'px-2.5 py-1.5 text-xs rounded-lg';
        case 'lg':
            return 'px-4 py-2.5 text-base rounded-xl';
        case 'md':
        default:
            return 'px-3.5 py-2 text-sm rounded-lg';
    }
});
</script>

<template>
    <div class="w-full" :class="rootClass">
        <label
            v-if="label"
            :for="inputId"
            class="block text-xs font-semibold text-zinc-200 mb-1"
        >
            {{ label }}
            <span v-if="required && !label.includes('*')" class="text-rose-400" aria-hidden="true">*</span>
        </label>

        <p v-if="hint" :id="hintId" class="text-[11px] text-zinc-400 mb-1.5 leading-snug">
            {{ hint }}
        </p>

        <div class="relative w-full">
            <div v-if="$slots.prefix" class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-admin-muted">
                <slot name="prefix" />
            </div>

            <input
                v-bind="inputAttrs"
                :id="inputId"
                :type="type"
                :value="modelValue"
                :placeholder="placeholder"
                :disabled="disabled"
                :readonly="readonly"
                :required="required"
                :aria-invalid="error ? 'true' : undefined"
                :aria-describedby="describedBy"
                class="block w-full bg-admin-card border border-admin-subtle text-admin-main placeholder-admin-muted transition-colors duration-150 focus:outline-none focus:ring-1 disabled:opacity-50 disabled:cursor-not-allowed"
                :class="[
                    sizeClasses,
                    $slots.prefix ? 'pl-9' : '',
                    $slots.suffix ? 'pr-9' : '',
                    error
                        ? 'border-rose-500 focus:border-rose-500 focus:ring-rose-500/30'
                        : 'hover:border-admin-theme focus:border-admin-primary focus:ring-admin-primary/30'
                ]"
                @input="emit('update:modelValue', $event.target.value)"
                @change="emit('change', $event)"
                @blur="emit('blur', $event)"
                @focus="emit('focus', $event)"
            />

            <div v-if="$slots.suffix" class="absolute inset-y-0 right-0 pr-3 flex items-center text-admin-muted">
                <slot name="suffix" />
            </div>
        </div>

        <p v-if="error" :id="errorId" class="mt-1 text-xs text-rose-400 font-medium">
            {{ error }}
        </p>
    </div>
</template>
