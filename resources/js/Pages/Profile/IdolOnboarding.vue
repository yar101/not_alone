<script setup>
import { ref, computed, nextTick, h } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SiteModal from '@/Components/Site/SiteModal.vue';
import {
    Close,
    WarningFilled,
    CircleCheckFilled,
    InfoFilled,
    RefreshRight,
    ArrowLeft,
    Wallet,
    Loading,
    Check,
    ArrowDown,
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
    legalStatus: {
        type: Object,
        default: () => ({
            agentOfferAccepted: false,
            spreadConsentAccepted: false,
            documentVersion: 'v1.0',
        }),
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
const innInputRef = ref(null);
const innForm = useForm({
    inn: props.inn || '',
});

const syncError = ref('');

function onInnInput(e) {
    const clean = String(e.target.value || '').replace(/\D/g, '').slice(0, 12);
    innForm.inn = clean;
    if (e.target.value !== clean) {
        e.target.value = clean;
    }
    innForm.clearErrors('inn');
    syncError.value = '';
}

function submitInn() {
    syncError.value = '';
    const cleanInn = String(innForm.inn ?? '').trim();
    if (!cleanInn) {
        innForm.setError('inn', 'Введите ваш 12-значный ИНН физлица РФ.');
        innInputRef.value?.focus();
        return;
    }
    if (!/^\d{12}$/.test(cleanInn)) {
        innForm.setError('inn', 'ИНН физлица должен состоять ровно из 12 цифр.');
        innInputRef.value?.focus();
        return;
    }

    innForm.inn = cleanInn;
    innForm.clearErrors('inn');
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
function extractNationalDigits(raw) {
    let digits = String(raw || '').replace(/\D/g, '');
    if (digits.length >= 11 && (digits[0] === '7' || digits[0] === '8')) {
        digits = digits.slice(1);
    }
    return digits.slice(0, 10);
}

function formatNationalPhone(digits) {
    if (!digits) return '';
    const p1 = digits.slice(0, 3);
    const p2 = digits.slice(3, 6);
    const p3 = digits.slice(6, 8);
    const p4 = digits.slice(8, 10);
    let out = `(${p1}`;
    if (digits.length >= 3) out += ')';
    if (p2) out += ` ${p2}`;
    if (p3) out += `-${p3}`;
    if (p4) out += `-${p4}`;
    return out;
}

function caretPosForDigitIndex(formatted, digitIndex) {
    if (digitIndex <= 0) return formatted.startsWith('(') ? 1 : 0;
    let seen = 0;
    for (let i = 0; i < formatted.length; i++) {
        if (/\d/.test(formatted[i])) {
            seen++;
            if (seen === digitIndex) return i + 1;
        }
    }
    return formatted.length;
}

const phoneDigits = ref(extractNationalDigits(props.payoutPhone));
const phoneDisplay = computed(() => formatNationalPhone(phoneDigits.value));

const requisitesForm = useForm({
    phone: phoneDigits.value ? `+7${phoneDigits.value}` : '',
    bank_id: props.sbpBankId || (props.sbpBanks[0]?.id || '100000000004'),
});

function syncPhoneState(digits, inputEl, targetDigitCursor) {
    phoneDigits.value = digits;
    requisitesForm.phone = digits ? `+7${digits}` : '';
    const formatted = formatNationalPhone(digits);
    if (inputEl) {
        inputEl.value = formatted;
        const pos = caretPosForDigitIndex(formatted, targetDigitCursor);
        nextTick(() => {
            if (document.activeElement === inputEl) {
                inputEl.setSelectionRange(pos, pos);
            }
        });
    }
}

function onPhoneInput(e) {
    const input = e.target;
    const raw = input.value;
    const cursor = input.selectionStart ?? raw.length;
    const rawDigits = raw.replace(/\D/g, '');
    const strippedCountry = rawDigits.length >= 11 && (rawDigits[0] === '7' || rawDigits[0] === '8');
    const nextDigits = extractNationalDigits(raw);
    const digitsBeforeCursor = strippedCountry
        ? nextDigits.length
        : raw.slice(0, cursor).replace(/\D/g, '').length;

    syncPhoneState(nextDigits, input, Math.min(digitsBeforeCursor, nextDigits.length));
}

function onPhoneKeydown(e) {
    if (e.key !== 'Backspace') return;
    const input = e.target;
    const start = input.selectionStart ?? 0;
    const end = input.selectionEnd ?? 0;
    if (start !== end || start <= 0) return;

    const prevChar = input.value[start - 1];
    if (!/[\s()-]/.test(prevChar)) return;

    const digitsBefore = input.value.slice(0, start).replace(/\D/g, '').length;
    if (digitsBefore <= 0) return;

    e.preventDefault();
    const removeIdx = digitsBefore - 1;
    const nextDigits = phoneDigits.value.slice(0, removeIdx) + phoneDigits.value.slice(removeIdx + 1);
    syncPhoneState(nextDigits, input, removeIdx);
}

const BANK_ICON_SLUGS = {
    '100000000004': 'sberbank',
    '100000000008': 'tbank',
    '100000000005': 'vtb',
    '100000000007': 'alfabank',
    '100000000015': 'raiffeisen',
    '100000000011': 'gazprombank',
    '100000000027': 'ozon',
    '100000000029': 'yandex',
    '100000000006': 'psbank',
    '100000000016': 'sovcombank',
};

const bankModalOpen = ref(false);
const brokenBankIcons = ref({});

function getBankIconUrl(bankId) {
    const slug = BANK_ICON_SLUGS[String(bankId)];
    return slug ? `/images/banks/${slug}.svg` : null;
}

function markIconBroken(bankId) {
    brokenBankIcons.value = { ...brokenBankIcons.value, [String(bankId)]: true };
}

const selectedBank = computed(() =>
    (props.sbpBanks || []).find((bank) => String(bank.id) === String(requisitesForm.bank_id)) || null
);

function selectBank(bankId) {
    requisitesForm.bank_id = bankId;
    bankModalOpen.value = false;
}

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
            return null;
    }
});

