<script setup>
import { ref, computed, watch, onUnmounted } from 'vue';
import axios from 'axios';
import SiteModal from '@/Components/Site/SiteModal.vue';
import CoinIcon from '@/Components/Common/CoinIcon.vue';
import { formatMoney } from '@/Utils/money';
import { extractErrorMessage } from '@/Utils/error';
import { ElIcon } from 'element-plus';
import { Lock, Clock, WarningFilled, Loading, ArrowRight } from '@element-plus/icons-vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    pinkHeldBalance: {
        type: Number,
        default: 0,
    },
    holdMinutes: {
        type: Number,
        default: 60,
    },
    refreshKey: {
        type: Number,
        default: 0,
    },
});

const emit = defineEmits(['close', 'refresh-wallet']);

const loading = ref(false);
const errorMsg = ref('');
const orders = ref([]);
const withdrawals = ref([]);
const serverHoldMinutes = ref(props.holdMinutes);
const serverHeldBalance = ref(null);
const clockOffsetMs = ref(0);
const nowTick = ref(Date.now());

let tickTimer = null;
let overduePollTimer = null;
let overduePollAttempts = 0;

const effectiveHoldMinutes = computed(() => serverHoldMinutes.value || props.holdMinutes || 60);
const displayTotal = computed(() => (
    serverHeldBalance.value !== null ? serverHeldBalance.value : Number(props.pinkHeldBalance || 0)
));

function formatMinutes(m) {
    if (!m) return '60 минут';
    const n = Math.abs(Math.round(m));
    const mod10 = n % 10;
    const mod100 = n % 100;
    if (mod100 >= 11 && mod100 <= 19) return `${n} минут`;
    if (mod10 === 1) return `${n} минуту`;
    if (mod10 >= 2 && mod10 <= 4) return `${n} минуты`;
    return `${n} минут`;
}

function getTimerState(holdEndsAt) {
    if (!holdEndsAt) return null;
    const endMs = new Date(holdEndsAt).getTime();
    if (Number.isNaN(endMs)) return null;

    const diffMs = endMs - (nowTick.value + clockOffsetMs.value);
    if (diffMs <= 0) {
        return { expired: true, text: 'Зачисляется...' };
    }

    const totalSec = Math.ceil(diffMs / 1000);
    const hours = Math.floor(totalSec / 3600);
    const mins = Math.floor((totalSec % 3600) / 60);
    const secs = totalSec % 60;

    const pad = (n) => String(n).padStart(2, '0');
    const timeStr = hours > 0
        ? `${hours}:${pad(mins)}:${pad(secs)}`
        : `${pad(mins)}:${pad(secs)}`;

    return { expired: false, text: timeStr };
}

const hasExpiredOrder = computed(() => orders.value.some((item) => {
    if (item.is_disputed || !item.hold_ends_at) return false;
    const res = getTimerState(item.hold_ends_at);
    return Boolean(res?.expired);
}));

function startTicking() {
    stopTicking();
    nowTick.value = Date.now();
    tickTimer = setInterval(() => {
        nowTick.value = Date.now();
    }, 1000);
}

function stopTicking() {
    if (tickTimer) {
        clearInterval(tickTimer);
        tickTimer = null;
    }
    if (overduePollTimer) {
        clearTimeout(overduePollTimer);
        overduePollTimer = null;
    }
}

function scheduleOverduePoll() {
    if (overduePollTimer || !props.show || !hasExpiredOrder.value || overduePollAttempts >= 6) {
        return;
    }
    overduePollTimer = setTimeout(async () => {
        overduePollTimer = null;
        if (!props.show || !hasExpiredOrder.value) return;
        overduePollAttempts++;
        const prevCount = orders.value.length;
        await fetchHolds({ silent: true });
        if (orders.value.length !== prevCount) {
            emit('refresh-wallet');
        }
        if (hasExpiredOrder.value && overduePollAttempts < 6) {
            scheduleOverduePoll();
        }
    }, 5000);
}

