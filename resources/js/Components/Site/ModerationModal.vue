<script setup>
import { computed } from 'vue';
import SiteModal from '@/Components/Site/SiteModal.vue';
import { useTranslations } from '@/composables/useTranslations';

const { __ } = useTranslations();

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        default: '',
    },
    message: {
        type: String,
        default: '',
    },
    chatNote: {
        type: String,
        default: '',
    },
    showChatNote: {
        type: Boolean,
        default: true,
    },
    confirmText: {
        type: String,
        default: '',
    },
    tone: {
        type: String,
        default: 'pending',
        validator: (v) => ['pending', 'info', 'warning', 'danger', 'success'].includes(v),
    },
    maxWidth: {
        type: String,
        default: '460px',
    },
    closeable: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close']);

const resolvedTitle = computed(() => props.title || __('moderation.modal.title'));
const resolvedMessage = computed(() => props.message || __('moderation.modal.body'));
const resolvedChatNote = computed(() => props.chatNote || __('moderation.modal.chat_note'));
const resolvedConfirmText = computed(() => props.confirmText || __('common.got_it'));

const iconClass = computed(() => {
    switch (props.tone) {
        case 'success':
            return 'fa-solid fa-circle-check';
        case 'warning':
            return 'fa-solid fa-triangle-exclamation';
        case 'danger':
            return 'fa-solid fa-circle-xmark';
        case 'info':
            return 'fa-solid fa-circle-info';
        case 'pending':
        default:
            return 'fa-solid fa-shield-halved';
    }
});
</script>

<template>
    <SiteModal
        :show="show"
        variant="pink"
        :compact="true"
        :max-width="maxWidth"
        :closeable="closeable"
        :no-history="true"
        @close="emit('close')"
    >
        <div class="mod-modal" :class="'mod-modal--' + tone" role="status" aria-live="polite">
            <div class="mod-modal__icon" aria-hidden="true">
                <i :class="iconClass" />
            </div>

            <h3 class="mod-modal__title">{{ resolvedTitle }}</h3>

            <slot>
                <p class="mod-modal__text">{{ resolvedMessage }}</p>

                <div v-if="showChatNote" class="mod-modal__chat-note">
                    <i class="fa-regular fa-comments mod-modal__chat-icon" aria-hidden="true" />
                    <span>{{ resolvedChatNote }}</span>
                </div>
            </slot>

            <slot name="actions">
                <div class="mod-modal__actions">
                    <button type="button" class="mod-modal__btn" @click="emit('close')">
                        {{ resolvedConfirmText }}
                    </button>
                </div>
            </slot>
        </div>
    </SiteModal>
</template>

<style scoped>
.mod-modal {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.9rem;
    padding: 0.35rem 0.2rem 0.15rem;
}

.mod-modal__icon {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.45rem;
    border: 1px solid rgba(255, 178, 239, 0.38);
    background: rgba(255, 178, 239, 0.12);
    color: #ffb2ef;
    box-shadow: 0 0 28px rgba(255, 178, 239, 0.18);
}

.mod-modal--warning .mod-modal__icon {
    border-color: rgba(245, 158, 11, 0.45);
    background: rgba(245, 158, 11, 0.14);
    color: #fcd34d;
    box-shadow: 0 0 24px rgba(245, 158, 11, 0.16);
}

.mod-modal--danger .mod-modal__icon {
    border-color: rgba(244, 63, 94, 0.45);
    background: rgba(244, 63, 94, 0.14);
    color: #fda4af;
    box-shadow: 0 0 24px rgba(244, 63, 94, 0.16);
}

.mod-modal--success .mod-modal__icon {
    border-color: rgba(16, 185, 129, 0.45);
    background: rgba(16, 185, 129, 0.14);
    color: #6ee7b7;
    box-shadow: 0 0 24px rgba(16, 185, 129, 0.16);
}

.mod-modal--info .mod-modal__icon {
    border-color: rgba(100, 210, 255, 0.45);
    background: rgba(100, 210, 255, 0.14);
    color: #9be2ff;
    box-shadow: 0 0 24px rgba(100, 210, 255, 0.16);
}

.mod-modal__title {
    margin: 0;
    font-size: 1.15rem;
    font-weight: 700;
    line-height: 1.3;
    color: #fff;
}

.mod-modal__text {
    margin: 0;
    font-size: 0.92rem;
    line-height: 1.55;
    color: rgba(255, 255, 255, 0.78);
    max-width: 38ch;
}

.mod-modal__chat-note {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    width: 100%;
    padding: 0.75rem 0.9rem;
    border-radius: 10px;
    border: 1px solid rgba(100, 210, 255, 0.28);
    background: rgba(100, 210, 255, 0.08);
    color: rgba(215, 243, 255, 0.92);
    font-size: 0.84rem;
    line-height: 1.45;
    text-align: left;
}

.mod-modal__chat-icon {
    flex-shrink: 0;
    margin-top: 0.15rem;
    color: #64d2ff;
    font-size: 0.95rem;
}

.mod-modal__actions {
    width: 100%;
    display: flex;
    justify-content: center;
    margin-top: 0.25rem;
}

.mod-modal__btn {
    min-width: 160px;
    width: 100%;
    padding: 0.72rem 1.4rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 45%);
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--color-base-1), transparent 76%),
        color-mix(in srgb, var(--color-base-1), transparent 90%)
    );
    color: #fff;
    font-size: 0.92rem;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.18s ease;
}

.mod-modal__btn:hover {
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--color-base-1), transparent 64%),
        color-mix(in srgb, var(--color-base-1), transparent 82%)
    );
    border-color: var(--color-base-1);
    box-shadow: 0 0 22px color-mix(in srgb, var(--color-base-1), transparent 78%);
}

.mod-modal__btn:active {
    transform: scale(0.985);
}
</style>
