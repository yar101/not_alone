<script setup>
import { ref, computed, h } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppSelect from '@/Components/AppSelect.vue';
import CoinIcon from '@/Components/Common/CoinIcon.vue';
import {
    Close,
    WarningFilled,
    CircleCheckFilled,
    InfoFilled,
    RefreshRight,
    ArrowLeft,
    Wallet,
    Loading,
} from '@element-plus/icons-vue';
import { ElNotification, ElIcon } from 'element-plus';

defineOptions({ layout: AppLayout });

const props = defineProps({
    inn: {
        type: String,
        default: null,
    },
    taxStatus: {
        type: String,
        default: 'none', // 'none' | 'pending_binding' | 'self_employed' | 'rejected'
    },
    taxVerifiedAt: {
        type: String,
        default: null,
    },
    payoutPhone: {
        type: String,
        default: null,
    },
    sbpBankId: {
        type: String,
        default: null,
    },
    isPayoutReady: {
        type: Boolean,
        default: false,
    },
    cooldownUntil: {
        type: String,
        default: null,
    },
    cooldownReason: {
        type: String,
        default: null,
    },
    sbpBanks: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();

function showToast({ title, message, type = 'success' }) {
    const iconComp = type === 'danger' ? WarningFilled : CircleCheckFilled;
    const iconClass = type === 'danger' ? 'icon--danger' : 'icon--payout';

    ElNotification({
        duration: 4500,
        position: 'top-right',
        offset: 70,
        customClass: 'app-notif',
        showClose: true,
        message: h('div', { class: 'app-notif__body' }, [
            h('div', { class: `app-notif__icon ${iconClass}` }, [
                h(ElIcon, null, { default: () => h(iconComp) }),
            ]),
            h('div', { class: 'app-notif__text' }, [
                h('p', { class: 'app-notif__title' }, title),
                ...(message ? [h('p', { class: 'app-notif__msg' }, message)] : []),
            ]),
        ]),
    });
}

function formatDateRu(iso) {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleDateString('ru-RU', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
}

// ── Form 1: INN ──────────────────────────────────────────────
const innForm = useForm({
    inn: props.inn || '',
});

const syncError = ref('');

function submitInn() {
    syncError.value = '';
    innForm.post(route('profile.idol_onboarding.inn'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast({
                title: 'ИНН сохранён',
                message: page.props.flash?.success || 'Запрос отправлен в «Мой налог».',
            });
        },
    });
}

// ── Form 2: Payout Requisites ────────────────────────────────
const requisitesForm = useForm({
    phone: props.payoutPhone || '',
    bank_id: props.sbpBankId || (props.sbpBanks[0]?.id || '100000000004'),
});

const sbpBankOptions = computed(() => (props.sbpBanks || []).map((bank) => ({
    value: bank.id,
    label: bank.name,
})));

function saveRequisites() {
    requisitesForm.post(route('profile.idol_onboarding.payout_requisites'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast({
                title: 'Реквизиты сохранены',
                message: page.props.flash?.success || 'Реквизиты СБП обновлены.',
            });
        },
    });
}

// ── Sync Tax Status ──────────────────────────────────────────
const isSyncing = ref(false);

function syncStatus() {
    if (isSyncing.value) return;
    isSyncing.value = true;
    syncError.value = '';

    router.post(
        route('profile.idol_onboarding.sync'),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isSyncing.value = false;
            },
            onSuccess: () => {
                showToast({
                    title: 'Статус синхронизирован',
                    message: page.props.flash?.success || 'Статус самозанятого обновлён.',
                });
            },
            onError: (errors) => {
                const msg = errors?.inn || 'Не удалось обновить статус в «Мой налог».';
                syncError.value = msg;
                showToast({
                    type: 'danger',
                    title: 'Не удалось подтвердить',
                    message: msg,
                });
            },
        }
    );
}