const isVerified = computed(() => props.taxStatus === 'self_employed');
const verifiedDateFormatted = computed(() => formatDateRu(props.taxVerifiedAt));
const cooldownDateFormatted = computed(() => formatDateRu(props.cooldownUntil));
const innDisplayError = computed(() => innForm.errors.inn || syncError.value);

// ── Legal Acceptance & Email OTP (ПЭП, 63-ФЗ) ────────────────
const otpSending = ref(false);
const otpSentMessage = ref('');
const otpSendError = ref('');

const legalForm = useForm({
    accept_agent_offer: false,
    accept_pd_spread: false,
    full_name: '',
    spread_categories: {
        profile: true,
        activity: true,
        images: true,
        voice: true,
    },
    spread_prohibit_transfer: false,
    spread_conditions: '',
    otp_code: '',
});

const isLegalAccepted = computed(() =>
    Boolean(props.legalStatus?.agentOfferAccepted && props.legalStatus?.spreadConsentAccepted)
);

async function requestLegalOtp() {
    otpSending.value = true;
    otpSentMessage.value = '';
    otpSendError.value = '';
    try {
        const res = await window.axios.post(route('profile.idol_onboarding.legal.send_otp'));
        otpSentMessage.value = res.data?.message || 'Код отправлен на вашу электронную почту.';
    } catch (e) {
        otpSendError.value = e.response?.data?.message || 'Не удалось отправить код на email.';
    } finally {
        otpSending.value = false;
    }
}

function submitLegalAcceptance() {
    legalForm.post(route('profile.idol_onboarding.legal.accept'), {
        preserveScroll: true,
        onSuccess: () => {
            showToast({
                title: 'Документы подписаны ПЭП',
                message: 'Агентский договор и согласие по ст. 10.1 зафиксированы.',
            });
            legalForm.reset('otp_code');
        },
    });
}