async function fetchHolds({ silent = false } = {}) {
    if (!silent) {
        loading.value = true;
        errorMsg.value = '';
    }
    try {
        const { data } = await axios.get(route('wallet.holds'));
        orders.value = Array.isArray(data.orders) ? data.orders : [];
        withdrawals.value = Array.isArray(data.withdrawals) ? data.withdrawals : [];
        if (data.hold_minutes) {
            serverHoldMinutes.value = Number(data.hold_minutes);
        }
        if (data.pink_held_balance !== undefined) {
            serverHeldBalance.value = Number(data.pink_held_balance);
        }
        if (data.server_now) {
            const srvMs = new Date(data.server_now).getTime();
            if (!Number.isNaN(srvMs)) {
                clockOffsetMs.value = srvMs - Date.now();
            }
        }
        if (hasExpiredOrder.value) {
            scheduleOverduePoll();
        }
    } catch (e) {
        if (!silent) {
            errorMsg.value = extractErrorMessage(e, 'Не удалось загрузить данные о холде');
        }
    } finally {
        if (!silent) {
            loading.value = false;
        }
    }
}

watch(
    () => props.show,
    (isOpen) => {
        if (isOpen) {
            overduePollAttempts = 0;
            startTicking();
            fetchHolds();
        } else {
            stopTicking();
        }
    },
    { immediate: true }
);

watch(
    () => props.refreshKey,
    () => {
        if (props.show) {
            fetchHolds({ silent: true });
        }
    }
);

watch(hasExpiredOrder, (expired) => {
    if (expired && props.show) {
        scheduleOverduePoll();
    }
});

onUnmounted(() => {
    stopTicking();
});

function openOrder(orderId) {
    emit('close');
    if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent('notalone:open-order', { detail: orderId }));
    }
}
</script>