const statusBadge = computed(() => {
    switch (props.taxStatus) {
        case 'self_employed':
            return {
                text: 'Подтверждён',
                class: 'ob-badge--success',
                icon: CircleCheckFilled,
            };
        case 'pending_binding':
            return {
                text: 'Ожидает подтверждения',
                class: 'ob-badge--warning',
                icon: WarningFilled,
            };
        case 'rejected':
            return {
                text: 'Не подтверждён',
                class: 'ob-badge--danger',
                icon: Close,
            };
        default:
            return {
                text: 'Не привязан',
                class: 'ob-badge--neutral',
                icon: InfoFilled,
            };
    }
});

const isVerified = computed(() => props.taxStatus === 'self_employed');
const verifiedDateFormatted = computed(() => formatDateRu(props.taxVerifiedAt));
const cooldownDateFormatted = computed(() => formatDateRu(props.cooldownUntil));
const innDisplayError = computed(() => innForm.errors.inn || syncError.value);
</script>

<template>
    <Head title="Настройка вывода средств" />

    <div class="ob-viewport">
        <div class="ob-ambient" />

        <div class="ob-wrapper">
            <!-- Navigation Back -->
            <div class="ob-nav">
                <Link :href="route('wallet.show')" class="ob-back-link">
                    <el-icon><ArrowLeft /></el-icon>
                    <span>Вернуться в Кошелёк</span>
                </Link>
            </div>

            <!-- Header -->
            <header class="ob-header">
                <div class="ob-header__icon">
                    <CoinIcon color="pink" size="md" />
                </div>
                <div class="ob-header__text">
                    <h1 class="ob-header__title">Настройка вывода средств</h1>
                    <p class="ob-header__sub">
                        Выплаты по СБП без комиссии • Автоматические чеки для самозанятых
                    </p>
                </div>
            </header>

            <!-- Cooldown Alert -->
            <div v-if="cooldownUntil" class="ob-banner ob-banner--danger">
                <div class="ob-banner__icon ob-banner__icon--danger">
                    <el-icon><WarningFilled /></el-icon>
                </div>
                <div class="ob-banner__body">
                    <h2 class="ob-banner__title">
                        Ограничение на смену ИНН{{ cooldownDateFormatted ? ` до ${cooldownDateFormatted}` : '' }}
                    </h2>
                    <p class="ob-banner__text">
                        Повторная привязка этого ИНН станет доступна после окончания периода ожидания.
                        {{ cooldownReason ? `Причина: ${cooldownReason}` : '' }}
                    </p>
                </div>
            </div>

            <!-- Ready Banner -->
            <div v-else-if="isPayoutReady" class="ob-banner ob-banner--ready">
                <div class="ob-banner__left">
                    <div class="ob-banner__icon ob-banner__icon--ready">
                        <el-icon><CircleCheckFilled /></el-icon>
                    </div>
                    <div class="ob-banner__body">
                        <h2 class="ob-banner__title">Вывод настроен и готов к работе</h2>
                        <p class="ob-banner__text">
                            Вы можете выводить заработок по СБП без комиссии в разделе «Вывести».
                        </p>
                    </div>
                </div>
                <Link :href="route('wallet.show')" class="ob-ready-btn">
                    <el-icon><Wallet /></el-icon>
                    <span>Перейти в Кошелёк</span>
                </Link>
            </div>

            <!-- Steps -->
            <div class="ob-steps">
                <!-- STEP 1: ИНН самозанятого -->
                <section class="ob-card">
                    <div class="ob-card__header">
                        <div class="ob-card__title-wrap">
                            <span class="ob-step-num">1</span>
                            <div>
                                <h2 class="ob-card__title">Самозанятость и ИНН</h2>
                                <p v-if="isVerified && verifiedDateFormatted" class="ob-card__meta">
                                    Статус «Мой налог» подтверждён {{ verifiedDateFormatted }}
                                </p>
                            </div>
                        </div>
                        <span class="ob-badge" :class="statusBadge.class">
                            <el-icon class="ob-badge__icon"><component :is="statusBadge.icon" /></el-icon>
                            <span>{{ statusBadge.text }}</span>
                        </span>
                    </div>

                    <form @submit.prevent="submitInn" class="ob-form">
                        <div class="ob-field">
                            <label for="inn-input" class="ob-label">
                                Ваш 12-значный ИНН
                            </label>
                            <div class="ob-input-wrap">
                                <input
                                    id="inn-input"
                                    v-model="innForm.inn"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="12"
                                    placeholder="Например: 500100732259"
                                    class="ob-input ob-input--mono"
                                    :class="{ 'ob-input--error': Boolean(innDisplayError) }"
                                    :disabled="innForm.processing || isVerified"
                                />
                                <span v-if="isVerified" class="ob-input-verified" title="Подтверждён">
                                    <el-icon><CircleCheckFilled /></el-icon>
                                </span>
                            </div>
                            <p v-if="innDisplayError" class="ob-error">
                                {{ innDisplayError }}
                            </p>
                        </div>

                        <div v-if="!isVerified" class="ob-actions">
                            <button
                                type="submit"
                                class="ob-btn ob-btn--primary"
                                :disabled="innForm.processing"
                            >
                                <el-icon v-if="innForm.processing" class="is-loading"><Loading /></el-icon>
                                <span>{{ inn ? 'Обновить ИНН' : 'Привязать ИНН' }}</span>
                            </button>

                            <button
                                v-if="taxStatus === 'pending_binding'"
                                type="button"
                                class="ob-btn ob-btn--secondary"
                                :disabled="isSyncing"
                                @click="syncStatus"
                            >
                                <el-icon :class="{ 'is-loading': isSyncing }"><RefreshRight /></el-icon>
                                <span>Проверить статус</span>
                            </button>
                        </div>
                    </form>

                    <!-- Instructions for Pending Binding -->
                    <div v-if="taxStatus === 'pending_binding'" class="ob-pending-box">
                        <div class="ob-pending-box__title">
                            <el-icon><InfoFilled /></el-icon>
                            <span>Осталось подтвердить партнёрство в «Мой налог»:</span>
                        </div>
                        <ol class="ob-pending-box__list">
                            <li>Откройте приложение <strong>«Мой налог»</strong> или личный кабинет самозанятого.</li>
                            <li>Перейдите в <strong>«Профиль» → «Партнёры»</strong> и примите входящий запрос.</li>
                            <li>Вернитесь сюда и нажмите <strong>«Проверить статус»</strong>.</li>
                        </ol>
                    </div>
                </section>

                <!-- STEP 2: Реквизиты выплат по СБП -->
                <section class="ob-card">
                    <div class="ob-card__header">
                        <div class="ob-card__title-wrap">
                            <span class="ob-step-num">2</span>
                            <div>
                                <h2 class="ob-card__title">Реквизиты для перевода по СБП</h2>
                            </div>
                        </div>
                        <span class="ob-badge" :class="isPayoutReady ? 'ob-badge--success' : 'ob-badge--neutral'">
                            <el-icon class="ob-badge__icon">
                                <CircleCheckFilled v-if="isPayoutReady" />
                                <InfoFilled v-else />
                            </el-icon>
                            <span>{{ isPayoutReady ? 'Готово к выплатам' : 'Нужно заполнить' }}</span>
                        </span>
                    </div>

                    <form @submit.prevent="saveRequisites" class="ob-form">
                        <div class="ob-grid-2">
                            <!-- Phone -->
                            <div class="ob-field">
                                <label for="payout-phone-input" class="ob-label">
                                    Телефон, привязанный к СБП
                                </label>
                                <input
                                    id="payout-phone-input"
                                    v-model="requisitesForm.phone"
                                    type="tel"
                                    placeholder="+79998887766"
                                    class="ob-input ob-input--mono"
                                    :class="{ 'ob-input--error': Boolean(requisitesForm.errors.phone) }"
                                    :disabled="requisitesForm.processing"
                                />
                                <p v-if="requisitesForm.errors.phone" class="ob-error">
                                    {{ requisitesForm.errors.phone }}
                                </p>
                            </div>

                            <!-- Bank Selection -->
                            <div class="ob-field">
                                <label for="sbp-bank-select" class="ob-label">
                                    Банк получателя
                                </label>
                                <AppSelect
                                    id="sbp-bank-select"
                                    v-model="requisitesForm.bank_id"
                                    :options="sbpBankOptions"
                                    :disabled="requisitesForm.processing"
                                    :error="Boolean(requisitesForm.errors.bank_id)"
                                    class="ob-select"
                                    placeholder="Выберите банк"
                                />
                                <p v-if="requisitesForm.errors.bank_id" class="ob-error">
                                    {{ requisitesForm.errors.bank_id }}
                                </p>
                            </div>
                        </div>

                        <div class="ob-footer-row">
                            <button
                                type="submit"
                                class="ob-btn ob-btn--primary"
                                :disabled="requisitesForm.processing"
                            >
                                <el-icon v-if="requisitesForm.processing" class="is-loading"><Loading /></el-icon>
                                <span>Сохранить реквизиты</span>
                            </button>

                            <p class="ob-hint">
                                Выплаты отправляются каждую неделю по понедельникам (от 1 000 ₽)
                            </p>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ob-viewport {
    position: relative;
    min-height: calc(100vh - 72px);
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.ob-ambient {
    position: absolute;
    top: 100px;
    right: 10%;
    width: 380px;
    height: 380px;
    border-radius: 50%;
    filter: blur(85px);
    background: radial-gradient(circle, rgba(244, 114, 182, 0.1) 0%, transparent 70%);
    pointer-events: none;
    z-index: 0;
}

.ob-wrapper {
    position: relative;
    z-index: 1;
    max-width: 960px;
    width: 100%;
    margin: 0 auto;
    padding: 1.5rem 1.25rem calc(4.5rem + env(safe-area-inset-bottom));
}

.ob-nav {
    margin-bottom: 1.15rem;
}

.ob-back-link {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.85rem;
    font-weight: 600;
    color: rgba(220, 220, 255, 0.62);
    transition: color 0.15s ease;
}

.ob-back-link:hover {
    color: #ffffff;
}

.ob-header {
    display: flex;
    align-items: center;
    gap: 0.95rem;
    margin-bottom: 1.5rem;
}

.ob-header__icon {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(244, 114, 182, 0.12);
    border: 1px solid rgba(244, 114, 182, 0.28);
}

.ob-header__title {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 800;
    color: rgba(245, 245, 255, 0.98);
    line-height: 1.2;
    letter-spacing: -0.015em;
}

.ob-header__sub {
    margin: 0.25rem 0 0 0;
    font-size: 0.85rem;
    color: rgba(220, 220, 255, 0.62);
}

/* ── Banners ───────────────────────────────────────────────── */
.ob-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1rem 1.2rem;
    border-radius: 12px;
    margin-bottom: 1.25rem;
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
}

