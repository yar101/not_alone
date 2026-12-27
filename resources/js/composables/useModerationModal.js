import { reactive } from 'vue';

const state = reactive({
    show: false,
    title: '',
    message: '',
    chatNote: '',
    showChatNote: true,
    confirmText: '',
    tone: 'pending',
});

let lastFlashToken = null;

export function openModerationModal(payload = {}) {
    state.title = payload.title ?? '';
    state.message = payload.message ?? '';
    state.chatNote = payload.chat_note ?? payload.chatNote ?? '';
    state.showChatNote = payload.show_chat_note ?? payload.showChatNote ?? true;
    state.confirmText = payload.confirm_text ?? payload.confirmText ?? '';
    state.tone = payload.tone ?? 'pending';
    state.show = true;
}

export function openModerationModalFromFlash(payload, token) {
    if (!payload) return;
    if (token && token === lastFlashToken) return;
    if (token) lastFlashToken = token;
    openModerationModal(payload);
}

export function closeModerationModal() {
    state.show = false;
}

export function useModerationModal() {
    return {
        state,
        openModerationModal,
        openModerationModalFromFlash,
        closeModerationModal,
    };
}
