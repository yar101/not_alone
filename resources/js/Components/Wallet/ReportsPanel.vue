<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import AppSelect from '@/Components/AppSelect.vue';
import { formatMoney } from '@/Utils/money';
import { extractErrorMessage } from '@/Utils/error';
import {
    ArrowLeft,
    ArrowRight,
    Download,
    Document,
    Calendar,
    RefreshRight,
    WarningFilled,
} from '@element-plus/icons-vue';

const props = defineProps({
    minYear: {
        type: Number,
        default: 2024,
    },
    todayDate: {
        type: String,
        default: '',
    },
    initialPeriod: {
        type: String,
        default: 'year',
    },
    initialValue: {
        type: String,
        default: null,
    },
});

const emit = defineEmits(['update:query']);

const PERIOD_TABS = [
    { id: 'week', label: 'Неделя' },
    { id: 'month', label: 'Месяц' },
    { id: 'year', label: 'Год' },
];

const MONTH_NAMES = [
    'Январь',
    'Февраль',
    'Март',
    'Апрель',
    'Май',
    'Июнь',
    'Июль',
    'Август',
    'Сентябрь',
    'Октябрь',
    'Ноябрь',
    'Декабрь',
];

const fallbackTodayParts = (() => {
    const raw = props.todayDate && /^\d{4}-\d{2}-\d{2}$/.test(props.todayDate)
        ? props.todayDate
        : '';
    if (raw) {
        const [y, m, d] = raw.split('-').map(Number);
        return { y, m, d, iso: raw };
    }
    const now = new Date();
    const y = now.getFullYear();
    const m = now.getMonth() + 1;
    const d = now.getDate();
    return {
        y,
        m,
        d,
        iso: `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`,
    };
})();

const todayParts = computed(() => {
    if (props.todayDate && /^\d{4}-\d{2}-\d{2}$/.test(props.todayDate)) {
        const [y, m, d] = props.todayDate.split('-').map(Number);
        return { y, m, d, iso: props.todayDate };
    }
    return fallbackTodayParts;
});

function normalizeInitialPeriod(val) {
    return ['week', 'month', 'year'].includes(val) ? val : 'year';
}

const activePeriod = ref(normalizeInitialPeriod(props.initialPeriod));
const selectedValue = ref(props.initialValue || null);
const report = ref(null);
const loading = ref(false);
const errorMessage = ref(null);
const hideEmptyDays = ref(false);
const weekInputRef = ref(null);

let abortController = null;
let requestCounter = 0;

const effectiveMinYear = computed(() => {
    const m = Number(report.value?.min_year ?? props.minYear ?? 2024);
    return Math.min(todayParts.value.y, Math.max(2024, m));
});

const maxDate = computed(() => report.value?.max_date || todayParts.value.iso);
const minWeekDate = computed(() => `${effectiveMinYear.value}-01-01`);

const yearOptions = computed(() => {
    const list = [];
    for (let y = todayParts.value.y; y >= effectiveMinYear.value; y--) {
        list.push({ value: String(y), label: `${y} год` });
    }
    return list;
});

const currentMonthKey = computed(() => {
    if (report.value?.period === 'month' && report.value?.period_key) {
        return report.value.period_key;
    }
    if (selectedValue.value && /^\d{4}-\d{2}$/.test(selectedValue.value)) {
        return selectedValue.value;
    }
    return `${todayParts.value.y}-${String(todayParts.value.m).padStart(2, '0')}`;
});

const selectedMonthYear = computed(() => Number(currentMonthKey.value.slice(0, 4)));
const selectedMonthNum = computed(() => Number(currentMonthKey.value.slice(5, 7)));

const monthOptions = computed(() => {
    const maxM = selectedMonthYear.value === todayParts.value.y ? todayParts.value.m : 12;
    const list = [];
    for (let m = 1; m <= maxM; m++) {
        list.push({ value: String(m).padStart(2, '0'), label: MONTH_NAMES[m - 1] });
    }
    return list;
});

const monthYearOptions = computed(() => {
    const list = [];
    for (let y = todayParts.value.y; y >= effectiveMinYear.value; y--) {
        list.push({ value: String(y), label: String(y) });
    }
    return list;
});

const currentYearValue = computed(() => {
    if (report.value?.period === 'year' && report.value?.period_key) {
        return report.value.period_key;
    }
    if (selectedValue.value && /^\d{4}$/.test(selectedValue.value)) {
        return selectedValue.value;
    }
    return String(todayParts.value.y);
});

const currentWeekValue = computed(() => {
    if (report.value?.period === 'week' && report.value?.period_key) {
        return report.value.period_key;
    }
    if (selectedValue.value && /^\d{4}-\d{2}-\d{2}$/.test(selectedValue.value)) {
        return selectedValue.value;
    }
    return todayParts.value.iso;
});

const showDonations = computed(() => Boolean(report.value?.flags?.show_donations));
const showAdjustments = computed(() => Boolean(report.value?.flags?.show_adjustments));

const visibleRows = computed(() => {
    const rows = report.value?.rows || [];
    if (activePeriod.value !== 'year' && hideEmptyDays.value) {
        return rows.filter((row) => row.has_activity);
    }
    return rows;
});

