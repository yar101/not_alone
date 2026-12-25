<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    status: { type: String, default: '' },
    email: { type: String, default: '' },
    resendCooldown: { type: Number, default: 0 },
    deleteAt: { type: String, default: '' },
});

const verifyForm = useForm({ code: '' });
const resendForm = useForm({});
const cooldown = ref(Math.max(0, props.resendCooldown || 0));
let timer = null;

function startTimer(seconds) {
    cooldown.value = Math.max(0, seconds);
    if (timer) clearInterval(timer);
    if (cooldown.value <= 0) return;
    timer = setInterval(() => {
        cooldown.value = Math.max(0, cooldown.value - 1);
        if (cooldown.value === 0) {
            clearInterval(timer);
            timer = null;
        }
    }, 1000);
}

onMounted(() => startTimer(cooldown.value));
onUnmounted(() => {
    if (timer) clearInterval(timer);
});

const codeSent = computed(() => props.status === 'otp-sent' || props.status === 'verification-link-sent');

function onCodeInput(e) {
    verifyForm.code = e.target.value.replace(/\D+/g, '').slice(0, 6);
}

function submitCode() {
    verifyForm.post(route('verification.otp.verify'));
}

function resendCode() {
    if (cooldown.value > 0 || resendForm.processing) return;
    resendForm.post(route('verification.send'), {
        preserveScroll: true,
        onSuccess: () => startTimer(60),
    });
}
</script>

<template>
    <Head title="Подтверждение электронной почты" />

    <div class="verify-page">
        <div class="verify-card">
            <div class="verify-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="4" width="20" height="16" rx="2" />
                    <path d="M2 7l10 7 10-7" />
                </svg>
            </div>

            <h1 class="verify-title">Подтвердите электронную почту</h1>

            <p class="verify-text">
                Мы отправили 6-значный код подтверждения на
                <strong v-if="email" class="verify-email">{{ email }}</strong><span v-else>указанный адрес</span>.
                Введите его ниже, чтобы открыть доступ к платформе.
            </p>

            <p class="verify-warning">
                Неподтверждённые аккаунты автоматически удаляются через 24 часа после регистрации.
            </p>

            <p v-if="codeSent" class="verify-sent">
                Новый код отправлен на вашу электронную почту.
            </p>

            <form class="verify-actions" @submit.prevent="submitCode">
                <input
                    :value="verifyForm.code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    placeholder="000000"
                    class="verify-code-input"
                    @input="onCodeInput"
                />
                <p v-if="verifyForm.errors.code" class="verify-error">{{ verifyForm.errors.code }}</p>

                <button
                    type="submit"
                    class="verify-btn-primary"
                    :disabled="verifyForm.processing || verifyForm.code.length !== 6"
                >
                    {{ verifyForm.processing ? 'Проверка…' : 'Подтвердить почту' }}
                </button>
            </form>

            <div class="verify-secondary">
                <button
                    type="button"
                    class="verify-btn-outline"
                    :disabled="resendForm.processing || cooldown > 0"
                    @click="resendCode"
                >
                    {{ cooldown > 0 ? `Отправить снова через ${cooldown} с` : 'Отправить код повторно' }}
                </button>

                <Link
                    :href="route('logout')"
                    method="post"
                    as="button"
                    class="verify-btn-ghost"
                >
                    Выйти из аккаунта
                </Link>
            </div>
        </div>
    </div>
</template>

<style scoped>
.verify-page {
    min-height: 100vh;
    background: #0a0a0f;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem 1.5rem;
    font-family: 'Rubik', sans-serif;
    box-sizing: border-box;
}
.verify-card {
    width: 100%;
    max-width: 440px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.025);
    padding: 2.25rem 2rem;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 1rem;
    text-align: center;
}
.verify-icon {
    width: 3rem;
    height: 3rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 1px solid rgba(255, 178, 239, 0.3);
    border-radius: 6px;
    background: rgba(255, 178, 239, 0.06);
    color: #ffb2ef;
}
.verify-icon svg { width: 1.4rem; height: 1.4rem; }
.verify-title { margin: 0; font-size: 1.35rem; font-weight: 600; color: rgba(255, 255, 255, 0.92); }
.verify-text { margin: 0; font-size: 0.92rem; line-height: 1.5; color: rgba(255, 255, 255, 0.68); }
.verify-email { color: #ffb2ef; word-break: break-all; }
.verify-warning {
    margin: 0;
    padding: 0.55rem 0.75rem;
    border-radius: 6px;
    border: 1px solid rgba(245, 158, 11, 0.3);
    background: rgba(245, 158, 11, 0.08);
    color: #fcd34d;
    font-size: 0.78rem;
}
.verify-sent { margin: 0; color: #6ee7b7; font-size: 0.85rem; }
.verify-error { margin: 0; color: #fda4af; font-size: 0.82rem; }
.verify-actions { width: 100%; display: flex; flex-direction: column; gap: 0.75rem; margin-top: 0.25rem; }
.verify-code-input {
    width: 100%;
    padding: 0.85rem;
    text-align: center;
    font-size: 1.6rem;
    letter-spacing: 0.5rem;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(0, 0, 0, 0.35);
    color: #fff;
    outline: none;
    box-sizing: border-box;
}
.verify-code-input:focus { border-color: #ffb2ef; }
.verify-btn-primary {
    width: 100%;
    padding: 0.8rem 1rem;
    border-radius: 6px;
    border: none;
    background: #ffb2ef;
    color: #16091a;
    font-weight: 600;
    cursor: pointer;
}
.verify-btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }
.verify-secondary { width: 100%; display: flex; flex-direction: column; gap: 0.5rem; }
.verify-btn-outline {
    width: 100%;
    padding: 0.65rem 1rem;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: transparent;
    color: rgba(255, 255, 255, 0.82);
    font-size: 0.85rem;
    cursor: pointer;
}
.verify-btn-outline:disabled { opacity: 0.45; cursor: not-allowed; }
.verify-btn-ghost {
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.5);
    font-size: 0.82rem;
    cursor: pointer;
    padding: 0.4rem;
}
.verify-btn-ghost:hover { color: rgba(255, 255, 255, 0.85); }
</style>