<template>
    <SiteModal
        :show="show"
        variant="pink"
        compact
        fill
        no-padding
        max-width="min(820px, 92vw)"
        no-history
        @close="emit('close')"
    >
        <div
            class="hold-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="hold-modal-title"
        >
            <!-- Compact Header -->
            <div class="hold-modal__header">
                <div class="hold-modal__header-left">
                    <div class="hold-modal__icon">
                        <el-icon><Lock /></el-icon>
                    </div>
                    <div class="hold-modal__heading-group">
                        <h2 id="hold-modal-title" class="hold-modal__title">Средства в холде</h2>
                        <p class="hold-modal__note">
                            Оплата за завершённый заказ резервируется на {{ formatMinutes(effectiveHoldMinutes) }}, после чего поступает на доступный баланс.
                        </p>
                    </div>
                </div>

                <div class="hold-modal__amount-box">
                    <span class="hold-modal__amount-label">Итого в холде</span>
                    <div class="hold-modal__amount">
                        <span>{{ formatMoney(displayTotal) }}</span>
                        <CoinIcon color="pink" size="sm" />
                    </div>
                </div>
            </div>

            <div class="hold-modal__divider" />

            <!-- Loading -->
            <div v-if="loading" class="hold-modal__state">
                <el-icon class="is-loading hold-modal__spinner"><Loading /></el-icon>
                <span>Загрузка операций...</span>
            </div>

            <!-- Error -->
            <div v-else-if="errorMsg" class="hold-modal__state hold-modal__state--error">
                <p class="hold-modal__error-text">{{ errorMsg }}</p>
                <button type="button" class="hold-modal__retry-btn" @click="fetchHolds()">
                    Повторить
                </button>
            </div>

            <!-- Empty -->
            <div v-else-if="orders.length === 0 && withdrawals.length === 0" class="hold-modal__empty">
                <div class="hold-modal__empty-icon">
                    <el-icon><Clock /></el-icon>
                </div>
                <p class="hold-modal__empty-title">Сейчас нет средств в холде</p>
                <p class="hold-modal__empty-sub">
                    После завершения заказа начисления появятся здесь с таймером до разморозки.
                </p>
            </div>

            <!-- Content -->
            <div v-else class="hold-modal__body">
                <ul v-if="orders.length > 0" role="list" class="hold-list">
                    <li v-for="item in orders" :key="item.tx_id" class="hold-list__li">
                        <component
                            :is="item.conversation_id ? 'button' : 'div'"
                            :type="item.conversation_id ? 'button' : undefined"
                            class="hold-item"
                            :class="{
                                'hold-item--interactive': Boolean(item.conversation_id),
                                'hold-item--disputed': item.is_disputed,
                            }"
                            @click="item.conversation_id ? openOrder(item.id) : undefined"
                        >
                            <div class="hold-item__top">
                                <div class="hold-item__title-row">
                                    <span class="hold-item__order-num">Заказ #{{ item.id }}</span>
                                    <span class="hold-item__customer">· {{ item.customer_name }}</span>
                                </div>

                                <div class="hold-item__amount-col">
                                    <div class="hold-item__net">
                                        <span>+{{ formatMoney(item.net_payout) }}</span>
                                        <CoinIcon color="pink" size="xs" />
                                    </div>
                                </div>
                            </div>

                            <div v-if="item.services?.length" class="hold-item__services">
                                <span
                                    v-for="(srv, idx) in item.services"
                                    :key="idx"
                                    class="hold-service-pill"
                                >
                                    {{ srv }}
                                </span>
                            </div>

                            <div class="hold-item__footer">
                                <div class="hold-item__bottom">
                                    <span
                                        v-if="item.is_disputed"
                                        class="hold-badge hold-badge--disputed"
                                    >
                                        <el-icon><WarningFilled /></el-icon>
                                        <span>Спор</span>
                                    </span>
                                    <span
                                        v-else-if="getTimerState(item.hold_ends_at)"
                                        class="hold-badge"
                                        :class="getTimerState(item.hold_ends_at).expired ? 'hold-badge--releasing' : 'hold-badge--timer'"
                                    >
                                        <el-icon><Clock /></el-icon>
                                        <span class="hold-badge__time">
                                            {{ getTimerState(item.hold_ends_at).expired
                                                ? getTimerState(item.hold_ends_at).text
                                                : `Осталось ${getTimerState(item.hold_ends_at).text}` }}
                                        </span>
                                    </span>

                                    <span v-if="item.conversation_id" class="hold-item__chat-hint">
                                        <span>Открыть чат</span>
                                        <el-icon><ArrowRight /></el-icon>
                                    </span>
                                </div>
                            </div>
                        </component>
                    </li>
                </ul>

                <!-- Pending SBP withdrawals if any -->
                <div v-if="withdrawals.length > 0" class="hold-withdrawals">
                    <div class="hold-withdrawals__heading">Выплаты в обработке (СБП)</div>
                    <ul role="list" class="hold-list">
                        <li v-for="w in withdrawals" :key="w.tx_id" class="hold-list__li">
                            <div class="hold-item">
                                <div class="hold-item__top">
                                    <div class="hold-item__title-row">
                                        <span class="hold-item__order-num">{{ w.description }}</span>
                                    </div>
                                    <div class="hold-item__amount-col">
                                        <div class="hold-item__net hold-item__net--cyan">
                                            <span>{{ formatMoney(w.amount) }}</span>
                                            <CoinIcon color="pink" size="xs" />
                                        </div>
                                    </div>
                                </div>
                                <div class="hold-item__footer">
                                    <div class="hold-item__bottom">
                                        <span class="hold-badge hold-badge--bank">
                                            <el-icon><Clock /></el-icon>
                                            <span>В банке (СБП)</span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="hold-modal__actions">
                <button type="button" class="hold-modal__close-btn" @click="emit('close')">
                    Закрыть
                </button>
            </div>
        </div>
    </SiteModal>
</template>

<style scoped>
.hold-modal {
    position: relative;
    flex: 1;
    min-height: 0;
    overflow: hidden;
    padding: 1.35rem 1.5rem 1.75rem;
    color: #ffffff;
    display: flex;
    flex-direction: column;
}

.hold-modal__header {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1.25rem;
    margin-bottom: 0.95rem;
}

.hold-modal__header-left {
    display: flex;
    align-items: center;
    gap: 0.9rem;
    min-width: 0;
}

.hold-modal__icon {
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    background: rgba(251, 146, 60, 0.14);
    border: 1px solid rgba(251, 146, 60, 0.3);
    color: #fb923c;
}

.hold-modal__heading-group {
    min-width: 0;
}

.hold-modal__title {
    font-size: 1.12rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
    margin: 0 0 0.2rem 0;
    line-height: 1.25;
}

