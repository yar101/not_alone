<script setup>
import { ref, computed, watch, onMounted, onUnmounted, h } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SiteModal from '@/Components/Site/SiteModal.vue';
import AppSelect from '@/Components/AppSelect.vue';
import TransactionLedger from '@/Components/Wallet/TransactionLedger.vue';
import HoldDetailsModal from '@/Components/Wallet/HoldDetailsModal.vue';
import axios from 'axios';
import { extractErrorMessage } from '@/Utils/error';
import { formatMoney } from '@/Utils/money';
import { ElNotification, ElIcon } from 'element-plus';
import {
    Wallet,
    WalletFilled,
    Lock,
    Coin,
    Plus,
    Upload,
    TopRight,
    ArrowLeft,
    ArrowRight,
    Clock,
    Tickets,
    Check,
    CircleCheckFilled,
    Close,
    CircleCloseFilled,
    WarningFilled,
    RefreshRight,
    StarFilled,
} from '@element-plus/icons-vue';

const props = defineProps({
    wallet: {
        type: Object,
        required: true,
    },
    transactions: {
        type: Object,
        default: () => ({ data: [], prev_page_url: null, next_page_url: null }),
    },
    displayTransactions: {
        type: Array,
        default: () => [],
    },
    activeFilter: {
        type: String,
        default: 'all',
    },
    isIdol: {
        type: Boolean,
        default: false,
    },
    canWithdraw: {
        type: Boolean,
        default: false,
    },
    withdrawalFeePercent: {
        type: Number,
        default: 0,
    },
    holdMinutes: {
        type: Number,
        default: 60,
    },
    minPayoutThreshold: {
        type: Number,
        default: 2300,
    },
    taxStatus: {
        type: String,
        default: 'none',
    },
    isPayoutReady: {
        type: Boolean,
        default: false,
    },
    payoutPhone: {
        type: String,
        default: null,
    },
    sbpBankId: {
        type: String,
        default: null,
    },
    sbpBankName: {
        type: String,
        default: null,
    },
});

const page = usePage();
const pageTitle = computed(() => (props.isIdol ? 'Финансы' : 'Платежи'));
const currentWallet = ref({ ...props.wallet });

watch(
    () => props.wallet,
    (newWallet) => {
        if (newWallet) {
            currentWallet.value = { ...newWallet };
        }
    },
    { deep: true }
);

function onWalletUpdated(e) {
    if (e.detail) {
        const prevPink = Number(currentWallet.value.pink_balance || 0);
        const hasPink = e.detail.pink_balance !== undefined;
        const newPink = hasPink ? Number(e.detail.pink_balance) : prevPink;
        const pinkDiff = newPink - prevPink;

        currentWallet.value = {
            ...currentWallet.value,
            pink_balance: hasPink ? newPink : currentWallet.value.pink_balance,
            pink_held_balance: e.detail.pink_held_balance !== undefined ? Number(e.detail.pink_held_balance) : currentWallet.value.pink_held_balance,
            pink_total_balance: e.detail.pink_total_balance !== undefined ? Number(e.detail.pink_total_balance) : currentWallet.value.pink_total_balance,
        };

        const isIdolUser = Boolean(props.isIdol || page.props.auth?.user?.is_idol);
        if (isIdolUser && e.detail.pink_held_balance !== undefined) {
            holdRefreshKey.value += 1;
        }
        if (isIdolUser && Math.abs(pinkDiff) > 0.001) {
            const isPlus = pinkDiff > 0;
            showWalletToast({
                type: isPlus ? 'deposit' : 'admin',
                title: 'Заработок обновлён',
                message: `${isPlus ? '+' : '−'}${formatMoney(Math.abs(pinkDiff))} ₽`,
            });
        }
    }
    router.reload({
        only: ['transactions', 'displayTransactions'],
        preserveScroll: true,
        preserveState: true,
    });
}

let userEchoChannel = null;

onMounted(() => {
    window.addEventListener('notalone:wallet-updated', onWalletUpdated);
    const userId = page.props.auth?.user?.id;
    if (window.Echo && userId) {
        userEchoChannel = window.Echo.private(`App.Models.User.${userId}`)
            .listen('.wallet.updated', (data) => {
                onWalletUpdated({
                    detail: {
                        pink_balance: data.pink_balance,
                        pink_held_balance: data.pink_held_balance,
                        pink_total_balance: data.pink_total_balance,
                    },
                });
            });
    }
});

onUnmounted(() => {
    window.removeEventListener('notalone:wallet-updated', onWalletUpdated);
    userEchoChannel?.stopListening('.wallet.updated');
});

// ── Navigation View ──────────────────────────────────────────
const getInitialView = () => {
    if (!props.isIdol) return 'history';
    if (typeof window === 'undefined') return 'overview';
    const params = new URLSearchParams(window.location.search);
    const tabParam = params.get('tab') || params.get('view');
    if (tabParam === 'history' || params.has('cursor') || (params.has('filter') && params.get('filter') !== 'all')) {
        return 'history';
    }
    return 'overview';
};

const activeView = ref(getInitialView()); // 'overview' | 'history'
const actionTab = ref('withdraw');
const showHoldModal = ref(false);
const holdRefreshKey = ref(0);

function refreshWalletState() {
    router.reload({
        only: ['wallet', 'transactions', 'displayTransactions', 'auth'],
        preserveScroll: true,
        preserveState: true,
    });
}

function setView(view) {
    activeView.value = view;
    if (typeof window !== 'undefined') {
        const url = new URL(window.location.href);
        if (view === 'history') {
            url.searchParams.set('tab', 'history');
        } else {
            url.searchParams.delete('tab');
            url.searchParams.delete('view');
            url.searchParams.delete('page');
            url.searchParams.delete('cursor');
            url.searchParams.delete('filter');
        }
        const state = (typeof history !== 'undefined' && history.state) || {};
        if (state.page) {
            state.page.url = url.pathname + url.search;
        }
        window.history.replaceState(state, '', url.pathname + url.search);
    }
}

function getPaginationUrl(url) {
    if (!url) return null;
    try {
        const origin = typeof window !== 'undefined' ? window.location.origin : 'http://localhost';
        const parsed = new URL(url, origin);
        parsed.searchParams.set('tab', 'history');
        return parsed.pathname + parsed.search;
    } catch {
        return url;
    }
}

function syncViewFromUrl() {
    activeView.value = getInitialView();
}

onMounted(() => {
    window.addEventListener('popstate', syncViewFromUrl);
});

onUnmounted(() => {
    window.removeEventListener('popstate', syncViewFromUrl);
});

// ── History Filter ───────────────────────────────────────────
const activeHistoryTab = ref(props.activeFilter || 'all');

watch(
    () => props.activeFilter,
    (newFilter) => {
        if (newFilter) {
            activeHistoryTab.value = newFilter;
        }
    }
);