.ob-banner--danger {
    justify-content: flex-start;
    background: rgba(244, 63, 94, 0.08);
    border: 1px solid rgba(244, 63, 94, 0.28);
}

.ob-banner--ready {
    background: radial-gradient(circle at 95% 90%, rgba(52, 211, 153, 0.1) 0%, transparent 60%),
                linear-gradient(135deg, rgba(16, 26, 24, 0.78) 0%, rgba(10, 16, 18, 0.88) 100%);
    border: 1px solid rgba(52, 211, 153, 0.28);
}

.ob-banner__left {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    min-width: 0;
}

.ob-banner__icon {
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
}

.ob-banner__icon--danger {
    background: rgba(244, 63, 94, 0.14);
    border: 1px solid rgba(244, 63, 94, 0.3);
    color: #fb7185;
}

.ob-banner__icon--ready {
    background: rgba(52, 211, 153, 0.14);
    border: 1px solid rgba(52, 211, 153, 0.3);
    color: #34d399;
}

.ob-banner__title {
    margin: 0;
    font-size: 0.92rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
}

.ob-banner__text {
    margin: 0.2rem 0 0 0;
    font-size: 0.8rem;
    color: rgba(220, 220, 255, 0.68);
    line-height: 1.4;
}

.ob-ready-btn {
    flex-shrink: 0;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.52rem 0.95rem;
    border-radius: 8px;
    background: rgba(52, 211, 153, 0.14);
    border: 1px solid rgba(52, 211, 153, 0.34);
    color: #6ee7b7;
    font-size: 0.82rem;
    font-weight: 700;
    transition: background 0.18s ease, border-color 0.18s ease, color 0.18s ease;
}

