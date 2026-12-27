<script setup>
import { watch, nextTick } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import ModerationModal from '@/Components/Site/ModerationModal.vue';
import { useModerationModal } from '@/composables/useModerationModal';

const page = usePage();
const { state: moderationModalState, openModerationModalFromFlash, closeModerationModal } = useModerationModal();

watch(
    () => [page.props.flash?.moderation_submitted, page.props.flash?.token],
    ([payload, token]) => {
        if (payload) {
            nextTick(() => openModerationModalFromFlash(payload, token));
        }
    },
    { immediate: true },
);

const props = defineProps({
    state: String,
    token: String,
    appeal: Object,
});

const form = useForm({
    token: props.token || '',
    reason_text: '',
});

function submit() {
    form.post(route('appeals.store'));
}
</script>

<template>
    <Head title="Апелляция на блокировку" />

    <div class="appeal-page">
        <div class="appeal-card">
            <h1 class="appeal-title">Апелляция на блокировку аккаунта</h1>

            <div v-if="state === 'invalid'" class="appeal-box appeal-box--warn">
                Ссылка недействительна или не найдена. Если вы считаете, что произошла ошибка, свяжитесь с поддержкой на странице <Link href="/contacts" class="appeal-link">«Контакты»</Link>.
            </div>

            <div v-else-if="state === 'expired'" class="appeal-box appeal-box--warn">
                Срок подачи апелляции (30 календарных дней с момента блокировки) истёк.
            </div>

            <div v-else-if="state === 'submitted'" class="appeal-box appeal-box--ok">
                <p><strong>Апелляция уже подана</strong> (статус: {{ ({ pending: 'на рассмотрении', approved: 'удовлетворена', rejected: 'отклонена' })[appeal?.status] || appeal?.status }}).</p>
                <p v-if="appeal?.sla_due_at" class="appeal-sub">Ожидаемый срок рассмотрения: до {{ appeal.sla_due_at }} (10 рабочих дней).</p>
            </div>

            <template v-else>
                <div class="appeal-meta">
                    <div><span>Аккаунт:</span> <strong>{{ appeal?.user_name || '—' }}</strong></div>
                    <div><span>Пункт / причина:</span> <strong>{{ appeal?.rule_reference || '—' }}</strong></div>
                    <div><span>Подача доступна до:</span> <strong>{{ appeal?.expires_at || '—' }}</strong></div>
                </div>

                <form class="appeal-form" @submit.prevent="submit">
                    <label for="appeal-reason" class="appeal-label">Опишите вашу позицию и приложите факты</label>
                    <textarea
                        id="appeal-reason"
                        v-model="form.reason_text"
                        rows="6"
                        required
                        minlength="20"
                        maxlength="3000"
                        placeholder="Укажите, почему вы считаете блокировку ошибочной или просите пересмотреть решение..."
                        class="appeal-textarea"
                    />
                    <p v-if="form.errors.reason_text || form.errors.token" class="appeal-err">
                        {{ form.errors.reason_text || form.errors.token }}
                    </p>
                    <button type="submit" class="appeal-btn" :disabled="form.processing">
                        {{ form.processing ? 'Отправка…' : 'Отправить апелляцию' }}
                    </button>
                </form>
            </template>
        </div>

        <ModerationModal
            :show="moderationModalState.show"
            :title="moderationModalState.title"
            :message="moderationModalState.message"
            :chat-note="moderationModalState.chatNote"
            :show-chat-note="moderationModalState.showChatNote"
            :confirm-text="moderationModalState.confirmText"
            :tone="moderationModalState.tone"
            @close="closeModerationModal"
        />
    </div>
</template>

<style scoped>
.appeal-page { min-height: 100vh; background: #0a0a0f; display: flex; align-items: center; justify-content: center; padding: 2rem 1rem; color: #f4f4f5; }
.appeal-card { width: 100%; max-width: 560px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.12); border-radius: 12px; padding: 2rem; display: flex; flex-direction: column; gap: 1rem; }
.appeal-title { margin: 0; font-size: 1.35rem; font-weight: 700; }
.appeal-meta { font-size: 0.85rem; display: flex; flex-direction: column; gap: 0.35rem; padding: 0.75rem 1rem; border-radius: 8px; background: rgba(255,255,255,0.04); }
.appeal-meta span { color: rgba(255,255,255,0.6); }
.appeal-box { padding: 1rem; border-radius: 8px; font-size: 0.9rem; line-height: 1.5; }
.appeal-box--warn { border: 1px solid rgba(245,158,11,0.4); background: rgba(245,158,11,0.1); color: #fde68a; }
.appeal-box--ok { border: 1px solid rgba(16,185,129,0.4); background: rgba(16,185,129,0.1); color: #a7f3d0; }
.appeal-sub { margin: 0.35rem 0 0; opacity: 0.85; font-size: 0.82rem; }
.appeal-form { display: flex; flex-direction: column; gap: 0.65rem; }
.appeal-label { font-size: 0.85rem; font-weight: 500; }
.appeal-textarea { width: 100%; box-sizing: border-box; padding: 0.75rem; border-radius: 8px; border: 1px solid rgba(255,255,255,0.16); background: rgba(0,0,0,0.35); color: #fff; font-family: inherit; resize: vertical; }
.appeal-err { margin: 0; color: #fda4af; font-size: 0.8rem; }
.appeal-btn { padding: 0.75rem 1rem; border-radius: 8px; border: none; background: #ffb2ef; color: #16091a; font-weight: 600; cursor: pointer; }
.appeal-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.appeal-link { color: #fde68a; text-decoration: underline; font-weight: 600; }
</style>
