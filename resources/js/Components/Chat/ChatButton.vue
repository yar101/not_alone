<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useTranslations } from '@/composables/useTranslations';

const props = defineProps({
    active: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
});
const emit = defineEmits(['click']);
const page = usePage();
const { __ } = useTranslations();
const unreadMessages = computed(() => page.props.has_unread_messages ?? false);
</script>

<template>
    <button class="chat-btn" :class="{ 'chat-btn--active': active }" @click="emit('click')" :title="__('chat.title')">
        <span v-if="loading" class="chat-btn__spinner" aria-hidden="true"></span>
        <svg v-else width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
            stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
        </svg>
        <span v-if="unreadMessages && !loading" class="chat-btn__badge"></span>
    </button>
</template>

<style scoped>
.chat-btn {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 8px;
    background: transparent;
    border: 1px solid transparent;
    cursor: pointer;
    color: rgba(255, 255, 255, 0.45);
    transition: color 0.15s, background 0.15s, border-color 0.15s;
}

@media (hover: hover) {
    .chat-btn:hover {
        background: rgba(255, 255, 255, 0.06);
        border-color: rgba(255, 255, 255, 0.1);
        color: rgba(255, 255, 255, 0.8);
    }
}

.chat-btn--active {
    background: rgba(255, 178, 239, 0.1);
    border-color: rgba(255, 178, 239, 0.3);
    color: var(--color-base-1);
}

@media (max-width: 768px) {
    .chat-btn {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: rgba(255, 255, 255, 0.05);
        border-color: rgba(255, 255, 255, 0.08);
        color: rgba(255, 255, 255, 0.55);
    }

    .chat-btn--active {
        background: rgba(255, 178, 239, 0.12);
        border-color: rgba(255, 178, 239, 0.28);
        color: var(--color-base-1);
    }
}

.chat-btn__spinner {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.2);
    border-top-color: currentColor;
    animation: chat-btn-spin 0.65s linear infinite;
}

@keyframes chat-btn-spin {
    to {
        transform: rotate(360deg);
    }
}

.chat-btn__badge {
    position: absolute;
    top: 2px;
    right: 2px;
    width: 8px;
    height: 8px;
    background: #ff4757;
    border: 1px solid var(--color-base-1);
    border-radius: 50%;

    box-shadow: 0 0 5px rgba(255, 71, 87, 0.4);
    pointer-events: none;
    z-index: 10;
}

@media (max-width: 768px) {
    .chat-btn__badge {
        top: 1px;
        right: 1px;
        width: 10px;
        height: 10px;
    }
}
</style>