function setHistoryFilter(tabId) {
    if (activeHistoryTab.value === tabId && activeView.value === 'history') return;
    activeHistoryTab.value = tabId;
    activeView.value = 'history';

    router.get(
        route('wallet.show'),
        { tab: 'history', filter: tabId },
        { preserveState: true, preserveScroll: true, replace: true }
    );
}

const historyTabs = computed(() => {
    const tabs = [
        { id: 'all', label: 'Все' },
        { id: 'orders', label: 'Заказы' },
        { id: 'packs', label: 'Контент' },
    ];
    if (page.props.features?.donations) {
        tabs.push({ id: 'donations', label: 'Поддержка' });
    }
    if (props.isIdol) {
        tabs.push({ id: 'holds', label: 'Заморозки' });
        tabs.push({ id: 'withdrawal', label: 'Вывод' });
    }
    return tabs;
});

const historyTabOptions = computed(() => {
    return historyTabs.value.map(tab => ({
        value: tab.id,
        label: tab.label,
    }));
});

const filteredTransactions = computed(() => {
    return props.displayTransactions || [];
});

const annualYear = ref(new Date().getFullYear());
const annualSummary = ref(null);
const annualLoading = ref(false);
const annualYears = computed(() => {
    const y = new Date().getFullYear();
    return [y, y - 1];
});

async function loadAnnualSummary() {
    if (!props.isIdol) return;
    annualLoading.value = true;
    try {
        const { data } = await axios.get(route('wallet.annual-summary', annualYear.value));
        annualSummary.value = data;
    } finally {
        annualLoading.value = false;
    }
}

watch(annualYear, loadAnnualSummary);
onMounted(() => {
    if (props.isIdol) loadAnnualSummary();
});

// ── Wallet Toast (Glassmorphism) ─────────────────────────────
function showWalletToast({
    title,
    message,
    type = 'deposit', // 'deposit' | 'withdraw' | 'hold' | 'payout' | 'refund' | 'admin' | 'danger' | 'warning'
    iconComp,
    duration = 4500,
}) {
    let defaultIcon = Coin;
    let iconClass = `icon--${type}`;

    if (type === 'deposit') {
        defaultIcon = Coin;
        iconClass = 'icon--deposit';
    } else if (type === 'withdraw') {
        defaultIcon = Wallet;
        iconClass = 'icon--withdraw';
    } else if (type === 'hold') {
        defaultIcon = Lock;
        iconClass = 'icon--hold';
    } else if (type === 'payout') {
        defaultIcon = Check;
        iconClass = 'icon--payout';
    } else if (type === 'refund') {
        defaultIcon = RefreshRight;
        iconClass = 'icon--refund';
    } else if (type === 'admin') {
        defaultIcon = TopRight;
        iconClass = 'icon--admin';
    } else if (type === 'danger') {
        defaultIcon = CircleCloseFilled;
        iconClass = 'icon--danger';
    } else if (type === 'warning') {
        defaultIcon = WarningFilled;
        iconClass = 'icon--warning';
    }

    const finalIcon = iconComp || defaultIcon;

    ElNotification({
        duration,
        position: 'top-right',
        offset: 70,
        customClass: type === 'warning' ? 'app-notif app-notif--warn' : 'app-notif',
        showClose: true,
        message: h('div', { class: 'app-notif__body' }, [
            h('div', { class: `app-notif__icon ${iconClass}` }, [
                h(ElIcon, null, { default: () => h(finalIcon) }),
            ]),
            h('div', { class: 'app-notif__text' }, [
                h('p', { class: 'app-notif__title' }, title),
                ...(message ? [h('p', { class: 'app-notif__msg' }, message)] : []),
            ]),
        ]),
    });
}

// ── Formatters ───────────────────────────────────────────────
function formatInteger(val) {
    return Number(val || 0).toLocaleString('ru-RU', {
        maximumFractionDigits: 0,
    });
}
</script>