.ob-ready-btn:hover {
    background: rgba(52, 211, 153, 0.24);
    border-color: rgba(52, 211, 153, 0.52);
    color: #ffffff;
}

/* ── Step Cards ────────────────────────────────────────────── */
.ob-steps {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
    margin-bottom: 1.25rem;
}

.ob-card {
    position: relative;
    background: rgba(14, 10, 24, 0.72);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 178, 239, 0.16);
    border-radius: 12px;
    padding: 1.35rem 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    overflow: hidden;
}

.ob-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 1px;
    background: linear-gradient(90deg, transparent 0%, rgba(244, 114, 182, 0.4) 50%, transparent 100%);
    pointer-events: none;
}

.ob-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.75rem;
    padding-bottom: 1rem;
    margin-bottom: 1.1rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
}

.ob-card__title-wrap {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
}

.ob-step-num {
    width: 28px;
    height: 28px;
    flex-shrink: 0;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(244, 114, 182, 0.16);
    border: 1px solid rgba(244, 114, 182, 0.34);
    color: #f9a8d4;
    font-size: 0.8rem;
    font-weight: 800;
}

.ob-card__title {
    margin: 0;
    font-size: 1rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
    line-height: 1.25;
}

.ob-card__meta {
    margin: 0.2rem 0 0 0;
    font-size: 0.76rem;
    color: rgba(110, 231, 183, 0.85);
}