.hold-modal__note {
    font-size: 0.79rem;
    line-height: 1.4;
    color: rgba(220, 220, 255, 0.65);
    margin: 0;
}

.hold-modal__amount-box {
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    padding: 0.5rem 0.85rem;
    border-radius: 10px;
    background: rgba(251, 146, 60, 0.08);
    border: 1px solid rgba(251, 146, 60, 0.22);
}

.hold-modal__amount-label {
    font-size: 0.68rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: rgba(253, 186, 116, 0.8);
    margin-bottom: 0.1rem;
}

.hold-modal__amount {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    font-family: var(--font-receipt);
    font-size: 1.45rem;
    font-weight: 800;
    color: #fb923c;
    letter-spacing: -0.02em;
    font-variant-numeric: tabular-nums;
    line-height: 1.15;
}

.hold-modal__divider {
    flex-shrink: 0;
    height: 1px;
    background: radial-gradient(circle, rgba(251, 146, 60, 0.32) 0%, rgba(255, 178, 239, 0.06) 80%, transparent 100%);
    margin: 0 0 1rem 0;
}

.hold-modal__state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.65rem;
    padding: 2.25rem 1rem;
    color: rgba(220, 220, 255, 0.65);
    font-size: 0.88rem;
    text-align: center;
}

.hold-modal__spinner {
    font-size: 1.5rem;
    color: #fb923c;
}

.hold-modal__error-text {
    color: #fda4af;
    margin: 0;
}

.hold-modal__retry-btn {
    padding: 0.45rem 1rem;
    border-radius: 8px;
    background: rgba(255, 178, 239, 0.14);
    border: 1px solid rgba(255, 178, 239, 0.3);
    color: #ffb2ef;
    font-size: 0.84rem;
    font-weight: 600;
    cursor: pointer;
}

.hold-modal__empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 2rem 1rem;
    margin-bottom: 1rem;
    background: rgba(255, 255, 255, 0.025);
    border: 1px solid rgba(255, 255, 255, 0.06);
    border-radius: 10px;
}

.hold-modal__empty-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, 0.05);
    color: rgba(220, 220, 255, 0.55);
    font-size: 1.1rem;
    margin-bottom: 0.65rem;
}

.hold-modal__empty-title {
    font-size: 0.94rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.9);
    margin: 0 0 0.25rem 0;
}

.hold-modal__empty-sub {
    font-size: 0.8rem;
    color: rgba(220, 220, 255, 0.55);
    margin: 0;
    max-width: 340px;
    line-height: 1.4;
}

.hold-modal__body {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
    gap: 1rem;
    overflow-y: auto;
    padding: 8px 4px 12px 0;
    margin-bottom: 0.85rem;
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 178, 239, 0.25) transparent;
    -webkit-mask-image: linear-gradient(
        to bottom,
        transparent 0%,
        #000 12px,
        #000 calc(100% - 16px),
        transparent 100%
    );
    mask-image: linear-gradient(
        to bottom,
        transparent 0%,
        #000 12px,
        #000 calc(100% - 16px),
        transparent 100%
    );
}

.hold-modal__body::-webkit-scrollbar {
    width: 6px;
}

.hold-modal__body::-webkit-scrollbar-track {
    background: transparent;
}

.hold-modal__body::-webkit-scrollbar-thumb {
    background: rgba(255, 178, 239, 0.22);
    border-radius: 999px;
}

.hold-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}

.hold-list__li {
    margin: 0;
    padding: 0;
}

.hold-item {
    width: 100%;
    text-align: left;
    display: flex;
    flex-direction: column;
    gap: 0.45rem;
    padding: 0.8rem 1rem;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.035);
    border: 1px solid rgba(255, 255, 255, 0.08);
    color: inherit;
    font: inherit;
    transition: background 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
}

.hold-item--disputed {
    background: rgba(251, 113, 133, 0.045);
    border-color: rgba(251, 113, 133, 0.3);
}

.hold-item--interactive {
    cursor: pointer;
}