<template>
    <Head :title="pageTitle" />
    <AppLayout>
        <div class="wallet-viewport" :class="{ 'wallet-viewport--history': activeView === 'history' }">
            <!-- Background Ambient Lighting -->
            <div class="wallet-ambient ambient-blue" />

            <div class="wallet-wrapper">
                <!-- Top Navigation & View Switcher -->
                <div class="wallet-topbar">
                    <div class="wallet-brand">
                        <h1 class="wallet-brand__title">
                            <el-icon class="wallet-brand__title-icon"><Wallet /></el-icon>
                            <span>{{ pageTitle }}</span>
                        </h1>
                    </div>

                    <!-- 2 Main Tabs (Idol): Balance Overview vs History; Client sees History directly -->
                    <div v-if="isIdol" class="wallet-views">
                        <button
                            type="button"
                            class="wallet-view-btn"
                            :class="{ 'wallet-view-btn--active': activeView === 'overview' }"
                            @click="setView('overview')"
                        >
                            <el-icon class="wallet-view-btn__icon"><Wallet /></el-icon>
                            <span>Счёт</span>
                        </button>

                        <button
                            type="button"
                            class="wallet-view-btn"
                            :class="{ 'wallet-view-btn--active': activeView === 'history' }"
                            @click="setView('history')"
                        >
                            <el-icon class="wallet-view-btn__icon"><Tickets /></el-icon>
                            <span>История</span>
                        </button>
                    </div>
                </div>

                <!-- ════════════ VIEW 1: IDOL EARNINGS OVERVIEW ════════════ -->
                <div v-if="isIdol && activeView === 'overview'" class="wallet-overview">
                    <div class="wallet-section-header">
                        <div class="wallet-section-title">
                            <span>Счёт заработка (₽)</span>
                        </div>
                    </div>

                    <div class="wallet-cards-grid">
                        <!-- Idol Card 1: Available -->
                        <div
                            class="wcard wcard--pink-available"
                            aria-label="Карточка: Заработанный баланс"
                        >
                            <div class="wcard__watermark wcard__watermark--pink">
                                <i class="fa-solid fa-ruble-sign"></i>
                            </div>
                            <div class="wcard__top">
                                <div class="wcard__badge wcard__badge--pink">
                                    <el-icon class="wcard__badge-icon"><WalletFilled /></el-icon>
                                    Доход
                                </div>
                            </div>
                            <div class="wcard__amount-row">
                                <span class="wcard__amount wcard__amount--pink">
                                    {{ formatMoney(currentWallet.pink_balance) }} ₽
                                </span>
                            </div>
                        </div>

                        <!-- Idol Card 2: Frozen / Held -->
                        <button
                            type="button"
                            class="wcard wcard--pink-frozen wcard--button"
                            :class="{ 'wcard--active': showHoldModal }"
                            aria-label="Карточка: В удержании — открыть список заказов"
                            @click="showHoldModal = true"
                        >
                            <div class="wcard__watermark wcard__watermark--blue">
                                <i class="fa-solid fa-clock"></i>
                            </div>
                            <div class="wcard__top">
                                <div class="wcard__badge wcard__badge--blue">
                                    <el-icon class="wcard__badge-icon"><Clock /></el-icon>
                                    В удержании
                                </div>
                                <span class="wcard__details-cta" aria-hidden="true">
                                    <span>Детали</span>
                                    <el-icon class="wcard__details-cta-icon"><ArrowRight /></el-icon>
                                </span>
                            </div>
                            <div class="wcard__amount-row">
                                <span class="wcard__amount wcard__amount--blue">
                                    {{ formatMoney(currentWallet.pink_held_balance) }} ₽
                                </span>
                            </div>
                        </button>
                    </div>

                    <!-- Deactivated Wallet Warning Banner -->
                    <div v-if="currentWallet && currentWallet.is_active === false" class="wallet-deactivated-banner">
                        <el-icon class="wallet-deactivated-banner__icon"><CircleCloseFilled /></el-icon>
                        <div class="wallet-deactivated-banner__content">
                            <span class="wallet-deactivated-banner__title">Счёт деактивирован</span>
                            <span class="wallet-deactivated-banner__text">Финансовые операции временно недоступны. Обратитесь в службу поддержки для уточнения статуса.</span>
                        </div>
                    </div>

                    <!-- Withdraw Panel (Idol Only) -->
                    <div
                        class="wallet-action-box wallet-action-box--withdraw"
                        :class="{ 'wallet-action-box--ready': taxStatus === 'self_employed' && isPayoutReady }"
                    >
                        <div class="wallet-withdraw-section">
                            <!-- Gate: Self-Employed Not Verified -->
                            <div v-if="taxStatus !== 'self_employed' || !isPayoutReady" class="wallet-onboarding-callout">
                                <div class="wallet-onboarding-callout__inner">
                                    <div class="wallet-onboarding-callout__icon">
                                        <el-icon><WarningFilled /></el-icon>
                                    </div>
                                    <div class="wallet-onboarding-callout__body">
                                        <h4 class="wallet-onboarding-callout__title">Подключите самозанятость для вывода</h4>
                                        <div class="wallet-onboarding-callout__actions">
                                            <Link href="/profile/idol-onboarding" class="wallet-onboarding-btn">
                                                <span>Подключить</span>
                                                <el-icon class="wallet-onboarding-btn__icon"><TopRight /></el-icon>
                                            </Link>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Payout Ready -->
                            <article v-else class="wallet-se-card" aria-label="Статус самозанятого">
                                <header class="wallet-se-card__header">
                                    <div class="wallet-se-card__identity">
                                        <div class="wallet-se-card__icon" aria-hidden="true">
                                            <el-icon><CircleCheckFilled /></el-icon>
                                        </div>
                                        <h3 class="wallet-se-card__title">Статус самозанятого подключён</h3>
                                    </div>
                                    <Link href="/profile/idol-onboarding" class="wallet-autopayout-edit-link">
                                        <span>Реквизиты</span>
                                        <el-icon class="wallet-autopayout-edit-link__icon" aria-hidden="true"><TopRight /></el-icon>
                                    </Link>
                                </header>

                                <div v-if="currentWallet.chargeback_debt > 0" class="wallet-se-debt">
                                    <el-icon class="wallet-se-debt__icon" aria-hidden="true"><WarningFilled /></el-icon>
                                    <span>Задолженность: −{{ formatMoney(currentWallet.chargeback_debt) }} ₽</span>
                                </div>
                            </article>
                        </div>
                    </div>
                </div>

                <!-- ════════════ VIEW 2: TRANSACTIONS HISTORY ════════════ -->
                <div v-else class="wallet-history">
                    <!-- Filter Tabs Bar -->
                    <div class="wallet-history-nav">
                        <!-- Desktop Tabs -->
                        <div class="wallet-history-tabs wallet-history-tabs--desktop">
                            <button
                                v-for="tab in historyTabs"
                                :key="tab.id"
                                type="button"
                                class="wallet-htab"
                                :class="{ 'wallet-htab--active': activeHistoryTab === tab.id }"
                                @click="setHistoryFilter(tab.id)"
                            >
                                {{ tab.label }}
                            </button>
                        </div>

                        <!-- Mobile Dropdown Select -->
                        <div class="wallet-history-select-wrap wallet-history-select--mobile">
                            <AppSelect
                                :model-value="activeHistoryTab"
                                :options="historyTabOptions"
                                class="wallet-app-select"
                                @update:model-value="setHistoryFilter"
                            />
                        </div>
                    </div>

                    <!-- Empty State -->
                    <div v-if="!filteredTransactions.length" class="wallet-empty-state">
                        <div class="wallet-empty-icon">
                            <el-icon><Tickets /></el-icon>
                        </div>
                        <h3 class="wallet-empty-title">Операции не найдены</h3>
                        <p class="wallet-empty-text">
                            {{ activeHistoryTab === 'all'
                                ? (isIdol ? 'В разделе «Финансы» пока нет завершённых операций.' : 'История платежей и возвратов пока пуста.')
                                : 'В выбранной категории операций записей не обнаружено.' }}
                        </p>
                        <button
                            v-if="isIdol"
                            type="button"
                            class="wallet-empty-btn"
                            @click="setView('overview')"
                        >
                            <el-icon class="wallet-empty-btn__icon"><Wallet /></el-icon>
                            <span>Перейти к счёту</span>
                        </button>
                        <Link
                            v-else
                            :href="route('users.catalog')"
                            class="wallet-empty-btn"
                        >
                            <span>Перейти в каталог</span>
                        </Link>
                    </div>

                    <!-- Transaction Table / Ledger -->
                    <div v-else class="wallet-history__scroll">
                        <TransactionLedger :transactions="filteredTransactions" />
                    </div>

                    <!-- Pagination -->
                    <div v-if="transactions.prev_page_url || transactions.next_page_url" class="wallet-pagination">
                        <Link
                            v-if="transactions.prev_page_url"
                            :href="getPaginationUrl(transactions.prev_page_url)"
                            preserve-scroll
                            preserve-state
                            class="wallet-page-link"
                        >
                            <el-icon class="wallet-page-link__icon"><ArrowLeft /></el-icon>
                            <span>Назад</span>
                        </Link>
                        <span
                            v-else
                            class="wallet-page-link wallet-page-link--disabled"
                            aria-disabled="true"
                        >
                            <el-icon class="wallet-page-link__icon"><ArrowLeft /></el-icon>
                            <span>Назад</span>
                        </span>

                        <Link
                            v-if="transactions.next_page_url"
                            :href="getPaginationUrl(transactions.next_page_url)"
                            preserve-scroll
                            preserve-state
                            class="wallet-page-link"
                        >
                            <span>Вперёд</span>
                            <el-icon class="wallet-page-link__icon"><ArrowRight /></el-icon>
                        </Link>
                        <span
                            v-else
                            class="wallet-page-link wallet-page-link--disabled"
                            aria-disabled="true"
                        >
                            <span>Вперёд</span>
                            <el-icon class="wallet-page-link__icon"><ArrowRight /></el-icon>
                        </span>
                    </div>
                </div>

                <!-- Годовая сводка выплат (п. 7.4 Оферты, 422-ФЗ) -->
            <div v-if="isIdol" class="mt-6 rounded-2xl border border-white/10 bg-white/[0.03] p-5 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-base font-semibold text-white">Годовая сводка выплат (422-ФЗ)</h3>
                        <p class="text-xs text-white/60">Самоконтроль лимита НПД 2 400 000 ₽ в год (п. 7.4 Агентской оферты)</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            id="annual-summary-year"
                            v-model.number="annualYear"
                            name="annual_year"
                            aria-label="Год сводки выплат"
                            class="rounded-lg border border-white/15 bg-black/40 px-3 py-1.5 text-xs text-white"
                        >
                            <option v-for="y in annualYears" :key="y" :value="y">{{ y }} год</option>
                        </select>
                        <a
                            :href="route('wallet.annual-summary.csv', annualYear)"
                            class="rounded-lg border border-white/15 px-3 py-1.5 text-xs text-white/90 hover:bg-white/10"
                        >
                            Скачать CSV
                        </a>
                        <a
                            :href="route('wallet.annual-summary.pdf', annualYear)"
                            class="rounded-lg bg-pink-300 px-3 py-1.5 text-xs font-semibold text-zinc-950 hover:bg-pink-200"
                        >
                            Скачать PDF
                        </a>
                    </div>
                </div>
                <div v-if="annualLoading" class="mt-3 text-xs text-white/50">Загрузка сводки…</div>
                <div v-else-if="annualSummary" class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                    <div class="rounded-xl border border-white/10 bg-black/25 p-3">
                        <div class="text-white/55">Начислено за {{ annualSummary.year }} г.</div>
                        <div class="mt-1 text-base font-bold text-white">{{ formatMoney(annualSummary.totals.accrued_net) }} ₽</div>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-black/25 p-3">
                        <div class="text-white/55">Выплачено по СБП</div>
                        <div class="mt-1 text-base font-bold text-emerald-300">{{ formatMoney(annualSummary.totals.withdrawals) }} ₽</div>
                    </div>
                    <div class="rounded-xl border border-white/10 bg-black/25 p-3">
                        <div class="text-white/55">Использовано лимита НПД</div>
                        <div class="mt-1 text-base font-bold text-pink-200">{{ String(annualSummary.totals.npd_limit_used_percent).replace('.', ',') }}%</div>
                    </div>
                </div>
            </div>
            </div>
        </div>

        <HoldDetailsModal
            v-if="isIdol"
            :show="showHoldModal"
            :pink-held-balance="Number(currentWallet.pink_held_balance || 0)"
            :hold-minutes="holdMinutes"
            :refresh-key="holdRefreshKey"
            @close="showHoldModal = false"
            @refresh-wallet="refreshWalletState"
        />
    </AppLayout>
