<script setup>
/**
 * Компонент элегантной кнопки в стиле "Start"
 * Использует шрифт Brygada 1918 и внутренние тени для создания эффекта обводки
 */
import { computed } from "vue";
import { useTranslations } from "@/composables/useTranslations";

const { __ } = useTranslations();

const props = defineProps({
    label: {
        type: String,
        default: null,
    },
});

const effectiveLabel = computed(() => props.label ?? __("welcome.start"));

const emit = defineEmits(["click"]);

const handleClick = (event) => {
    emit("click", event);
};
</script>

<template>
    <button class="start-button" @click="handleClick">
        <span class="label">{{ effectiveLabel }}</span>
    </button>
</template>