@media (hover: hover) and (pointer: fine) {
    .hold-item--interactive:hover {
        background: rgba(251, 146, 60, 0.08);
        border-color: rgba(251, 146, 60, 0.38);
        box-shadow: 0 4px 18px rgba(0, 0, 0, 0.28);
    }

    .hold-item--disputed.hold-item--interactive:hover {
        background: rgba(251, 113, 133, 0.09);
        border-color: rgba(251, 113, 133, 0.48);
    }
}

.hold-item--interactive:focus-visible {
    outline: 2px solid rgba(251, 146, 60, 0.9);
    outline-offset: 2px;
}

.hold-item__top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.65rem;
}

.hold-item__title-row {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 0.3rem;
    line-height: 1.3;
    min-width: 0;
}

.hold-item__order-num {
    font-size: 0.92rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
    white-space: nowrap;
}

.hold-item__customer {
    font-size: 0.82rem;
    color: rgba(220, 220, 255, 0.62);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 150px;
}

.hold-item__amount-col {
    flex-shrink: 0;
    text-align: right;
}

.hold-item__net {
    display: inline-flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.3rem;
    font-family: var(--font-receipt);
    font-size: 1.02rem;
    font-weight: 800;
    color: #fb923c;
    font-variant-numeric: tabular-nums;
}

.hold-item__net--cyan {
    color: #38bdf8;
}

.hold-item__services {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
}

.hold-service-pill {
    display: inline-flex;
    align-items: center;
    padding: 0.2rem 0.5rem;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.055);
    border: 1px solid rgba(255, 255, 255, 0.09);
    font-size: 0.75rem;
    line-height: 1.3;
    color: rgba(235, 235, 255, 0.88);
}

.hold-item__footer {
    margin-top: auto;
    display: flex;
    flex-direction: column;
    padding-top: 0.25rem;
}

.hold-item__bottom {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.hold-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.22rem 0.55rem;
    border-radius: 6px;
    font-size: 0.75rem;
    font-weight: 600;
}

.hold-badge__time {
    font-variant-numeric: tabular-nums;
}

.hold-badge--timer {
    background: rgba(251, 146, 60, 0.12);
    border: 1px solid rgba(251, 146, 60, 0.28);
    color: #fdba74;
}

.hold-badge--releasing {
    background: rgba(52, 211, 153, 0.12);
    border: 1px solid rgba(52, 211, 153, 0.28);
    color: #6ee7b7;
}

.hold-badge--disputed {
    background: rgba(251, 113, 133, 0.14);
    border: 1px solid rgba(251, 113, 133, 0.34);
    color: #fda4af;
}

.hold-badge--bank {
    background: rgba(56, 189, 248, 0.12);
    border: 1px solid rgba(56, 189, 248, 0.28);
    color: #7dd3fc;
}

.hold-item__chat-hint {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.75rem;
    font-weight: 600;
    color: rgba(255, 178, 239, 0.82);
}

.hold-withdrawals__heading {
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: rgba(220, 220, 255, 0.5);
    margin-bottom: 0.45rem;
}

.hold-modal__actions {
    flex-shrink: 0;
    display: flex;
    justify-content: center;
    padding-top: 0.25rem;
}

.hold-modal__close-btn {
    width: 100%;
    max-width: 260px;
    height: 40px;
    border-radius: 8px;
    background: rgba(255, 178, 239, 0.12);
    border: 1px solid rgba(255, 178, 239, 0.28);
    color: var(--color-base-1, #ffb2ef);
    font-size: 0.9rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
}

.hold-modal__close-btn:hover {
    background: rgba(255, 178, 239, 0.22);
    color: #ffffff;
    border-color: rgba(255, 178, 239, 0.45);
}

.hold-modal__close-btn:focus-visible {
    outline: 2px solid rgba(255, 178, 239, 0.9);
    outline-offset: 2px;
}

@media (max-width: 768px) {
    .hold-modal {
        padding: 1.2rem 1rem calc(1.75rem + env(safe-area-inset-bottom));
    }

    .hold-modal__header {
        flex-direction: column;
        align-items: stretch;
        gap: 0.75rem;
    }

    .hold-modal__amount-box {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        padding: 0.5rem 0.75rem;
    }

    .hold-modal__amount {
        font-size: 1.25rem;
    }

    .hold-list {
        gap: 0.55rem;
    }

    .hold-modal__close-btn {
        max-width: none;
    }
}
</style>