</template>

<style scoped>
/* ── Viewport & Canvas ─────────────────────────────────────── */
.wallet-viewport {
    position: relative;
    min-height: calc(100vh - 72px);
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.wallet-viewport--history {
    height: calc(100dvh - 60px - var(--impersonate-banner-height, 0px));
    min-height: 0;
}

.wallet-viewport--history .wallet-wrapper {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    padding-bottom: 1.5rem;
}

.wallet-viewport--history .wallet-topbar {
    flex-shrink: 0;
}

.wallet-ambient {
    position: absolute;
    pointer-events: none;
    z-index: 0;
    border-radius: 50%;
    filter: blur(80px);
}

.ambient-pink {
    display: none;
}

.ambient-blue {
    top: 180px;
    right: 8%;
    width: 400px;
    height: 400px;
    background: radial-gradient(circle, rgba(100, 210, 255, 0.08) 0%, transparent 70%);
}

.wallet-wrapper {
    position: relative;
    z-index: 1;
    max-width: 960px;
    width: 100%;
    margin: 0 auto;
    padding: 1.5rem 1.25rem calc(4.5rem + env(safe-area-inset-bottom));
}

/* ── Topbar & Main Tabs Switcher ──────────────────────────── */
.wallet-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.wallet-brand {
    display: flex;
    align-items: center;
}

.wallet-brand__title {
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    font-size: 1.55rem;
    font-weight: 800;
    color: rgba(245, 245, 255, 0.98);
    margin: 0;
    line-height: 1.2;
    letter-spacing: -0.015em;
}

.wallet-brand__title-icon {
    font-size: 1.5rem;
    color: var(--color-base-1, #ffb2ef);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    filter: drop-shadow(0 2px 6px rgba(255, 178, 239, 0.3));
}

.wallet-views {
    display: flex;
    background: rgba(255, 178, 239, 0.05);
    border: 1px solid rgba(255, 178, 239, 0.14);
    border-radius: 8px;
    padding: 3px;
    gap: 3px;
}

.wallet-view-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.45rem 0.95rem;
    font-size: 0.84rem;
    font-weight: 600;
    border-radius: 6px;
    border: none;
    background: transparent;
    color: rgba(255, 178, 239, 0.65);
    cursor: pointer;
    transition: all 0.15s ease;
}

.wallet-view-btn__icon {
    font-size: 1.15rem;
}

.wallet-view-btn:hover {
    color: #ffffff;
}

.wallet-view-btn--active {
    background: rgba(255, 178, 239, 0.18);
    color: var(--color-base-1);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
}

.wallet-view-badge {
    font-family: var(--font-receipt);
    font-size: 0.72rem;
    padding: 0.1rem 0.45rem;
    border-radius: 9999px;
    background: rgba(255, 178, 239, 0.15);
    color: var(--color-base-1);
}

/* ── 2 Compact Balance Cards ──────────────────────────────── */
.wallet-cards-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1.25rem;
    margin-bottom: 1.25rem;
}

.wcard {
    position: relative;
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border-radius: 14px;
    padding: 1.3rem 1.45rem;
    box-shadow: 0 8px 30px rgba(0, 0, 0, 0.45), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    overflow: hidden;
    user-select: none;
    -webkit-tap-highlight-color: transparent;
    transition: border-color 0.25s ease, box-shadow 0.25s ease;
}

.wcard--button {
    width: 100%;
    text-align: left;
    font: inherit;
    color: inherit;
    cursor: pointer;
}