.ob-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    padding: 0.28rem 0.65rem;
    border-radius: 8px;
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
}

.ob-badge__icon {
    font-size: 0.88rem;
}

.ob-badge--success {
    background: rgba(16, 185, 129, 0.14);
    color: #6ee7b7;
    border: 1px solid rgba(16, 185, 129, 0.28);
}

.ob-badge--warning {
    background: rgba(245, 158, 11, 0.14);
    color: #fcd34d;
    border: 1px solid rgba(245, 158, 11, 0.28);
}

.ob-badge--danger {
    background: rgba(244, 63, 94, 0.14);
    color: #fda4af;
    border: 1px solid rgba(244, 63, 94, 0.28);
}

.ob-badge--neutral {
    background: rgba(255, 255, 255, 0.05);
    color: rgba(220, 220, 255, 0.65);
    border: 1px solid rgba(255, 255, 255, 0.12);
}

/* ── Forms & Inputs ────────────────────────────────────────── */
.ob-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.ob-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
}

.ob-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    min-width: 0;
}

.ob-label {
    font-size: 0.8rem;
    font-weight: 600;
    color: rgba(220, 220, 255, 0.78);
}

.ob-input-wrap {
    position: relative;
}

.ob-input {
    width: 100%;
    box-sizing: border-box;
    height: 44px;
    padding: 0 2.5rem 0 0.95rem;
    font-size: 0.92rem;
    font-weight: 600;
    background: rgba(10, 7, 20, 0.7);
    border: 1px solid rgba(255, 178, 239, 0.2);
    border-radius: 8px;
    color: #ffffff;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.ob-input--mono {
    font-family: var(--font-receipt);
}