const hasAnyActivityInPeriod = computed(() => {
    const rows = report.value?.rows || [];
    return rows.some((row) => row.has_activity);
});

const npdBarWidth = computed(() => {
    const pct = Number(report.value?.totals?.npd_year_used_percent || 0);
    return `${Math.min(100, Math.max(0, pct))}%`;
});

const npdBarTone = computed(() => {
    const pct = Number(report.value?.totals?.npd_year_used_percent || 0);
    if (pct >= 95) return 'danger';
    if (pct >= 80) return 'warn';
    return 'normal';
});

const exportQueryParams = computed(() => {
    const params = { period: activePeriod.value };
    if (report.value?.period === activePeriod.value && report.value?.period_key) {
        params.value = report.value.period_key;
    } else if (selectedValue.value) {
        params.value = selectedValue.value;
    }
    return params;
});

const csvExportUrl = computed(() => route('wallet.reports.csv', exportQueryParams.value));
const pdfExportUrl = computed(() => route('wallet.reports.pdf', exportQueryParams.value));

function formatSignedMoney(val) {
    const num = Number(val || 0);
    if (num > 0) return `+${formatMoney(num)}`;
    if (num < 0) return `−${formatMoney(Math.abs(num))}`;
    return formatMoney(0);
}

function formatPercent(val) {
    return Number(val || 0).toLocaleString('ru-RU', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function formatDateRu(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    const [y, m, d] = iso.split('-');
    return `${d}.${m}.${y}`;
}

function syncUrl(period, value) {
    emit('update:query', { period, value });
}

async function fetchReport(period, value = null) {
    if (abortController) {
        abortController.abort();
    }
    abortController = new AbortController();
    const reqId = ++requestCounter;

    loading.value = true;
    errorMessage.value = null;

    try {
        const params = { period };
        if (value) {
            params.value = value;
        }
        const { data } = await axios.get(route('wallet.reports'), {
            params,
            signal: abortController.signal,
        });
        if (reqId !== requestCounter) return;

        report.value = data;
        activePeriod.value = data.period;
        selectedValue.value = data.period_key;
        syncUrl(data.period, data.period_key);
    } catch (err) {
        if (axios.isCancel(err) || err?.code === 'ERR_CANCELED') return;
        if (reqId !== requestCounter) return;
        errorMessage.value = extractErrorMessage(err, 'Не удалось загрузить отчёт.');
    } finally {
        if (reqId === requestCounter) {
            loading.value = false;
        }
    }
}

function switchPeriod(period) {
    if (activePeriod.value === period && report.value?.period === period) return;
    activePeriod.value = period;
    selectedValue.value = null;
    if (period === 'year') {
        hideEmptyDays.value = false;
    }
    fetchReport(period, null);
}

function goPrev() {
    const key = report.value?.navigation?.prev_key;
    if (!key) return;
    selectedValue.value = key;
    fetchReport(activePeriod.value, key);
}

function goNext() {
    const key = report.value?.navigation?.next_key;
    if (!key) return;
    selectedValue.value = key;
    fetchReport(activePeriod.value, key);
}

function goCurrent() {
    selectedValue.value = null;
    fetchReport(activePeriod.value, null);
}

function onYearSelect(yearStr) {
    if (!yearStr || yearStr === currentYearValue.value) return;
    selectedValue.value = yearStr;
    fetchReport('year', yearStr);
}

function onMonthSelect(monthStr) {
    if (!monthStr) return;
    const key = `${selectedMonthYear.value}-${monthStr}`;
    if (key === currentMonthKey.value) return;
    selectedValue.value = key;
    fetchReport('month', key);
}

function onMonthYearSelect(yearStr) {
    if (!yearStr) return;
    const y = Number(yearStr);
    const maxM = y === todayParts.value.y ? todayParts.value.m : 12;
    const m = Math.min(selectedMonthNum.value, maxM);
    const key = `${yearStr}-${String(m).padStart(2, '0')}`;
    if (key === currentMonthKey.value) return;
    selectedValue.value = key;
    fetchReport('month', key);
}

function onWeekDateInput(event) {
    const val = event?.target?.value;
    if (!val || !/^\d{4}-\d{2}-\d{2}$/.test(val)) return;
    selectedValue.value = val;
    fetchReport('week', val);
}

function openWeekPicker() {
    const el = weekInputRef.value;
    if (!el) return;
    if (typeof el.showPicker === 'function') {
        try {
            el.showPicker();
            return;
        } catch {
            // Fallback to focus
        }
    }
    el.focus();
    el.click();
}

function retry() {
    fetchReport(activePeriod.value, selectedValue.value);
}

watch(
    () => [props.initialPeriod, props.initialValue],
    ([newPeriod, newValue]) => {
        const normalized = normalizeInitialPeriod(newPeriod);
        if (normalized === activePeriod.value && (newValue || null) === (selectedValue.value || null)) {
            return;
        }
        activePeriod.value = normalized;
        selectedValue.value = newValue || null;
        fetchReport(normalized, newValue || null);
    }
);

onMounted(() => {
    fetchReport(activePeriod.value, selectedValue.value);
});

onUnmounted(() => {
    if (abortController) {
        abortController.abort();
    }
});
</script>

<template>
    <section class="reports-panel" aria-label="Финансовые отчёты">
        <!-- Controls Bar -->
        <div class="reports-toolbar">
            <div class="reports-toolbar__left">
                <!-- Period Segmented Switcher -->
                <div class="reports-period-tabs" role="tablist" aria-label="Период отчёта">
                    <button
                        v-for="tab in PERIOD_TABS"
                        :key="tab.id"
                        type="button"
                        role="tab"
                        :aria-selected="activePeriod === tab.id"
                        class="reports-period-btn"
                        :class="{ 'reports-period-btn--active': activePeriod === tab.id }"
                        @click="switchPeriod(tab.id)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <!-- Date Navigator -->
                <div class="reports-nav">
                    <button
                        type="button"
                        class="reports-nav-arrow"
                        :disabled="loading || !report?.navigation?.can_go_prev"
                        aria-label="Предыдущий период"
                        @click="goPrev"
                    >
                        <el-icon><ArrowLeft /></el-icon>
                    </button>

                    <!-- Year Picker -->
                    <div v-if="activePeriod === 'year'" class="reports-picker-group">
                        <AppSelect
                            :model-value="currentYearValue"
                            :options="yearOptions"
                            class="reports-select reports-select--year"
                            @update:model-value="onYearSelect"
                        />
                    </div>

                    <!-- Month + Year Picker -->
                    <div v-else-if="activePeriod === 'month'" class="reports-picker-group">
                        <AppSelect
                            :model-value="String(selectedMonthNum).padStart(2, '0')"
                            :options="monthOptions"
                            class="reports-select reports-select--month"
                            @update:model-value="onMonthSelect"
                        />
                        <AppSelect
                            :model-value="String(selectedMonthYear)"
                            :options="monthYearOptions"
                            class="reports-select reports-select--month-year"
                            @update:model-value="onMonthYearSelect"
                        />
                    </div>

                    <!-- Week Picker -->
                    <div v-else class="reports-week-picker">
                        <button
                            type="button"
                            class="reports-week-btn"
                            :aria-label="`Выбрать неделю: ${report?.period_label || currentWeekValue}`"
                            @click="openWeekPicker"
                        >
                            <el-icon class="reports-week-btn__icon"><Calendar /></el-icon>
                            <span>{{ report?.period_label || currentWeekValue }}</span>
                        </button>
                        <input
                            ref="weekInputRef"
                            type="date"
                            class="reports-week-native"
                            :value="currentWeekValue"
                            :min="minWeekDate"
                            :max="maxDate"
                            aria-label="Дата внутри недели"
                            @change="onWeekDateInput"
                        />
                    </div>

                    <button
                        type="button"
                        class="reports-nav-arrow"
                        :disabled="loading || !report?.navigation?.can_go_next"
                        aria-label="Следующий период"
                        @click="goNext"
                    >
                        <el-icon><ArrowRight /></el-icon>
                    </button>

                    <button
                        v-if="report && !report.navigation?.is_current"
                        type="button"
                        class="reports-today-btn"
                        :disabled="loading"
                        @click="goCurrent"
                    >
                        Текущий
                    </button>
                </div>
            </div>

            <!-- Exports -->
            <div class="reports-exports">
                <a
                    :href="csvExportUrl"
                    class="reports-export-btn reports-export-btn--ghost"
                    :aria-disabled="loading ? 'true' : undefined"
                >
                    <el-icon><Download /></el-icon>
                    <span>CSV</span>
                </a>
                <a
                    :href="pdfExportUrl"
                    class="reports-export-btn reports-export-btn--primary"
                    :aria-disabled="loading ? 'true' : undefined"
                >
                    <el-icon><Document /></el-icon>
                    <span>PDF</span>
                </a>
            </div>
        </div>

        <!-- Subtle Meta Line -->
        <div v-if="report" class="reports-meta">
            <span>
                {{ report.period_label }}
                <template v-if="report.date_from && report.date_to">
                    · {{ formatDateRu(report.date_from) }}–{{ formatDateRu(report.date_to) }}
                </template>
            </span>
            <span class="reports-meta__dot">•</span>
            <span>время: {{ report.timezone_label || 'МСК' }}</span>
        </div>

        <!-- Error State -->
        <div v-if="errorMessage" class="reports-error" role="alert">
            <el-icon class="reports-error__icon"><WarningFilled /></el-icon>
            <div class="reports-error__body">
                <p class="reports-error__text">{{ errorMessage }}</p>
                <div class="reports-error__actions">
                    <button type="button" class="reports-error-btn" @click="retry">
                        <el-icon><RefreshRight /></el-icon>
                        <span>Повторить</span>
                    </button>
                    <button type="button" class="reports-error-btn reports-error-btn--ghost" @click="goCurrent">
                        К текущему периоду
                    </button>
                </div>
            </div>
        </div>

        <!-- Loading Skeleton (initial load only) -->
        <div v-else-if="loading && !report" class="reports-skeleton">
            <div class="reports-kpi-grid">
                <div v-for="i in 4" :key="i" class="reports-kpi-skeleton" />
            </div>
            <div class="reports-table-skeleton" />
        </div>

        <!-- Report Body -->
        <div v-else-if="report" class="reports-content" :class="{ 'reports-content--loading': loading }">
            <!-- KPI Cards -->
            <div class="reports-kpi-grid">
                <div class="reports-kpi reports-kpi--gross">
                    <div class="reports-kpi__label">Валовой доход (НПД)</div>
                    <div class="reports-kpi__value">{{ formatMoney(report.totals.gross_total) }} ₽</div>
                    <div class="reports-kpi__sub">До вычета комиссий платформы</div>
                </div>

                <div class="reports-kpi reports-kpi--net">
                    <div class="reports-kpi__label">Чистыми на счёт</div>
                    <div class="reports-kpi__value">{{ formatMoney(report.totals.net_total) }} ₽</div>
                    <div class="reports-kpi__sub">
                        Комиссии: −{{ formatMoney(report.totals.platform_fees) }} ₽
                        <template v-if="showAdjustments && Number(report.totals.adjustments) !== 0">
                            · Корр.: {{ formatSignedMoney(report.totals.adjustments) }} ₽
                        </template>
                    </div>
                </div>

                <div class="reports-kpi reports-kpi--payout">
                    <div class="reports-kpi__label">Выплачено по СБП</div>
                    <div class="reports-kpi__value reports-kpi__value--emerald">
                        {{ formatMoney(report.totals.withdrawals) }} ₽
                    </div>
                    <div v-if="Number(report.totals.pending_bank_withdrawals) > 0" class="reports-kpi__sub reports-kpi__sub--info">
                        + {{ formatMoney(report.totals.pending_bank_withdrawals) }} ₽ в обработке банком
                    </div>
                    <div v-else class="reports-kpi__sub">Подтверждённые выплаты</div>
                </div>

                <div class="reports-kpi reports-kpi--npd">
                    <div class="reports-kpi__head">
                        <span class="reports-kpi__label">Лимит НПД ({{ report.totals.npd_year }} г.)</span>
                        <span class="reports-kpi__pct" :class="`reports-kpi__pct--${npdBarTone}`">
                            {{ formatPercent(report.totals.npd_year_used_percent) }}%
                        </span>
                    </div>
                    <div class="reports-npd-bar" role="progressbar" :aria-valuenow="report.totals.npd_year_used_percent" aria-valuemin="0" aria-valuemax="100">
                        <div
                            class="reports-npd-bar__fill"
                            :class="`reports-npd-bar__fill--${npdBarTone}`"
                            :style="{ width: npdBarWidth }"
                        />
                    </div>
                    <div class="reports-kpi__sub">
                        Осталось {{ formatMoney(report.totals.npd_remaining) }} ₽
                        <template v-if="activePeriod !== 'year'">
                            · вклад: +{{ formatPercent(report.totals.npd_period_share_percent) }}%
                        </template>
                    </div>
                </div>
            </div>

            <!-- Table Header Actions (hide empty days toggle for week/month) -->
            <div v-if="activePeriod !== 'year'" class="reports-table-bar">
                <label class="reports-toggle">
                    <input v-model="hideEmptyDays" type="checkbox" class="reports-toggle__input" />
                    <span class="reports-toggle__track">
                        <span class="reports-toggle__thumb" />
                    </span>
                    <span class="reports-toggle__label">Скрыть пустые дни</span>
                </label>
            </div>

            <!-- Empty Period State when toggle is on -->
            <div v-if="activePeriod !== 'year' && hideEmptyDays && !hasAnyActivityInPeriod" class="reports-empty">
                <p class="reports-empty__title">За этот период операций не было</p>
                <button type="button" class="reports-empty__btn" @click="hideEmptyDays = false">
                    Показать все дни
                </button>
            </div>

            <template v-else>
                <!-- Desktop Table -->
                <div class="reports-table-wrap">
                    <table class="reports-table">
                        <thead>
                            <tr>
                                <th class="col-period">Период ({{ report.timezone_label || 'МСК' }})</th>
                                <th>Заказы</th>
                                <th>Паки</th>
                                <th v-if="showDonations">Поддержка</th>
                                <th>Валовой</th>
                                <th>Комиссии</th>
                                <th v-if="showAdjustments">Споры / корр.</th>
                                <th>Чистыми</th>
                                <th>Выплачено СБП</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in visibleRows"
                                :key="row.key"
                                :class="{ 'is-empty': !row.has_activity }"
                            >
                                <td class="col-period">{{ row.label }}</td>
                                <td>{{ formatMoney(row.order_payouts) }}</td>
                                <td>{{ formatMoney(row.pack_sales) }}</td>
                                <td v-if="showDonations">{{ formatMoney(row.donations) }}</td>
                                <td class="col-gross">{{ formatMoney(row.gross_total) }}</td>
                                <td class="col-fee">
                                    {{ row.platform_fees > 0 ? `−${formatMoney(row.platform_fees)}` : formatMoney(0) }}
                                </td>
                                <td v-if="showAdjustments" :class="{ 'col-neg': row.adjustments < 0, 'col-pos': row.adjustments > 0 }">
                                    {{ row.adjustments !== 0 ? formatSignedMoney(row.adjustments) : formatMoney(0) }}
                                </td>
                                <td class="col-net">{{ formatMoney(row.net_total) }}</td>
                                <td class="col-payout">{{ formatMoney(row.withdrawals) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td class="col-period">ИТОГО</td>
                                <td>{{ formatMoney(report.totals.order_payouts) }}</td>
                                <td>{{ formatMoney(report.totals.pack_sales) }}</td>
                                <td v-if="showDonations">{{ formatMoney(report.totals.donations) }}</td>
                                <td class="col-gross">{{ formatMoney(report.totals.gross_total) }}</td>
                                <td class="col-fee">
                                    {{ report.totals.platform_fees > 0 ? `−${formatMoney(report.totals.platform_fees)}` : formatMoney(0) }}
                                </td>
                                <td v-if="showAdjustments" :class="{ 'col-neg': report.totals.adjustments < 0, 'col-pos': report.totals.adjustments > 0 }">
                                    {{ report.totals.adjustments !== 0 ? formatSignedMoney(report.totals.adjustments) : formatMoney(0) }}
                                </td>
                                <td class="col-net">{{ formatMoney(report.totals.net_total) }}</td>
                                <td class="col-payout">{{ formatMoney(report.totals.withdrawals) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Mobile Cards (<= 768px) -->
                <div class="reports-mobile-list">
                    <template v-for="row in visibleRows" :key="`m-${row.key}`">
                        <div v-if="!row.has_activity" class="report-card report-card--empty">
                            <span class="report-card__period">{{ row.label }}</span>
                            <span class="report-card__empty-hint">Нет операций</span>
                        </div>
                        <article v-else class="report-card">
                            <div class="report-card__head">
                                <span class="report-card__period">{{ row.label }}</span>
                                <span class="report-card__net">{{ formatMoney(row.net_total) }} ₽</span>
                            </div>
                            <div class="report-card__grid">
                                <div class="report-card__kv">
                                    <span>Валовой</span>
                                    <strong>{{ formatMoney(row.gross_total) }} ₽</strong>
                                </div>
                                <div class="report-card__kv">
                                    <span>Выплачено СБП</span>
                                    <strong class="is-emerald">{{ formatMoney(row.withdrawals) }} ₽</strong>
                                </div>
                                <div v-if="row.order_payouts > 0" class="report-card__kv">
                                    <span>Заказы</span>
                                    <span>{{ formatMoney(row.order_payouts) }} ₽</span>
                                </div>
                                <div v-if="row.pack_sales > 0" class="report-card__kv">
                                    <span>Паки</span>
                                    <span>{{ formatMoney(row.pack_sales) }} ₽</span>
                                </div>
                                <div v-if="showDonations && row.donations > 0" class="report-card__kv">
                                    <span>Поддержка</span>
                                    <span>{{ formatMoney(row.donations) }} ₽</span>
                                </div>
                                <div v-if="row.platform_fees > 0" class="report-card__kv">
                                    <span>Комиссии</span>
                                    <span class="is-muted">−{{ formatMoney(row.platform_fees) }} ₽</span>
                                </div>
                                <div v-if="showAdjustments && row.adjustments !== 0" class="report-card__kv">
                                    <span>Споры / корр.</span>
                                    <span :class="row.adjustments < 0 ? 'is-danger' : 'is-emerald'">
                                        {{ formatSignedMoney(row.adjustments) }} ₽
                                    </span>
                                </div>
                            </div>
                        </article>
                    </template>

                    <!-- Mobile Totals Card -->
                    <article class="report-card report-card--total">
                        <div class="report-card__head">
                            <span class="report-card__period">ИТОГО ЗА ПЕРИОД</span>
                            <span class="report-card__net">{{ formatMoney(report.totals.net_total) }} ₽</span>
                        </div>
                        <div class="report-card__grid">
                            <div class="report-card__kv">
                                <span>Валовой (НПД)</span>
                                <strong>{{ formatMoney(report.totals.gross_total) }} ₽</strong>
                            </div>
                            <div class="report-card__kv">
                                <span>Выплачено СБП</span>
                                <strong class="is-emerald">{{ formatMoney(report.totals.withdrawals) }} ₽</strong>
                            </div>
                            <div class="report-card__kv">
                                <span>Заказы</span>
                                <span>{{ formatMoney(report.totals.order_payouts) }} ₽</span>
                            </div>
                            <div class="report-card__kv">
                                <span>Паки</span>
                                <span>{{ formatMoney(report.totals.pack_sales) }} ₽</span>
                            </div>
                            <div v-if="showDonations" class="report-card__kv">
                                <span>Поддержка</span>
                                <span>{{ formatMoney(report.totals.donations) }} ₽</span>
                            </div>
                            <div class="report-card__kv">
                                <span>Комиссии</span>
                                <span class="is-muted">−{{ formatMoney(report.totals.platform_fees) }} ₽</span>
                            </div>
                            <div v-if="showAdjustments" class="report-card__kv">
                                <span>Споры / корр.</span>
                                <span :class="report.totals.adjustments < 0 ? 'is-danger' : 'is-emerald'">
                                    {{ formatSignedMoney(report.totals.adjustments) }} ₽
                                </span>
                            </div>
                        </div>
                    </article>
                </div>
            </template>

            <p class="reports-footnote">
                Самоконтроль годового лимита НПД (422-ФЗ, 2 400 000 ₽ в календарный год) по п. 7.4 Агентской оферты.
                Валовой доход считается до вычета комиссии платформы; заказы относятся к периоду окончания удержания ({{ report.timezone_label || 'МСК' }}).
            </p>
        </div>
    </section>
</template>

<style scoped>
.reports-panel {
    background: rgba(14, 10, 24, 0.7);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border: 1px solid rgba(255, 178, 239, 0.14);
    border-radius: 12px;
    padding: 1.25rem 1.4rem;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), inset 0 1px 0 rgba(255, 255, 255, 0.08);
}

/* ── Toolbar ──────────────────────────────────────────────── */
.reports-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.reports-toolbar__left {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.reports-period-tabs {
    display: inline-flex;
    background: rgba(255, 178, 239, 0.04);
    border: 1px solid rgba(255, 178, 239, 0.12);
    border-radius: 6px;
    padding: 3px;
    gap: 2px;
}

.reports-period-btn {
    background: transparent;
    border: none;
    color: rgba(255, 178, 239, 0.65);
    font-size: 0.82rem;
    font-weight: 600;
    padding: 0.38rem 0.85rem;
    border-radius: 4px;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.reports-period-btn:hover {
    color: #fff;
}

.reports-period-btn--active {
    background: rgba(255, 178, 239, 0.18);
    color: var(--color-base-1, #ffb2ef);
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
}

.reports-nav {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.reports-nav-arrow {
    width: 34px;
    height: 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 178, 239, 0.16);
    color: rgba(240, 240, 255, 0.9);
    cursor: pointer;
    transition: all 0.15s ease;
}

.reports-nav-arrow:hover:not(:disabled) {
    background: rgba(255, 178, 239, 0.14);
    border-color: rgba(255, 178, 239, 0.36);
    color: #fff;
}

.reports-nav-arrow:disabled {
    opacity: 0.32;
    cursor: not-allowed;
}

.reports-picker-group {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
}

.reports-select {
    min-height: 34px !important;
    padding: 0.3rem 0.65rem !important;
    font-size: 0.82rem !important;
    font-weight: 600 !important;
    border-radius: 8px !important;
    background: rgba(255, 178, 239, 0.05) !important;
    border: 1px solid rgba(255, 178, 239, 0.2) !important;
    color: #fff !important;
}

.reports-select--year {
    min-width: 108px !important;
}

.reports-select--month {
    min-width: 118px !important;
}

.reports-select--month-year {
    min-width: 82px !important;
}

.reports-week-picker {
    position: relative;
    display: inline-flex;
}

.reports-week-btn {
    height: 34px;
    padding: 0 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    border-radius: 8px;
    background: rgba(255, 178, 239, 0.05);
    border: 1px solid rgba(255, 178, 239, 0.2);
    color: #fff;
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.reports-week-btn:hover {
    background: rgba(255, 178, 239, 0.12);
    border-color: rgba(255, 178, 239, 0.4);
}

.reports-week-btn__icon {
    color: var(--color-base-1, #ffb2ef);
}

.reports-week-native {
    position: absolute;
    inset: 0;
    opacity: 0;
    pointer-events: none;
    color-scheme: dark;
}

.reports-today-btn {
    height: 34px;
    padding: 0 0.7rem;
    border-radius: 8px;
    background: rgba(56, 189, 248, 0.12);
    border: 1px solid rgba(56, 189, 248, 0.3);
    color: #7dd3fc;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.reports-today-btn:hover:not(:disabled) {
    background: rgba(56, 189, 248, 0.22);
    color: #fff;
}

.reports-exports {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
}

.reports-export-btn {
    height: 34px;
    padding: 0 0.8rem;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    gap: 0.38rem;
    font-size: 0.8rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: all 0.15s ease;
}

.reports-export-btn[aria-disabled='true'] {
    opacity: 0.45;
    pointer-events: none;
}

.reports-export-btn--ghost {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.16);
    color: rgba(240, 240, 255, 0.9);
}

.reports-export-btn--ghost:hover {
    background: rgba(255, 255, 255, 0.1);
    color: #fff;
}

.reports-export-btn--primary {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.22) 0%, rgba(244, 114, 182, 0.16) 100%);
    border: 1px solid rgba(255, 178, 239, 0.42);
    color: #ffe4f8;
}

.reports-export-btn--primary:hover {
    background: linear-gradient(135deg, rgba(255, 178, 239, 0.32) 0%, rgba(244, 114, 182, 0.24) 100%);
    color: #fff;
}

/* ── Meta Line ────────────────────────────────────────────── */
.reports-meta {
    margin-top: 0.7rem;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.4rem;
    font-size: 0.76rem;
    color: rgba(220, 220, 255, 0.52);
}

.reports-meta__dot {
    opacity: 0.45;
}

/* ── Content / Loading / Error ────────────────────────────── */
.reports-content {
    margin-top: 1rem;
    transition: opacity 0.15s ease;
}

.reports-content--loading {
    opacity: 0.55;
    pointer-events: none;
}

.reports-skeleton {
    margin-top: 1rem;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.reports-kpi-skeleton {
    height: 92px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.06);
}

.reports-table-skeleton {
    height: 240px;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.06);
}

.reports-error {
    margin-top: 1rem;
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.9rem 1rem;
    border-radius: 10px;
    background: rgba(244, 63, 94, 0.1);
    border: 1px solid rgba(244, 63, 94, 0.35);
    color: #fecdd3;
}

.reports-error__icon {
    font-size: 1.25rem;
    margin-top: 0.1rem;
    flex-shrink: 0;
}

.reports-error__text {
    margin: 0 0 0.6rem;
    font-size: 0.86rem;
}

.reports-error__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.reports-error-btn {
    height: 32px;
    padding: 0 0.75rem;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 0.78rem;
    font-weight: 600;
    background: rgba(244, 63, 94, 0.22);
    border: 1px solid rgba(244, 63, 94, 0.45);
    color: #fff;
    cursor: pointer;
}

.reports-error-btn--ghost {
    background: transparent;
    border-color: rgba(255, 255, 255, 0.2);
    color: rgba(255, 255, 255, 0.85);
}

/* ── KPI Grid ─────────────────────────────────────────────── */
.reports-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.75rem;
}

.reports-kpi {
    border-radius: 12px;
    padding: 0.9rem 1rem;
    background: rgba(0, 0, 0, 0.28);
    border: 1px solid rgba(255, 255, 255, 0.09);
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
}

.reports-kpi--gross {
    border-color: rgba(255, 178, 239, 0.2);
}

.reports-kpi--payout {
    border-color: rgba(52, 211, 153, 0.2);
}

.reports-kpi--npd {
    border-color: rgba(244, 114, 182, 0.2);
}

.reports-kpi__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.reports-kpi__label {
    font-size: 0.74rem;
    font-weight: 600;
    color: rgba(220, 220, 255, 0.58);
}

.reports-kpi__pct {
    font-family: var(--font-receipt);
    font-size: 0.8rem;
    font-weight: 700;
}

.reports-kpi__pct--normal {
    color: #f9a8d4;
}

.reports-kpi__pct--warn {
    color: #fbbf24;
}

.reports-kpi__pct--danger {
    color: #fb7185;
}

.reports-kpi__value {
    font-family: var(--font-receipt);
    font-size: 1.18rem;
    font-weight: 800;
    color: #fff;
    font-variant-numeric: tabular-nums;
    letter-spacing: -0.02em;
}

.reports-kpi__value--emerald {
    color: #6ee7b7;
}

.reports-kpi__sub {
    font-size: 0.72rem;
    color: rgba(220, 220, 255, 0.48);
    line-height: 1.3;
}

.reports-kpi__sub--info {
    color: #7dd3fc;
}

.reports-npd-bar {
    height: 7px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.08);
    overflow: hidden;
    margin: 0.25rem 0 0.1rem;
}

.reports-npd-bar__fill {
    height: 100%;
    border-radius: 999px;
    transition: width 0.3s ease;
}

.reports-npd-bar__fill--normal {
    background: linear-gradient(90deg, #f472b6, #ffb2ef);
}

.reports-npd-bar__fill--warn {
    background: linear-gradient(90deg, #f59e0b, #fbbf24);
}

.reports-npd-bar__fill--danger {
    background: linear-gradient(90deg, #e11d48, #fb7185);
}

/* ── Toggle Bar ───────────────────────────────────────────── */
.reports-table-bar {
    margin-top: 1rem;
    display: flex;
    align-items: center;
    justify-content: flex-end;
}

.reports-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
    user-select: none;
}

.reports-toggle__input {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
}

.reports-toggle__track {
    width: 34px;
    height: 20px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.12);
    border: 1px solid rgba(255, 255, 255, 0.18);
    padding: 2px;
    display: inline-flex;
    align-items: center;
    transition: all 0.2s ease;
}

.reports-toggle__thumb {
    width: 14px;
    height: 14px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.8);
    transition: transform 0.2s ease, background 0.2s ease;
}

.reports-toggle__input:checked + .reports-toggle__track {
    background: rgba(244, 114, 182, 0.28);
    border-color: rgba(244, 114, 182, 0.55);
}

.reports-toggle__input:checked + .reports-toggle__track .reports-toggle__thumb {
    transform: translateX(14px);
    background: #fbcfe8;
}

.reports-toggle__input:focus-visible + .reports-toggle__track {
    outline: 2px solid rgba(244, 114, 182, 0.85);
    outline-offset: 2px;
}

.reports-toggle__label {
    font-size: 0.78rem;
    font-weight: 600;
    color: rgba(220, 220, 255, 0.72);
}

/* ── Empty State ──────────────────────────────────────────── */
.reports-empty {
    margin-top: 1rem;
    padding: 2.2rem 1rem;
    text-align: center;
    border-radius: 12px;
    border: 1px dashed rgba(255, 178, 239, 0.2);
    background: rgba(0, 0, 0, 0.2);
}

.reports-empty__title {
    margin: 0 0 0.75rem;
    font-size: 0.9rem;
    color: rgba(220, 220, 255, 0.65);
}

.reports-empty__btn {
    padding: 0.42rem 0.9rem;
    border-radius: 8px;
    background: rgba(255, 178, 239, 0.14);
    border: 1px solid rgba(255, 178, 239, 0.34);
    color: #fbcfe8;
    font-size: 0.8rem;
    font-weight: 600;
    cursor: pointer;
}

/* ── Desktop Table ────────────────────────────────────────── */
.reports-table-wrap {
    margin-top: 0.75rem;
    overflow-x: auto;
    border-radius: 10px;
    border: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(0, 0, 0, 0.22);
}

.reports-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8rem;
}

.reports-table th,
.reports-table td {
    padding: 0.62rem 0.7rem;
    text-align: right;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.reports-table td {
    font-family: var(--font-receipt);
    color: rgba(238, 238, 255, 0.9);
}

.reports-table th {
    font-size: 0.72rem;
    font-weight: 700;
    color: rgba(220, 220, 255, 0.58);
    background: rgba(255, 255, 255, 0.03);
}

.reports-table .col-period {
    text-align: left;
    font-family: inherit;
    font-weight: 600;
    color: rgba(242, 242, 255, 0.94);
}

.reports-table tbody tr:hover:not(.is-empty) {
    background: rgba(255, 178, 239, 0.05);
}

.reports-table tbody tr.is-empty td {
    opacity: 0.42;
}

.reports-table .col-gross {
    font-weight: 700;
    color: #fff;
}

.reports-table .col-fee {
    color: rgba(220, 220, 255, 0.62);
}

.reports-table .col-net {
    font-weight: 700;
    color: #f9a8d4;
}

.reports-table .col-payout {
    color: #6ee7b7;
}

.reports-table .col-neg {
    color: #fb7185;
}

.reports-table .col-pos {
    color: #34d399;
}

.reports-table tfoot td {
    font-weight: 800;
    background: rgba(255, 178, 239, 0.08);
    border-bottom: none;
    border-top: 1px solid rgba(255, 178, 239, 0.25);
    color: #fff;
}

/* ── Mobile Cards ─────────────────────────────────────────── */
.reports-mobile-list {
    display: none;
    margin-top: 0.75rem;
    flex-direction: column;
    gap: 0.5rem;
}

.report-card {
    border-radius: 10px;
    padding: 0.75rem 0.85rem;
    background: rgba(0, 0, 0, 0.28);
    border: 1px solid rgba(255, 255, 255, 0.09);
}

.report-card--empty {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.48rem 0.85rem;
    opacity: 0.48;
    border-style: dashed;
}

.report-card__empty-hint {
    font-size: 0.74rem;
    color: rgba(220, 220, 255, 0.55);
}

.report-card--total {
    background: rgba(255, 178, 239, 0.08);
    border-color: rgba(255, 178, 239, 0.3);
}

.report-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
    margin-bottom: 0.55rem;
}

.report-card--empty .report-card__head {
    margin-bottom: 0;
}

.report-card__period {
    font-size: 0.82rem;
    font-weight: 700;
    color: rgba(245, 245, 255, 0.96);
}

.report-card__net {
    font-family: var(--font-receipt);
    font-size: 0.88rem;
    font-weight: 800;
    color: #f9a8d4;
}

.report-card__grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.4rem 0.75rem;
}

.report-card__kv {
    display: flex;
    flex-direction: column;
    gap: 0.1rem;
    font-size: 0.72rem;
    color: rgba(220, 220, 255, 0.58);
}

.report-card__kv strong,
.report-card__kv > span:last-child {
    font-family: var(--font-receipt);
    font-size: 0.78rem;
    color: rgba(242, 242, 255, 0.92);
    font-variant-numeric: tabular-nums;
}

.report-card__kv .is-emerald {
    color: #6ee7b7;
}

.report-card__kv .is-muted {
    color: rgba(220, 220, 255, 0.62);
}

.report-card__kv .is-danger {
    color: #fb7185;
}

/* ── Footnote ─────────────────────────────────────────────── */
.reports-footnote {
    margin: 0.9rem 0 0;
    font-size: 0.72rem;
    line-height: 1.45;
    color: rgba(220, 220, 255, 0.45);
}

/* ── Responsive ───────────────────────────────────────────── */
@media (max-width: 960px) {
    .reports-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 768px) {
    .reports-panel {
        padding: 1rem 0.8rem;
    }

    .reports-toolbar {
        flex-direction: column;
        align-items: stretch;
    }

    .reports-toolbar__left {
        flex-direction: column;
        align-items: stretch;
    }

    .reports-period-tabs {
        display: flex;
        width: 100%;
    }

    .reports-period-btn {
        flex: 1;
        text-align: center;
    }

    .reports-nav {
        width: 100%;
        justify-content: space-between;
    }

    .reports-picker-group,
    .reports-week-picker {
        flex: 1;
        justify-content: center;
    }

    .reports-week-btn {
        width: 100%;
        justify-content: center;
    }

    .reports-exports {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
    }

    .reports-export-btn {
        justify-content: center;
    }

    .reports-kpi-grid {
        grid-template-columns: 1fr;
    }

    .reports-table-wrap {
        display: none;
    }

    .reports-mobile-list {
        display: flex;
    }
}
</style>