.wcard--button:focus-visible {
    outline: 2px solid rgba(56, 189, 248, 0.85);
    outline-offset: 2px;
}

.wcard__details-cta {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem 0.65rem;
    border-radius: 8px;
    background: rgba(56, 189, 248, 0.14);
    border: 1px solid rgba(56, 189, 248, 0.34);
    color: #7dd3fc;
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.02em;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease, transform 0.2s ease;
}

.wcard__details-cta-icon {
    font-size: 0.95rem;
    transition: transform 0.2s ease;
}

@media (hover: hover) and (pointer: fine) {
    .wcard--pink-frozen:hover .wcard__details-cta {
        background: rgba(56, 189, 248, 0.22);
        border-color: rgba(56, 189, 248, 0.55);
        color: #ffffff;
    }

    .wcard--pink-frozen:hover .wcard__details-cta-icon {
        transform: translateX(2px);
    }
}

.wcard--available {
    background: radial-gradient(circle at 95% 90%, rgba(56, 189, 248, 0.12) 0%, transparent 60%),
                linear-gradient(135deg, rgba(12, 18, 32, 0.78) 0%, rgba(7, 11, 20, 0.88) 100%);
    border: 1px solid rgba(56, 189, 248, 0.26);
}

.wcard--pink-available {
    background: radial-gradient(circle at 95% 90%, rgba(244, 114, 182, 0.14) 0%, transparent 60%),
                linear-gradient(135deg, rgba(28, 12, 22, 0.78) 0%, rgba(18, 7, 14, 0.88) 100%);
    border: 1px solid rgba(244, 114, 182, 0.28);
}

.wcard--pink-frozen {
    background: radial-gradient(circle at 95% 90%, rgba(56, 189, 248, 0.14) 0%, transparent 60%),
                linear-gradient(135deg, rgba(12, 18, 32, 0.78) 0%, rgba(7, 11, 20, 0.88) 100%);
    border: 1px solid rgba(56, 189, 248, 0.28);
}

@media (hover: hover) and (pointer: fine) {
    .wcard--available:hover {
        border-color: rgba(56, 189, 248, 0.48);
        box-shadow: 0 10px 36px rgba(0, 0, 0, 0.5), 0 0 24px rgba(56, 189, 248, 0.16);
    }

    .wcard--pink-available:hover {
        border-color: rgba(244, 114, 182, 0.48);
        box-shadow: 0 10px 36px rgba(0, 0, 0, 0.5), 0 0 24px rgba(244, 114, 182, 0.18);
    }

    .wcard--pink-frozen:hover {
        border-color: rgba(56, 189, 248, 0.48);
        box-shadow: 0 10px 36px rgba(0, 0, 0, 0.5), 0 0 24px rgba(56, 189, 248, 0.18);
    }
}

.wcard--available.wcard--active {
    border-color: rgba(56, 189, 248, 0.52);
    box-shadow: 0 10px 36px rgba(0, 0, 0, 0.5), 0 0 24px rgba(56, 189, 248, 0.2);
}

.wcard--pink-available.wcard--active {
    border-color: rgba(244, 114, 182, 0.55);
    box-shadow: 0 10px 36px rgba(0, 0, 0, 0.5), 0 0 24px rgba(244, 114, 182, 0.22);
}

.wcard--pink-frozen.wcard--active {
    border-color: rgba(56, 189, 248, 0.55);
    box-shadow: 0 10px 36px rgba(0, 0, 0, 0.5), 0 0 24px rgba(56, 189, 248, 0.22);
}

.wcard:hover,
.wcard:active {
    transform: none !important;
}

/* Watermark silhouettes with scale + rotation micro-interactions */
.wcard__watermark {
    position: absolute;
    right: -10px;
    bottom: -15px;
    font-size: 6.5rem;
    line-height: 1;
    pointer-events: none;
    transform-origin: center center;
    transform: rotate(-12deg) scale(1);
    transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), color 0.3s ease;
    z-index: 0;
}

.wcard__watermark--blue {
    color: rgba(56, 189, 248, 0.08);
}

.wcard__watermark--pink {
    color: rgba(244, 114, 182, 0.08);
}

.wcard__watermark--orange {
    color: rgba(251, 146, 60, 0.08);
}

.wcard:hover .wcard__watermark,
.wcard:active .wcard__watermark,
.wcard.wcard--active .wcard__watermark {
    transform: rotate(-4deg) scale(1.15);
}

.wcard--available:hover .wcard__watermark--blue,
.wcard--available:active .wcard__watermark--blue,
.wcard--available.wcard--active .wcard__watermark--blue {
    color: rgba(56, 189, 248, 0.14);
}

.wcard--pink-available:hover .wcard__watermark--pink,
.wcard--pink-available:active .wcard__watermark--pink,
.wcard--pink-available.wcard--active .wcard__watermark--pink {
    color: rgba(244, 114, 182, 0.14);
}

.wcard--pink-frozen:hover .wcard__watermark--orange,
.wcard--pink-frozen:active .wcard__watermark--orange,
.wcard--pink-frozen.wcard--active .wcard__watermark--orange {
    color: rgba(251, 146, 60, 0.14);
}

.wcard__top {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0.95rem;
}

.wcard__badge {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    line-height: 1;
    text-transform: uppercase;
    padding: 0;
    background: transparent;
    border: none;
}

.wcard__badge--blue {
    color: #38bdf8;
}

.wcard__badge--pink {
    color: #f472b6;
}

.wcard__badge--orange {
    color: #fb923c;
}

.wcard__badge-icon {
    font-size: 1.3rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transform-origin: center center;
    transition: transform 0.35s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.wcard:hover .wcard__badge-icon,
.wcard:active .wcard__badge-icon,
.wcard.wcard--active .wcard__badge-icon {
    transform: scale(1.22) rotate(12deg);
}

.wcard__amount-row {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 0;
}

.wcard__amount {
    font-family: var(--font-receipt);
    font-size: 1.85rem;
    font-weight: 800;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
    letter-spacing: -0.02em;
}

.wcard__amount--blue {
    color: #38bdf8;
    text-shadow: 0 0 20px rgba(56, 189, 248, 0.3);
}

.wcard__amount--pink {
    color: #f472b6;
    text-shadow: 0 0 20px rgba(244, 114, 182, 0.35);
}

.wcard__amount--orange {
    color: #fb923c;
    text-shadow: 0 0 20px rgba(251, 146, 60, 0.35);
}

.wcard__currency {
    font-family: var(--font-receipt);
    font-size: 1.2rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.4);
}

/* ── Section Headers & Dual Account Controls ──────────────── */
.wallet-section-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0.85rem;
    padding: 0 0.25rem;
}

.wallet-section-title {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    font-size: 0.95rem;
    font-weight: 700;
    color: rgba(255, 255, 255, 0.92);
    letter-spacing: -0.01em;
}