const revokeSpreadProcessing = ref(false);
function revokeSpreadConsent() {
    if (!window.confirm('Отозвать согласие на распространение ПДн (ст. 10.1 № 152-ФЗ)? Ваш профиль будет скрыт из публичного каталога.')) {
        return;
    }
    revokeSpreadProcessing.value = true;
    router.post(route('profile.idol_onboarding.legal.revoke_spread'), {}, {
        preserveScroll: true,
        onSuccess: () => {
            showToast({
                title: 'Согласие отозвано',
                message: 'Профиль скрыт из публичного каталога.',
            });
        },
        onFinish: () => {
            revokeSpreadProcessing.value = false;
        },
    });
}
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
                    <span>Вернуться в Финансы</span>
                </Link>
            </div>

            <!-- Header -->
            <header class="ob-header">
                <div class="ob-header__icon">
                    <el-icon><Wallet /></el-icon>
                </div>
                <div class="ob-header__text">
                    <h1 class="ob-header__title">Настройка вывода средств</h1>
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
                        <h2 class="ob-banner__title">Статус самозанятого подключён</h2>
                    </div>
                </div>
                <Link :href="route('wallet.show')" class="ob-ready-btn">
                    <el-icon><Wallet /></el-icon>
                    <span>Перейти в Финансы</span>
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
                        <span v-if="statusBadge" class="ob-badge" :class="statusBadge.class">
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
                                    ref="innInputRef"
                                    name="inn"
                                    :value="innForm.inn"
                                    type="text"
                                    inputmode="numeric"
                                    maxlength="12"
                                    autocorrect="off"
                                    autocapitalize="none"
                                    spellcheck="false"
                                    placeholder="Например: 500100732259"
                                    class="ob-input ob-input--mono"
                                    :class="{ 'ob-input--error': Boolean(innDisplayError) }"
                                    :aria-invalid="Boolean(innDisplayError) || undefined"
                                    :aria-describedby="innDisplayError ? 'inn-error' : undefined"
                                    :disabled="innForm.processing || isVerified"
                                    @input="onInnInput"
                                />
                                <span v-if="isVerified" class="ob-input-verified" title="Подтверждён">
                                    <el-icon><CircleCheckFilled /></el-icon>
                                </span>
                            </div>
                            <p v-if="innDisplayError" id="inn-error" class="ob-error" aria-live="polite">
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
                        <span v-if="isPayoutReady" class="ob-badge ob-badge--success">
                            <el-icon class="ob-badge__icon"><CircleCheckFilled /></el-icon>
                            <span>Готово к выплатам</span>
                        </span>
                    </div>

                    <div class="ob-sbp-note">
                        <el-icon class="ob-sbp-note__icon"><InfoFilled /></el-icon>
                        <span>Укажите банк и номер телефона, к которому привязана карта с включёнными переводами по СБП</span>
                    </div>

                    <form @submit.prevent="saveRequisites" class="ob-form">
                        <div class="ob-fields">
                            <!-- Bank Selection -->
                            <div class="ob-field">
                                <label for="sbp-bank-select" class="ob-label">
                                    Банк получателя
                                </label>
                                <button
                                    id="sbp-bank-select"
                                    type="button"
                                    class="ob-bank-trigger"
                                    :class="{
                                        'ob-input--error': Boolean(requisitesForm.errors.bank_id),
                                        'ob-bank-trigger--open': bankModalOpen,
                                    }"
                                    aria-haspopup="dialog"
                                    :aria-expanded="bankModalOpen"
                                    :disabled="requisitesForm.processing"
                                    @click="bankModalOpen = true"
                                >
                                    <span class="ob-bank-trigger__content">
                                        <template v-if="selectedBank">
                                            <img
                                                v-if="getBankIconUrl(selectedBank.id) && !brokenBankIcons[String(selectedBank.id)]"
                                                :src="getBankIconUrl(selectedBank.id)"
                                                alt=""
                                                class="ob-bank-trigger__icon"
                                                referrerpolicy="no-referrer"
                                                @error="markIconBroken(selectedBank.id)"
                                            />
                                            <span v-else class="ob-bank-trigger__fallback" aria-hidden="true">
                                                {{ selectedBank.name.charAt(0) }}
                                            </span>
                                            <span class="ob-bank-trigger__name">{{ selectedBank.name }}</span>
                                        </template>
                                        <span v-else class="ob-bank-trigger__placeholder">Выберите банк</span>
                                    </span>
                                    <el-icon class="ob-bank-trigger__caret"><ArrowDown /></el-icon>
                                </button>
                                <p v-if="requisitesForm.errors.bank_id" class="ob-error" aria-live="polite">
                                    {{ requisitesForm.errors.bank_id }}
                                </p>
                            </div>

                            <!-- Phone -->
                            <div class="ob-field">
                                <label for="payout-phone-input" class="ob-label">
                                    Телефон
                                </label>
                                <div
                                    class="ob-phone-box"
                                    :class="{
                                        'ob-phone-box--error': Boolean(requisitesForm.errors.phone),
                                        'ob-phone-box--disabled': requisitesForm.processing,
                                    }"
                                >
                                    <span class="ob-phone-prefix" aria-hidden="true">+7</span>
                                    <input
                                        id="payout-phone-input"
                                        name="phone"
                                        :value="phoneDisplay"
                                        type="tel"
                                        inputmode="numeric"
                                        autocomplete="tel-national"
                                        maxlength="15"
                                        placeholder="(999) 888-77-66"
                                        class="ob-phone-input"
                                        :aria-invalid="Boolean(requisitesForm.errors.phone) || undefined"
                                        :aria-describedby="requisitesForm.errors.phone ? 'phone-error' : undefined"
                                        :disabled="requisitesForm.processing"
                                        @input="onPhoneInput"
                                        @keydown="onPhoneKeydown"
                                    />
                                </div>
                                <p v-if="requisitesForm.errors.phone" id="phone-error" class="ob-error" aria-live="polite">
                                    {{ requisitesForm.errors.phone }}
                                </p>
                            </div>
                        </div>

                        <div class="ob-actions">
                            <button
                                type="submit"
                                class="ob-btn ob-btn--primary"
                                :disabled="requisitesForm.processing"
                            >
                                <el-icon v-if="requisitesForm.processing" class="is-loading"><Loading /></el-icon>
                                <span>Сохранить реквизиты</span>
                            </button>
                        </div>
                    </form>
                </section>

                <!-- Step 3: Legal Acceptance & Email OTP (ПЭП 63-ФЗ & ст. 10.1 152-ФЗ) -->
                <section class="ob-card">
                    <div class="ob-card__header">
                        <div class="ob-card__step-wrap">
                            <h2 class="ob-card__title">Шаг 3. Агентская оферта и согласие (ПЭП)</h2>
                            <p class="ob-card__desc">
                                Подтвердите документы одноразовым 6-значным кодом на вашу электронную почту (без SMS, 63-ФЗ).
                            </p>
                        </div>
                        <span v-if="isLegalAccepted" class="ob-badge ob-badge--success">
                            <el-icon><CircleCheckFilled /></el-icon>
                            Подписано ({{ legalStatus.documentVersion }})
                        </span>
                    </div>

                    <form v-if="!isLegalAccepted" class="ob-form" @submit.prevent="submitLegalAcceptance">
                        <label style="display:flex;gap:0.6rem;align-items:flex-start;font-size:0.86rem;color:rgba(255,255,255,0.84);">
                            <input v-model="legalForm.accept_agent_offer" type="checkbox" style="margin-top:0.2rem;" required />
                            <span>
                                Принимаю <a href="/agent-offer" target="_blank" style="color:#ffb2ef;text-decoration:underline;">Агентский договор-оферту</a>,
                                <a href="/tariffs" target="_blank" style="color:#ffb2ef;text-decoration:underline;">Тарифное приложение</a>,
                                <a href="/pep-agreement" target="_blank" style="color:#ffb2ef;text-decoration:underline;">Соглашение о ПЭП</a>
                                и поручение на обработку ПДн (ч. 3 ст. 6 № 152-ФЗ).
                            </span>
                        </label>
                        <p v-if="legalForm.errors.accept_agent_offer" class="ob-error">{{ legalForm.errors.accept_agent_offer }}</p>

                        <label style="display:flex;gap:0.6rem;align-items:flex-start;font-size:0.86rem;color:rgba(255,255,255,0.84);">
                            <input v-model="legalForm.accept_pd_spread" type="checkbox" style="margin-top:0.2rem;" required />
                            <span>
                                Даю отдельное <a href="/consents/pd-spread" target="_blank" style="color:#ffb2ef;text-decoration:underline;">Согласие на распространение ПДн</a>
                                (ст. 10.1 № 152-ФЗ, Приказ РКН № 18) для публичного отображения анкеты.
                            </span>
                        </label>
                        <p v-if="legalForm.errors.accept_pd_spread" class="ob-error">{{ legalForm.errors.accept_pd_spread }}</p>

                        <div style="display:flex;flex-direction:column;gap:0.4rem;">
                            <label class="ob-label" for="legal-full-name" style="font-size:0.82rem;color:rgba(255,255,255,0.82);">
                                ФИО субъекта ПДн (приватно, по Приказу РКН № 18)
                            </label>
                            <input
                                id="legal-full-name"
                                v-model="legalForm.full_name"
                                type="text"
                                maxlength="255"
                                placeholder="Фамилия Имя Отчество"
                                class="ob-input"
                                required
                            />
                            <p style="font-size:0.75rem;color:rgba(255,255,255,0.52);margin:0;">
                                Только для учёта согласия. Хранится в зашифрованном виде и не публикуется в анкете.
                            </p>
                            <p v-if="legalForm.errors.full_name" class="ob-error">{{ legalForm.errors.full_name }}</p>
                        </div>

                        <div style="display:flex;flex-direction:column;gap:0.5rem;padding:0.75rem 0.9rem;border-radius:10px;border:1px solid rgba(255,255,255,0.1);background:rgba(255,255,255,0.03);">
                            <p style="margin:0;font-size:0.82rem;font-weight:600;color:rgba(255,255,255,0.9);">
                                Разрешение на распространение по категориям (Да / Нет, ст. 10.1 № 152-ФЗ):
                            </p>
                            <div style="display:grid;gap:0.45rem;font-size:0.8rem;color:rgba(255,255,255,0.78);">
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;">
                                    <span>Данные профиля (никнейм, пол, возраст, языки, часовой пояс)</span>
                                    <span style="display:flex;gap:0.65rem;flex-shrink:0;">
                                        <label><input v-model="legalForm.spread_categories.profile" type="radio" :value="true" /> Да</label>
                                        <label><input v-model="legalForm.spread_categories.profile" type="radio" :value="false" /> Нет</label>
                                    </span>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;">
                                    <span>Описание анкеты, интересы, черты, посты, услуги и отзывы</span>
                                    <span style="display:flex;gap:0.65rem;flex-shrink:0;">
                                        <label><input v-model="legalForm.spread_categories.activity" type="radio" :value="true" /> Да</label>
                                        <label><input v-model="legalForm.spread_categories.activity" type="radio" :value="false" /> Нет</label>
                                    </span>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;">
                                    <span>Изображения (аватар, обложка, фото постов и превью паков)</span>
                                    <span style="display:flex;gap:0.65rem;flex-shrink:0;">
                                        <label><input v-model="legalForm.spread_categories.images" type="radio" :value="true" /> Да</label>
                                        <label><input v-model="legalForm.spread_categories.images" type="radio" :value="false" /> Нет</label>
                                    </span>
                                </div>
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:0.75rem;">
                                    <span>Аудиозапись голоса (голосовое приветствие в профиле)</span>
                                    <span style="display:flex;gap:0.65rem;flex-shrink:0;">
                                        <label><input v-model="legalForm.spread_categories.voice" type="radio" :value="true" /> Да</label>
                                        <label><input v-model="legalForm.spread_categories.voice" type="radio" :value="false" /> Нет</label>
                                    </span>
                                </div>
                            </div>
                            <p v-if="legalForm.errors.spread_categories" class="ob-error">{{ legalForm.errors.spread_categories }}</p>
                        </div>

                        <label style="display:flex;gap:0.6rem;align-items:flex-start;font-size:0.8rem;color:rgba(255,255,255,0.65);">
                            <input v-model="legalForm.spread_prohibit_transfer" type="checkbox" style="margin-top:0.15rem;" />
                            <span>Установить запрет на передачу моих публичных ПДн третьим лицам вне Платформы (ч. 9 ст. 10.1 № 152-ФЗ)</span>
                        </label>

                        <div style="display:flex;flex-direction:column;gap:0.35rem;">
                            <label class="ob-label" for="spread-conditions" style="font-size:0.8rem;color:rgba(255,255,255,0.72);">
                                Дополнительные условия и запреты обработки (необязательно, до 500 символов)
                            </label>
                            <textarea
                                id="spread-conditions"
                                v-model="legalForm.spread_conditions"
                                rows="2"
                                maxlength="500"
                                placeholder="Например: запрет использования в рекламных материалах вне сайта"
                                class="ob-input"
                                style="resize:vertical;"
                            />
                            <p v-if="legalForm.errors.spread_conditions" class="ob-error">{{ legalForm.errors.spread_conditions }}</p>
                        </div>

                        <div style="display:flex;flex-wrap:wrap;gap:0.75rem;align-items:center;">
                            <button
                                type="button"
                                class="ob-btn ob-btn--secondary"
                                :disabled="otpSending"
                                @click="requestLegalOtp"
                            >
                                {{ otpSending ? 'Отправка...' : 'Получить код на email' }}
                            </button>
                            <input
                                v-model="legalForm.otp_code"
                                type="text"
                                inputmode="numeric"
                                maxlength="6"
                                placeholder="Код из письма (6 цифр)"
                                class="ob-input"
                                style="max-width:210px;"
                            />
                        </div>
                        <p v-if="otpSentMessage" style="font-size:0.8rem;color:#4ade80;margin:0;">{{ otpSentMessage }}</p>
                        <p v-if="otpSendError" class="ob-error">{{ otpSendError }}</p>
                        <p v-if="legalForm.errors.otp_code" class="ob-error">{{ legalForm.errors.otp_code }}</p>

                        <div class="ob-actions">
                            <button type="submit" class="ob-btn ob-btn--primary" :disabled="legalForm.processing">
                                {{ legalForm.processing ? 'Подписание...' : 'Подписать документы (ПЭП)' }}
                            </button>
                        </div>
                    </form>
                    <div v-else class="ob-form" style="gap:0.75rem;">
                        <p style="margin:0;font-size:0.84rem;line-height:1.5;color:rgba(255,255,255,0.75);">
                            Документы подписаны. Вы вправе в любой момент отозвать согласие на распространение ПДн (ч. 12–14 ст. 10.1 № 152-ФЗ) — профиль будет немедленно скрыт из публичного каталога.
                        </p>
                        <div class="ob-actions">
                            <button
                                type="button"
                                class="ob-btn ob-btn--secondary"
                                :disabled="revokeSpreadProcessing"
                                @click="revokeSpreadConsent"
                            >
                                {{ revokeSpreadProcessing ? 'Отзыв...' : 'Отозвать согласие на распространение ПДн' }}
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <!-- Bank Picker Modal -->
    <SiteModal
        :show="bankModalOpen"
        variant="pink"
        compact
        fill
        no-padding
        max-width="460px"
        no-history
        @close="bankModalOpen = false"
    >
        <div
            class="ob-bank-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="bank-modal-title"
        >
            <div class="ob-bank-modal__header">
                <h2 id="bank-modal-title" class="ob-bank-modal__title">Выберите банк получателя</h2>
                <button
                    type="button"
                    class="ob-bank-modal__close"
                    aria-label="Закрыть"
                    @click="bankModalOpen = false"
                >
                    <el-icon><Close /></el-icon>
                </button>
            </div>

            <div class="ob-bank-modal__list">
                <button
                    v-for="bank in sbpBanks"
                    :key="bank.id"
                    type="button"
                    class="ob-bank-option"
                    :class="{ 'ob-bank-option--active': String(requisitesForm.bank_id) === String(bank.id) }"
                    @click="selectBank(bank.id)"
                >
                    <img
                        v-if="getBankIconUrl(bank.id) && !brokenBankIcons[String(bank.id)]"
                        :src="getBankIconUrl(bank.id)"
                        alt=""
                        class="ob-bank-option__icon"
                        loading="lazy"
                        referrerpolicy="no-referrer"
                        @error="markIconBroken(bank.id)"
                    />
                    <span v-else class="ob-bank-option__fallback" aria-hidden="true">
                        {{ bank.name.charAt(0) }}
                    </span>
                    <span class="ob-bank-option__name">{{ bank.name }}</span>
                    <el-icon v-if="String(requisitesForm.bank_id) === String(bank.id)" class="ob-bank-option__check">
                        <Check />
                    </el-icon>
                </button>
            </div>
        </div>
    </SiteModal>