.ob-input::placeholder {
    color: rgba(220, 220, 255, 0.32);
    font-weight: 400;
}

.ob-input:focus {
    border-color: var(--color-base-1, #ffb2ef);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.14);
}

.ob-input:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.ob-input--error {
    border-color: rgba(251, 113, 133, 0.6);
}

.ob-input-verified {
    position: absolute;
    right: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    color: #34d399;
    font-size: 1.15rem;
    display: inline-flex;
    pointer-events: none;
}

.ob-select:deep(.app-select),
:deep(.ob-select.app-select) {
    height: 44px;
    padding: 0 0.95rem;
    background: rgba(10, 7, 20, 0.7);
    border: 1px solid rgba(255, 178, 239, 0.2);
    border-radius: 8px;
    font-size: 0.92rem;
    font-weight: 500;
    color: #ffffff;
}

:deep(.ob-select.app-select--open) {
    border-color: var(--color-base-1, #ffb2ef);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.14);
}

.ob-error {
    margin: 0;
    font-size: 0.78rem;
    color: #fda4af;
}

.ob-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.ob-footer-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.85rem;
    padding-top: 0.2rem;
}

.ob-btn {
    height: 42px;
    padding: 0 1.25rem;
    border-radius: 8px;
    font-size: 0.84rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    transition: all 0.2s ease;
}

.ob-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.ob-btn--primary {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.18) 0%, rgba(244, 114, 182, 0.1) 100%);
    border: 1px solid rgba(255, 178, 239, 0.38);
    color: var(--color-base-1, #ffb2ef);
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.14);
}

.ob-btn--primary:hover:not(:disabled) {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.26) 0%, rgba(244, 114, 182, 0.15) 100%);
    border-color: rgba(255, 178, 239, 0.58);
    color: #ffffff;
}

.ob-btn--secondary {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: rgba(240, 240, 255, 0.88);
}

.ob-btn--secondary:hover:not(:disabled) {
    background: rgba(255, 255, 255, 0.12);
    border-color: rgba(255, 255, 255, 0.25);
    color: #ffffff;
}

.ob-hint {
    margin: 0;
    font-size: 0.78rem;
    color: rgba(220, 220, 255, 0.52);
}

/* ── Pending Binding Box ───────────────────────────────────── */
.ob-pending-box {
    margin-top: 1.15rem;
    padding: 0.95rem 1.05rem;
    border-radius: 10px;
    background: rgba(251, 191, 36, 0.08);
    border: 1px solid rgba(251, 191, 36, 0.24);
}

.ob-pending-box__title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.82rem;
    font-weight: 700;
    color: #fcd34d;
    margin-bottom: 0.5rem;
}

.ob-pending-box__list {
    margin: 0;
    padding-left: 1.15rem;
    font-size: 0.79rem;
    color: rgba(220, 220, 255, 0.82);
    line-height: 1.55;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
}

/* ── Mobile ────────────────────────────────────────────────── */
@media (max-width: 640px) {
    .ob-wrapper {
        padding: 1.15rem 1rem calc(4rem + env(safe-area-inset-bottom));
    }

    .ob-header__title {
        font-size: 1.25rem;
    }

    .ob-banner--ready {
        flex-direction: column;
        align-items: stretch;
    }

    .ob-ready-btn {
        justify-content: center;
    }

    .ob-card {
        padding: 1.15rem 1rem;
    }

    .ob-grid-2 {
        grid-template-columns: 1fr;
    }

    .ob-actions,
    .ob-footer-row {
        flex-direction: column;
        align-items: stretch;
    }

    .ob-btn {
        width: 100%;
    }
}
</style>