.wallet-section-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.wallet-pill-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.4rem 0.85rem;
    font-size: 0.8rem;
    font-weight: 600;
    border-radius: 9999px;
    background: rgba(244, 114, 182, 0.12);
    border: 1px solid rgba(244, 114, 182, 0.28);
    color: #f472b6;
    cursor: pointer;
    transition: all 0.2s ease;
}

.wallet-pill-btn:hover {
    background: rgba(244, 114, 182, 0.22);
    border-color: rgba(244, 114, 182, 0.45);
    color: #ffffff;
}

/* ── Financial Actions Panel ──────────────────────────────── */
.wallet-action-box {
    position: relative;
    background: rgba(14, 10, 24, 0.7);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border: 1px solid rgba(56, 189, 248, 0.22);
    border-radius: 12px;
    padding: 1.35rem 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    overflow: hidden;
    transition: border-color 0.2s ease;
}

.wallet-action-box--withdraw {
    border-color: rgba(244, 114, 182, 0.24);
}

.wallet-action-box::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 1px;
    background: linear-gradient(90deg, transparent 0%, rgba(100, 210, 255, 0.45) 50%, transparent 100%);
    pointer-events: none;
    transition: background 0.2s ease;
}

.wallet-action-box--withdraw::before {
    background: linear-gradient(90deg, transparent 0%, rgba(244, 114, 182, 0.45) 50%, transparent 100%);
}

/* Idol subtabs */
.wallet-role-tabs {
    display: flex;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 6px;
    padding: 3px;
    gap: 3px;
    margin-bottom: 1.15rem;
    width: fit-content;
}

.wallet-role-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.35rem 0.85rem;
    font-size: 0.82rem;
    font-weight: 600;
    border-radius: 4px;
    border: none;
    background: transparent;
    color: rgba(220, 220, 255, 0.6);
    cursor: pointer;
    transition: all 0.15s ease;
}

.wallet-role-tab--active {
    background: rgba(255, 178, 239, 0.15);
    color: var(--color-base-1);
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
}

.wallet-role-tab--active-deposit {
    background: rgba(56, 189, 248, 0.16);
    border: 1px solid rgba(56, 189, 248, 0.38);
    color: #7dd3fc;
    box-shadow: 0 1px 6px rgba(56, 189, 248, 0.16);
}

.wallet-role-tab--active-withdraw {
    background: rgba(244, 114, 182, 0.18);
    border: 1px solid rgba(244, 114, 182, 0.38);
    color: #f9a8d4;
    box-shadow: 0 1px 6px rgba(244, 114, 182, 0.16);
}

.wallet-action-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 0.95rem;
}

.wallet-action-title {
    font-size: 0.95rem;
    font-weight: 700;
    color: rgba(240, 240, 255, 0.95);
}

.wallet-action-available {
    font-size: 0.82rem;
    color: rgba(220, 220, 255, 0.5);
}

.wallet-action-available strong {
    font-family: var(--font-receipt);
    color: #4cde8f;
}

/* Form row */
.wallet-action-form {
    display: flex;
    gap: 0.75rem;
    align-items: center;
}

.wallet-input-container {
    position: relative;
    flex: 1;
    min-width: 0;
}

.wallet-glass-input {
    width: 100%;
    box-sizing: border-box;
    height: 44px;
    padding: 0 2rem 0 1rem;
    font-family: var(--font-receipt);
    font-size: 0.98rem;
    font-weight: 600;
    background: rgba(10, 7, 20, 0.7);
    border: 1px solid rgba(255, 178, 239, 0.2);
    border-radius: 8px;
    color: #ffffff;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    -moz-appearance: textfield;
}

.wallet-glass-input::-webkit-outer-spin-button,
.wallet-glass-input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

.wallet-glass-input:focus {
    border-color: var(--color-base-1);
    box-shadow: 0 0 0 3px rgba(255, 178, 239, 0.15);
}

.wallet-input-currency,
.wallet-input-currency-coin {
    position: absolute;
    right: 0.85rem;
    top: 50%;
    transform: translateY(-50%);
    font-family: var(--font-receipt);
    font-size: 0.95rem;
    font-weight: 700;
    color: rgba(255, 255, 255, 0.4);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}

.wallet-secondary-btn {
    padding: 0.65rem 1.2rem;
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 8px;
    color: rgba(255, 255, 255, 0.8);
    font-weight: 600;
    font-size: 0.85rem;
    cursor: pointer;
    transition: all 0.2s ease;
}

.wallet-secondary-btn:hover {
    background: rgba(255, 255, 255, 0.14);
    color: #fff;
}

.wallet-primary-btn {
    height: 44px;
    padding: 0 1.5rem;
    font-size: 0.86rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    border-radius: 8px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    white-space: nowrap;
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    transition: all 0.2s ease;
}

.wallet-primary-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
    transform: none !important;
    box-shadow: none !important;
}

.wallet-primary-btn--deposit {
    background: linear-gradient(135deg, rgba(100, 210, 255, 0.16) 0%, rgba(56, 189, 248, 0.09) 100%);
    border: 1px solid rgba(100, 210, 255, 0.38);
    color: #7dd3fc;
    font-weight: 700;
    letter-spacing: 0.04em;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.15);
}

.wallet-primary-btn--deposit:hover:not(:disabled) {
    background: linear-gradient(135deg, rgba(100, 210, 255, 0.24) 0%, rgba(56, 189, 248, 0.14) 100%);
    border-color: rgba(100, 210, 255, 0.58);
    color: #ffffff;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.2);
}

.wallet-primary-btn--withdraw {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.16) 0%, rgba(244, 114, 182, 0.09) 100%);
    border: 1px solid rgba(255, 178, 239, 0.38);
    color: var(--color-base-1, #ffb2ef);
    font-weight: 700;
    letter-spacing: 0.04em;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.15);
}

.wallet-primary-btn--withdraw:hover:not(:disabled) {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.24) 0%, rgba(244, 114, 182, 0.14) 100%);
    border-color: rgba(255, 178, 239, 0.58);
    color: #ffffff;
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.2);
}

/* Fee and net amounts below action form */
.wallet-fee-info {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    flex-wrap: wrap;
    margin-top: 0.6rem;
    font-size: 0.82rem;
    color: rgba(255, 255, 255, 0.55);
    line-height: 1.4;
}