</template>

<style scoped>
.ob-viewport {
    position: relative;
    flex: 1;
    min-height: 0;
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
    max-width: 640px;
    width: 100%;
    margin: 0 auto;
    padding: 1.25rem 1.25rem calc(1.75rem + env(safe-area-inset-bottom));
}

.ob-nav {
    margin-bottom: 0.85rem;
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
    margin-bottom: 1.15rem;
}

.ob-header__icon {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    color: var(--color-base-1, #ffb2ef);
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
    margin-bottom: 0;
}

.ob-card {
    position: relative;
    background: rgba(10, 7, 20, 0.72);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 255, 255, 0.09);
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    overflow: hidden;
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

/* ── Forms & Inputs ────────────────────────────────────────── */
.ob-form {
    display: flex;
    flex-direction: column;
    gap: 1.15rem;
}

.ob-fields {
    display: flex;
    flex-direction: column;
    gap: 1.05rem;
}

.ob-field {
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    min-width: 0;
}

.ob-label {
    font-size: 0.74rem;
    font-weight: 600;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    line-height: 1.35;
    color: color-mix(in srgb, var(--color-base-1, #ffb2ef), white 14%);
}

.ob-input-wrap {
    position: relative;
}

.ob-input {
    width: 100%;
    box-sizing: border-box;
    min-height: 46px;
    padding: 0.65rem 2.5rem 0.65rem 0.9rem;
    font-size: 1rem;
    font-weight: 500;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 8px;
    color: rgba(255, 255, 255, 0.94);
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.ob-input--mono {
    font-family: var(--font-receipt);
}

.ob-input::placeholder {
    color: rgba(255, 255, 255, 0.34);
    font-weight: 400;
}

.ob-input:focus-visible {
    border-color: color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 25%);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.14);
    background: rgba(255, 255, 255, 0.07);
}

.ob-input:disabled {
    opacity: 0.65;
    cursor: not-allowed;
    background: rgba(255, 255, 255, 0.025);
}

.ob-input--error {
    border-color: rgba(251, 113, 133, 0.65);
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

.ob-sbp-note {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.6rem 0.85rem;
    margin-bottom: 1.05rem;
    border-radius: 8px;
    background: rgba(255, 178, 239, 0.06);
    border: 1px solid rgba(255, 178, 239, 0.16);
    font-size: 0.82rem;
    line-height: 1.35;
    color: rgba(238, 236, 255, 0.86);
}

.ob-sbp-note__icon {
    flex-shrink: 0;
    font-size: 0.95rem;
    color: var(--color-base-1, #ffb2ef);
}

.ob-phone-box {
    display: flex;
    align-items: center;
    min-height: 46px;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 8px;
    overflow: hidden;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.ob-phone-box:focus-within {
    border-color: color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 25%);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.14);
    background: rgba(255, 255, 255, 0.07);
}

.ob-phone-box--error {
    border-color: rgba(251, 113, 133, 0.65);
}

.ob-phone-box--disabled {
    opacity: 0.65;
    cursor: not-allowed;
    background: rgba(255, 255, 255, 0.025);
}

.ob-phone-prefix {
    flex-shrink: 0;
    padding: 0 0.75rem 0 0.9rem;
    font-family: var(--font-receipt);
    font-size: 1rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.85);
    border-right: 1px solid rgba(255, 255, 255, 0.12);
    line-height: 1.4;
    user-select: none;
}

.ob-phone-input {
    flex: 1;
    min-width: 0;
    width: 100%;
    box-sizing: border-box;
    padding: 0.65rem 0.9rem 0.65rem 0.75rem;
    background: transparent;
    border: none;
    outline: none;
    font-family: var(--font-receipt);
    font-size: 1rem;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.94);
    letter-spacing: 0.02em;
}

.ob-phone-input::placeholder {
    color: rgba(255, 255, 255, 0.34);
    font-weight: 400;
}

.ob-phone-input:disabled {
    cursor: not-allowed;
}

.ob-bank-trigger {
    width: 100%;
    box-sizing: border-box;
    min-height: 46px;
    padding: 0.55rem 0.9rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 8px;
    font-size: 1rem;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.94);
    cursor: pointer;
    text-align: left;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
}

.ob-bank-trigger:hover:not(:disabled) {
    border-color: rgba(255, 255, 255, 0.24);
    background: rgba(255, 255, 255, 0.07);
}

.ob-bank-trigger--open,
.ob-bank-trigger:focus-visible {
    outline: none;
    border-color: color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 25%);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.14);
}

.ob-bank-trigger:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.ob-bank-trigger__content {
    display: flex;
    align-items: center;
    gap: 0.65rem;
    min-width: 0;
    flex: 1;
}

.ob-bank-trigger__icon,
.ob-bank-trigger__fallback {
    width: 24px;
    height: 24px;
    border-radius: 6px;
    flex-shrink: 0;
}

.ob-bank-trigger__icon {
    object-fit: cover;
    display: block;
}

.ob-bank-trigger__fallback {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 178, 239, 0.16);
    border: 1px solid rgba(255, 178, 239, 0.3);
    color: #ffb2ef;
    font-size: 0.78rem;
    font-weight: 700;
}

.ob-bank-trigger__name {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ob-bank-trigger__placeholder {
    color: rgba(255, 255, 255, 0.38);
}

.ob-bank-trigger__caret {
    flex-shrink: 0;
    color: rgba(255, 255, 255, 0.45);
    font-size: 0.9rem;
}

.ob-error {
    margin: 0;
    font-size: 0.82rem;
    color: #fda4af;
}

.ob-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
    padding-top: 0.25rem;
}