.wallet-fee-info__item {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.wallet-fee-info__val {
    color: rgba(255, 255, 255, 0.9);
    font-weight: 600;
}

.wallet-fee-info__sub {
    color: rgba(255, 255, 255, 0.45);
    font-weight: 400;
}

.wallet-fee-info__dot {
    color: rgba(255, 255, 255, 0.25);
}

.wallet-fee-info__highlight {
    font-weight: 600;
    font-family: var(--font-receipt);
}

.wallet-fee-info__highlight--deposit {
    color: #34d399;
}

.wallet-fee-info__highlight--withdraw {
    color: #f472b6;
}

/* ── VIEW 2: History Ledger ───────────────────────────────── */
.wallet-history {
    position: relative;
    display: flex;
    flex-direction: column;
    flex: 0 1 auto;
    min-height: 0;
    max-height: 100%;
    background: rgba(14, 10, 24, 0.7);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 178, 239, 0.14);
    border-radius: 12px;
    padding: 1.25rem 1.5rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.08);
}

.wallet-history-nav {
    flex-shrink: 0;
    display: flex;
    justify-content: flex-start;
    margin-bottom: 1.15rem;
}

.wallet-history__scroll {
    --scrollbar-thumb: rgba(255, 178, 239, 0.35);
    --scrollbar-track: transparent;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    scrollbar-gutter: stable;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: var(--scrollbar-thumb) var(--scrollbar-track);
    padding-inline-end: 0.25rem;
}

@supports not (scrollbar-color: auto) {
    .wallet-history__scroll {
        scrollbar-width: auto;
    }

    .wallet-history__scroll::-webkit-scrollbar {
        width: 6px;
    }

    .wallet-history__scroll::-webkit-scrollbar-track {
        background: var(--scrollbar-track);
    }

    .wallet-history__scroll::-webkit-scrollbar-thumb {
        background: var(--scrollbar-thumb);
        border-radius: 999px;
    }
}

.wallet-history-tabs--desktop {
    display: flex;
}

.wallet-history-select--mobile {
    display: none;
}

.wallet-history-select-wrap {
    width: 100%;
}

.wallet-app-select {
    width: 100% !important;
    min-height: 42px !important;
    border-radius: 8px !important;
    background: rgba(255, 178, 239, 0.05) !important;
    border: 1px solid rgba(255, 178, 239, 0.2) !important;
    color: #ffffff !important;
    font-size: 0.92rem !important;
    font-weight: 600 !important;
    padding: 0.55rem 0.85rem !important;
    box-sizing: border-box !important;
    transition: all 0.2s ease !important;
}

.wallet-app-select:hover {
    border-color: rgba(255, 178, 239, 0.4) !important;
    background: rgba(255, 178, 239, 0.08) !important;
}

.wallet-app-select.app-select--open {
    border-color: rgba(255, 178, 239, 0.6) !important;
    box-shadow: 0 0 12px rgba(255, 178, 239, 0.2) !important;
}

.wallet-history-tabs {
    display: flex;
    background: rgba(255, 178, 239, 0.04);
    border: 1px solid rgba(255, 178, 239, 0.12);
    border-radius: 6px;
    padding: 3px;
    gap: 2px;
}

.wallet-htab {
    background: transparent;
    border: none;
    color: rgba(255, 178, 239, 0.6);
    font-size: 0.82rem;
    font-weight: 600;
    padding: 0.35rem 0.75rem;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.15s ease;
    white-space: nowrap;
}

.wallet-htab:hover {
    color: #ffffff;
}

.wallet-htab--active {
    background: rgba(255, 178, 239, 0.16);
    color: var(--color-base-1);
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.2);
}

/* Empty State */
.wallet-empty-state {
    text-align: center;
    padding: 3rem 1rem;
}

.wallet-empty-icon {
    width: 54px;
    height: 54px;
    border-radius: 50%;
    margin: 0 auto 1rem;
    background: rgba(255, 178, 239, 0.06);
    border: 1px solid rgba(255, 178, 239, 0.15);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    color: rgba(255, 178, 239, 0.5);
}

.wallet-empty-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: rgba(240, 240, 255, 0.9);
    margin: 0 0 0.35rem 0;
}

.wallet-empty-text {
    font-size: 0.84rem;
    color: rgba(220, 220, 255, 0.45);
    max-width: 380px;
    margin: 0 auto 1.25rem;
    line-height: 1.4;
}

.wallet-empty-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 1.1rem;
    font-size: 0.82rem;
    font-weight: 700;
    border-radius: 6px;
    background: rgba(255, 178, 239, 0.12);
    border: 1px solid rgba(255, 178, 239, 0.3);
    color: var(--color-base-1);
    cursor: pointer;
    transition: all 0.15s ease;
}

.wallet-empty-btn__icon {
    font-size: 1.05rem;
}

.wallet-empty-btn:hover {
    background: rgba(255, 178, 239, 0.2);
    color: #ffffff;
}

/* Pagination */
.wallet-pagination {
    flex-shrink: 0;
    display: flex;
    justify-content: center;
    gap: 0.5rem;
    margin-top: 1.1rem;
    flex-wrap: wrap;
}

.wallet-page-link {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-family: var(--font-receipt);
    padding: 0.42rem 0.85rem;
    font-size: 0.82rem;
    font-weight: 600;
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 178, 239, 0.16);
    color: rgba(235, 235, 255, 0.85);
    text-decoration: none;
    transition: all 0.15s ease;
}

.wallet-page-link__icon {
    font-size: 1.05rem;
}

.wallet-page-link:hover:not(.wallet-page-link--disabled) {
    background: rgba(255, 178, 239, 0.1);
    color: #ffffff;
}

.wallet-page-link--active {
    background: rgba(255, 178, 239, 0.2);
    border-color: var(--color-base-1);
    color: var(--color-base-1);
}

.wallet-page-link--disabled {
    opacity: 0.35;
    pointer-events: none;
}

/* ── Responsiveness ───────────────────────────────────────── */
@media (max-width: 860px) {
    .wallet-history-tabs--desktop {
        display: none;
    }

    .wallet-history-select--mobile {
        display: block;
        width: 100%;
    }
}