.ob-btn {
    min-height: 44px;
    padding: 0.7rem 1.35rem;
    border-radius: 8px;
    font-size: 0.92rem;
    font-weight: 600;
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
    background: color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 86%);
    border: 1px solid color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 45%);
    color: #ffffff;
}

.ob-btn--primary:hover:not(:disabled) {
    background: color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 76%);
    border-color: color-mix(in srgb, var(--color-base-1, #ffb2ef), transparent 25%);
}

.ob-btn--primary:focus-visible,
.ob-btn--secondary:focus-visible {
    outline: 2px solid var(--color-base-1, #ffb2ef);
    outline-offset: 2px;
}

.ob-btn--secondary {
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: rgba(240, 240, 255, 0.9);
}

.ob-btn--secondary:hover:not(:disabled) {
    background: rgba(255, 255, 255, 0.12);
    border-color: rgba(255, 255, 255, 0.25);
    color: #ffffff;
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

    .ob-actions {
        flex-direction: column;
        align-items: stretch;
    }

    .ob-btn {
        width: 100%;
    }
}

/* ── Bank Picker Modal ─────────────────────────────────────── */
.ob-bank-modal {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-height: 0;
    overflow: hidden;
    padding: 1.2rem 1.25rem 1.35rem;
    color: #ffffff;
}

.ob-bank-modal__header {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding-bottom: 0.9rem;
    margin-bottom: 0.75rem;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}

.ob-bank-modal__title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
}

.ob-bank-modal__close {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.04);
    color: rgba(255, 255, 255, 0.7);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.ob-bank-modal__close:hover {
    background: rgba(255, 255, 255, 0.1);
    color: #ffffff;
}

.ob-bank-modal__close:focus-visible {
    outline: 2px solid var(--color-base-1, #ffb2ef);
    outline-offset: 2px;
}

.ob-bank-modal__list {
    --scrollbar-thumb: rgba(255, 178, 239, 0.28);
    --scrollbar-track: transparent;
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: var(--scrollbar-thumb) var(--scrollbar-track);
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    padding-inline-end: 0.2rem;
}

@supports not (scrollbar-color: auto) {
    .ob-bank-modal__list {
        scrollbar-width: auto;
    }

    .ob-bank-modal__list::-webkit-scrollbar {
        width: 6px;
    }

    .ob-bank-modal__list::-webkit-scrollbar-track {
        background: var(--scrollbar-track);
    }

    .ob-bank-modal__list::-webkit-scrollbar-thumb {
        background: var(--scrollbar-thumb);
        border-radius: 999px;
    }
}

.ob-bank-option {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.8rem;
    padding: 0.65rem 0.85rem;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.07);
    color: rgba(245, 245, 255, 0.92);
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    text-align: left;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}

.ob-bank-option:hover {
    background: rgba(255, 255, 255, 0.07);
    border-color: rgba(255, 178, 239, 0.25);
}

.ob-bank-option:focus-visible {
    outline: 2px solid var(--color-base-1, #ffb2ef);
    outline-offset: 1px;
}

.ob-bank-option--active {
    background: rgba(255, 178, 239, 0.12);
    border-color: rgba(255, 178, 239, 0.42);
    color: #ffffff;
}

.ob-bank-option__icon,
.ob-bank-option__fallback {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    flex-shrink: 0;
}

.ob-bank-option__icon {
    object-fit: cover;
    display: block;
}

.ob-bank-option__fallback {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 178, 239, 0.16);
    border: 1px solid rgba(255, 178, 239, 0.3);
    color: #ffb2ef;
    font-size: 0.9rem;
    font-weight: 700;
}

.ob-bank-option__name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.ob-bank-option__check {
    flex-shrink: 0;
    color: var(--color-base-1, #ffb2ef);
    font-size: 1.05rem;
}
</style>