@media (max-width: 768px) {
    .wallet-wrapper {
        padding: 1rem 0.75rem calc(5rem + env(safe-area-inset-bottom));
    }

    .wallet-topbar {
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 1.15rem;
        margin-bottom: 1.25rem;
    }

    .wallet-brand {
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
    }

    .wallet-brand__title {
        font-size: 1.4rem;
    }

    .wallet-brand__title-icon {
        font-size: 1.35rem;
    }

    .wallet-views {
        width: 100%;
    }

    .wallet-view-btn {
        flex: 1;
        justify-content: center;
        height: 42px;
    }

    .wallet-cards-grid {
        gap: 0.75rem;
        margin-bottom: 1rem;
    }

    .wcard {
        padding: 1.15rem 1.15rem;
    }

    .wcard__watermark {
        font-size: 5.2rem;
        right: -8px;
        bottom: -10px;
    }

    .wallet-action-box {
        padding: 1.25rem 1rem;
    }

    .wallet-role-tabs {
        width: 100%;
        display: flex;
        box-sizing: border-box;
        margin-bottom: 1.2rem;
    }

    .wallet-role-tab {
        flex: 1;
        justify-content: center;
        text-align: center;
        height: 40px;
        font-size: 0.86rem;
    }

    .wallet-action-header {
        justify-content: center;
        text-align: center;
        margin-bottom: 1.1rem;
    }

    .wallet-action-title {
        text-align: center;
        font-size: 1rem;
    }

    .wallet-action-form {
        flex-direction: column;
        align-items: stretch;
        width: 100%;
        gap: 0.85rem;
    }

    .wallet-input-container {
        width: 100%;
        flex: none;
    }

    .wallet-glass-input {
        width: 100%;
        box-sizing: border-box;
        height: 46px;
        font-size: 1rem;
    }

    .wallet-primary-btn {
        width: 100%;
        height: 46px;
        justify-content: center;
        font-size: 0.92rem;
    }

    .wallet-viewport--history .wallet-wrapper {
        padding-bottom: calc(1.25rem + env(safe-area-inset-bottom));
    }

    .wallet-history {
        padding: 1rem 0.75rem;
    }

    .wallet-fee-info {
        justify-content: center;
        font-size: 0.78rem;
        margin-top: 0.65rem;
        text-align: center;
    }
}

.wallet-deactivated-banner {
    display: flex;
    align-items: center;
    gap: 0.85rem;
    padding: 0.85rem 1.25rem;
    background: rgba(239, 68, 68, 0.12);
    border: 1px solid rgba(239, 68, 68, 0.35);
    border-radius: 14px;
    margin-bottom: 1.25rem;
    color: #fca5a5;
}

.wallet-deactivated-banner__icon {
    font-size: 1.5rem;
    color: #ef4444;
    flex-shrink: 0;
}

.wallet-deactivated-banner__content {
    display: flex;
    flex-direction: column;
    gap: 0.2rem;
}

.wallet-deactivated-banner__title {
    font-weight: 600;
    font-size: 0.95rem;
    color: #fff;
}

.wallet-deactivated-banner__text {
    font-size: 0.85rem;
    color: rgba(254, 202, 202, 0.9);
    line-height: 1.35;
}

.wallet-onboarding-callout {
    position: relative;
}

.wallet-onboarding-callout__inner {
    display: flex;
    align-items: center;
    gap: 0.9rem;
}

.wallet-onboarding-callout__icon {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    background: rgba(251, 191, 36, 0.12);
    border: 1px solid rgba(251, 191, 36, 0.28);
    color: #fbbf24;
}

.wallet-onboarding-callout__body {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.wallet-onboarding-callout__title {
    margin: 0;
    font-size: 0.94rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
    line-height: 1.3;
}

.wallet-onboarding-callout__actions {
    flex-shrink: 0;
}

.wallet-action-box--ready {
    padding: 0.95rem 1.35rem;
    background: radial-gradient(circle at 96% 8%, rgba(52, 211, 153, 0.1) 0%, transparent 52%),
                linear-gradient(135deg, rgba(16, 26, 24, 0.72) 0%, rgba(14, 10, 24, 0.86) 100%);
    border-color: rgba(52, 211, 153, 0.3);
}

@media (max-width: 768px) {
    .wallet-action-box--ready {
        padding: 0.85rem 0.9rem;
    }
}

.wallet-action-box--ready::before {
    background: linear-gradient(90deg, transparent 0%, rgba(52, 211, 153, 0.6) 50%, transparent 100%);
}

.wallet-se-card {
    container-type: inline-size;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.wallet-se-card__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: nowrap;
    gap: 0.75rem;
}

.wallet-se-card__identity {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-width: 0;
    flex: 1;
}

.wallet-se-card__icon {
    width: 38px;
    height: 38px;
    flex-shrink: 0;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.4rem;
    color: #34d399;
    background: rgba(52, 211, 153, 0.14);
    border: 1px solid rgba(52, 211, 153, 0.35);
}

.wallet-se-card__title {
    margin: 0;
    font-size: 0.96rem;
    font-weight: 700;
    color: #ecfdf5;
    line-height: 1.3;
    letter-spacing: -0.01em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.wallet-autopayout-edit-link {
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
    gap: 0.35rem;
    padding: 0.44rem 0.85rem;
    border-radius: 8px;
    background: rgba(244, 114, 182, 0.14);
    border: 1px solid rgba(244, 114, 182, 0.36);
    color: #fbcfe8;
    font-size: 0.82rem;
    font-weight: 600;
    text-decoration: none;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.wallet-autopayout-edit-link__icon {
    font-size: 1.05rem;
}

.wallet-autopayout-edit-link:hover {
    background: rgba(244, 114, 182, 0.24);
    border-color: rgba(244, 114, 182, 0.54);
    color: #ffffff;
}

.wallet-autopayout-edit-link:focus-visible {
    outline: 2px solid rgba(244, 114, 182, 0.9);
    outline-offset: 2px;
}

.wallet-se-debt {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    align-self: flex-start;
    padding: 0.4rem 0.75rem;
    border-radius: 8px;
    background: rgba(244, 63, 94, 0.12);
    border: 1px solid rgba(244, 63, 94, 0.35);
    color: #fecdd3;
    font-size: 0.8rem;
    font-weight: 600;
}

.wallet-se-debt__icon {
    font-size: 1.05rem;
}

.wallet-onboarding-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 0.95rem;
    font-size: 0.82rem;
    font-weight: 700;
    border-radius: 8px;
    background: rgba(244, 114, 182, 0.14);
    border: 1px solid rgba(244, 114, 182, 0.34);
    color: #f9a8d4;
    cursor: pointer;
    transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.wallet-onboarding-btn__icon {
    font-size: 1.05rem;
}

.wallet-onboarding-btn:hover {
    background: rgba(244, 114, 182, 0.24);
    border-color: rgba(244, 114, 182, 0.52);
    color: #ffffff;
}

.wallet-onboarding-btn:focus-visible {
    outline: 2px solid rgba(244, 114, 182, 0.9);
    outline-offset: 2px;
}

@container (max-width: 440px) {
    .wallet-se-card__header {
        gap: 0.45rem;
    }

    .wallet-se-card__identity {
        gap: 0.5rem;
    }

    .wallet-se-card__icon {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        font-size: 1.15rem;
    }

    .wallet-se-card__title {
        font-size: 0.78rem;
    }

    .wallet-autopayout-edit-link {
        padding: 0.34rem 0.55rem;
        font-size: 0.75rem;
    }

    .wallet-autopayout-edit-link__icon {
        font-size: 0.95rem;
    }
}

@media (forced-colors: active) {
    .wallet-action-box--ready,
    .wallet-se-card__icon,
    .wallet-autopayout-edit-link {
        border: 1px solid CanvasText;
    }
}
</style>
