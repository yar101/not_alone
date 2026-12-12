<script setup>
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminBadge from '@/Components/Admin/UI/AdminBadge.vue';
import AdminModal from '@/Components/Admin/UI/AdminModal.vue';
import { formatMoney } from '@/Utils/money';
import {
    Document, Download, Printer, QuestionFilled, Plus, Delete,
    Calendar, Check, InfoFilled, Coin
} from '@element-plus/icons-vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    report: {
        type: Object,
        required: true,
    },
});

const selectedYear = ref(props.report.year);
const quarterFilter = ref('all'); // 'all' | '1' | '2' | '3' | '4'
const searchQuery = ref('');

const showHelpModal = ref(false);
const showContributionModal = ref(false);

function changeYear(year) {
    selectedYear.value = Number(year);
    router.get(route('admin.kudir.index'), { year: selectedYear.value }, {
        preserveScroll: true,
    });
}

function formatWholeRubles(val) {
    const num = Math.round(Number(val) || 0);
    return num.toLocaleString('ru-RU');
}

function formatDelta(delta) {
    const num = Number(delta) || 0;
    const sign = num > 0 ? '+' : num < 0 ? '−' : '';
    return `${sign}${formatMoney(Math.abs(num))} ₽`;
}

const filteredEntries = computed(() => {
    let list = props.report.entries ?? [];
    if (quarterFilter.value !== 'all') {
        const q = Number(quarterFilter.value);
        list = list.filter((e) => e.quarter === q);
    }
    if (searchQuery.value.trim()) {
        const s = searchQuery.value.trim().toLowerCase();
        list = list.filter((e) =>
            (e.document_number || '').toLowerCase().includes(s) ||
            (e.source_type || '').toLowerCase().includes(s) ||
            (e.description || '').toLowerCase().includes(s)
        );
    }
    return list;
});

const filteredEntriesTotal = computed(() => {
    return filteredEntries.value.reduce((acc, item) => acc + (Number(item.amount) || 0), 0);
});

// ─── Insurance Contributions Form ────────────────────────────────────────────
const contribForm = useForm({
    paid_at: new Date().toISOString().slice(0, 10),
    amount: '',
    type: 'fixed_ip',
    document_number: '',
    description: 'Фиксированные страховые взносы ИП',
});

function submitContribution() {
    contribForm.post(route('admin.kudir.contributions.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showContributionModal.value = false;
            contribForm.reset('amount', 'document_number');
        },
    });
}

function deleteContribution(id) {
    router.delete(route('admin.kudir.contributions.destroy', id), {
        preserveScroll: true,
    });
}

function printKudir() {
    window.print();
}
</script>

<template>
    <div class="space-y-6 kudir-screen">
        <!-- Header -->
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 print:hidden">
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="text-xl font-bold text-zinc-100">КУДиР (УСН «Доходы» 6%)</h1>
                    <AdminBadge variant="info">ИП без сотрудников • до 100%</AdminBadge>
                </div>
                <p class="text-xs text-zinc-400 mt-1">
                    Первичные операции ведутся с точностью до копеек, а итоги нарастающим итогом округляются до полных рублей (&lt; 50 коп. отбрасываются, ≥ 50 коп. вверх).
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <label for="kudir-year-select" class="text-xs font-medium text-zinc-400">Год:</label>
                <select
                    id="kudir-year-select"
                    :value="selectedYear"
                    class="px-3 py-2 rounded-lg bg-zinc-900 border border-zinc-700 text-sm text-zinc-100 focus:outline-none focus:border-admin-primary"
                    @change="changeYear($event.target.value)"
                >
                    <option v-for="y in report.available_years" :key="y" :value="y">{{ y }} год</option>
                </select>

                <AdminButton variant="secondary" @click="showHelpModal = true">
                    <el-icon class="mr-1.5"><QuestionFilled /></el-icon>
                    Как это считается?
                </AdminButton>

                <AdminButton variant="secondary" @click="printKudir">
                    <el-icon class="mr-1.5"><Printer /></el-icon>
                    Печать КУДиР
                </AdminButton>

                <a
                    :href="route('admin.export.kudir', { year: report.year })"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold bg-emerald-600/20 text-emerald-300 border border-emerald-500/30 hover:bg-emerald-600/30 transition"
                >
                    <el-icon><Download /></el-icon>
                    Экспорт CSV
                </a>
            </div>
        </div>

        <!-- 4 Cumulative Period Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 print:hidden">
            <div
                v-for="p in report.periods"
                :key="p.key"
                class="rounded-xl bg-zinc-900/80 border border-zinc-800 p-4 flex flex-col justify-between gap-3"
            >
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-sm font-bold text-zinc-100">{{ p.label }}</span>
                        <span class="text-[11px] font-mono text-zinc-400">{{ p.period_range }}</span>
                    </div>

                    <div class="mt-3">
                        <div class="text-[11px] text-zinc-400">Доход для КУДиР (полные рубли)</div>
                        <div class="flex items-baseline justify-between gap-2 mt-0.5">
                            <span class="text-2xl font-extrabold font-mono text-white">
                                {{ formatWholeRubles(p.income_rounded) }} ₽
                            </span>
                            <span
                                class="text-[11px] font-mono px-1.5 py-0.5 rounded"
                                :class="p.rounding_delta >= 0 ? 'bg-emerald-500/10 text-emerald-300' : 'bg-amber-500/10 text-amber-300'"
                                title="Разница от округления до целых рублей"
                            >
                                {{ formatDelta(p.rounding_delta) }}
                            </span>
                        </div>
                        <div class="text-[11px] font-mono text-zinc-500 mt-0.5">
                            Точно по операциям: {{ formatMoney(p.income_exact) }} ₽ ({{ p.entries_count }} оп.)
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-t border-zinc-800/80 space-y-1.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-zinc-400">Налог 6% (исчислен):</span>
                        <span class="font-mono text-zinc-200">{{ formatWholeRubles(p.tax_calculated) }} ₽</span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-zinc-400">Взносы (вычет до 100%):</span>
                        <span class="font-mono text-emerald-400">−{{ formatWholeRubles(p.tax_deduction) }} ₽</span>
                    </div>
                    <div class="flex items-center justify-between pt-1 border-t border-zinc-800/60">
                        <span class="font-semibold text-zinc-200">Налог за период:</span>
                        <span class="font-mono font-bold text-amber-300">{{ formatWholeRubles(p.tax_payable_cumulative) }} ₽</span>
                    </div>
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="text-zinc-500">К доплате за этот этап:</span>
                        <span class="font-mono text-zinc-300">{{ formatWholeRubles(p.advance_to_pay) }} ₽</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Nominal Account Reconciliation Strip -->
        <div class="rounded-xl bg-zinc-900/60 border border-zinc-800 p-4 flex flex-col md:flex-row md:items-center md:justify-between gap-3 print:hidden">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-lg bg-sky-500/15 border border-sky-500/30 flex items-center justify-center text-sky-400 shrink-0">
                    <el-icon :size="16"><Coin /></el-icon>
                </div>
                <div>
                    <div class="text-xs font-semibold text-zinc-200">Сверка номинального счёта (ст. 860.1 ГК РФ)</div>
                    <div class="text-[11px] text-zinc-400">
                        Все кошельки ведутся в точных копейках — сумма участников всегда сходится с банком до 0,01 ₽.
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-4 text-xs font-mono">
                <div>
                    <span class="text-zinc-500">Синие: </span>
                    <span class="text-sky-300">{{ formatMoney(report.reconciliation.blue_balance) }} ₽</span>
                    <span class="text-zinc-600"> (холд {{ formatMoney(report.reconciliation.blue_held) }})</span>
                </div>
                <div>
                    <span class="text-zinc-500">Розовые: </span>
                    <span class="text-pink-300">{{ formatMoney(report.reconciliation.pink_balance) }} ₽</span>
                    <span class="text-zinc-600"> (холд {{ formatMoney(report.reconciliation.pink_held) }})</span>
                </div>
                <div class="px-2.5 py-1 rounded-lg bg-zinc-800 border border-zinc-700 text-zinc-100 font-bold">
                    Итого номинал: {{ formatMoney(report.reconciliation.total_nominal) }} ₽
                </div>
            </div>
        </div>

        <!-- Section IV: Insurance Contributions -->
        <div class="rounded-xl bg-zinc-900/80 border border-zinc-800 p-5 print:hidden">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-bold text-zinc-100">Страховые взносы ИП (Раздел IV)</h2>
                    <p class="text-xs text-zinc-400 mt-0.5">
                        Уменьшают исчисленный налог УСН 6% вплоть до 100% в периоде уплаты.
                    </p>
                </div>
                <AdminButton variant="primary" size="sm" @click="showContributionModal = true">
                    <el-icon class="mr-1"><Plus /></el-icon>
                    Добавить взнос
                </AdminButton>
            </div>

            <div v-if="report.contributions.length === 0" class="text-xs text-zinc-500 py-4 text-center border border-dashed border-zinc-800 rounded-lg">
                За {{ report.year }} год уплаченные страховые взносы не внесены.
            </div>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-zinc-800 text-zinc-400">
                            <th class="py-2 pr-3 font-medium">Дата</th>
                            <th class="py-2 pr-3 font-medium">Период</th>
                            <th class="py-2 pr-3 font-medium">Тип</th>
                            <th class="py-2 pr-3 font-medium">Документ</th>
                            <th class="py-2 pr-3 font-medium">Назначение</th>
                            <th class="py-2 pr-3 font-medium text-right">Сумма</th>
                            <th class="py-2 text-right font-medium">Действие</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-800/60">
                        <tr v-for="c in report.contributions" :key="c.id" class="hover:bg-zinc-800/30">
                            <td class="py-2.5 pr-3 font-mono text-zinc-300">{{ c.paid_at_formatted }}</td>
                            <td class="py-2.5 pr-3 text-zinc-400">{{ c.quarter }} кв.</td>
                            <td class="py-2.5 pr-3 text-zinc-200">{{ c.type_label }}</td>
                            <td class="py-2.5 pr-3 font-mono text-zinc-400">{{ c.document_number || '—' }}</td>
                            <td class="py-2.5 pr-3 text-zinc-300">{{ c.description }}</td>
                            <td class="py-2.5 pr-3 font-mono font-semibold text-emerald-300 text-right">
                                {{ formatMoney(c.amount) }} ₽
                            </td>
                            <td class="py-2.5 text-right">
                                <button
                                    type="button"
                                    class="text-zinc-500 hover:text-rose-400 transition p-1"
                                    title="Удалить запись"
                                    @click="deleteContribution(c.id)"
                                >
                                    <el-icon><Delete /></el-icon>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Section I: Revenue Entries Table -->
        <div class="rounded-xl bg-zinc-900/80 border border-zinc-800 p-5 print:hidden">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-sm font-bold text-zinc-100">Раздел I. Доходы платформы (первичный реестр)</h2>
                    <p class="text-xs text-zinc-400 mt-0.5">
                        Собственная выручка агента (комиссии 12%, сервисный сбор 5%, донат-комиссии). Денежная масса айдолов исключена.
                    </p>
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="kudir-quarter-filter" class="block text-[11px] font-semibold uppercase text-zinc-400 mb-1">Квартал</label>
                        <select
                            id="kudir-quarter-filter"
                            v-model="quarterFilter"
                            class="px-2.5 py-1.5 rounded-lg bg-zinc-950 border border-zinc-700 text-xs text-zinc-200"
                        >
                            <option value="all">Все кварталы</option>
                            <option value="1">1 квартал</option>
                            <option value="2">2 квартал</option>
                            <option value="3">3 квартал</option>
                            <option value="4">4 квартал</option>
                        </select>
                    </div>
                    <div>
                        <label for="kudir-search-query" class="block text-[11px] font-semibold uppercase text-zinc-400 mb-1">Поиск</label>
                        <input
                            id="kudir-search-query"
                            v-model="searchQuery"
                            type="text"
                            placeholder="Документ или описание..."
                            class="px-3 py-1.5 rounded-lg bg-zinc-950 border border-zinc-700 text-xs text-zinc-200 w-56 focus:outline-none focus:border-admin-primary"
                        />
                    </div>
                </div>
            </div>

            <div v-if="filteredEntries.length === 0" class="text-xs text-zinc-500 py-8 text-center border border-dashed border-zinc-800 rounded-lg">
                Операций выручки за выбранный период не найдено.
            </div>
            <div v-else class="overflow-x-auto max-h-[520px] overflow-y-auto">
                <table class="w-full text-left text-xs">
                    <thead class="sticky top-0 bg-zinc-900 z-10">
                        <tr class="border-b border-zinc-800 text-zinc-400">
                            <th class="py-2 pr-3 font-medium">№</th>
                            <th class="py-2 pr-3 font-medium">Дата</th>
                            <th class="py-2 pr-3 font-medium">Кв.</th>
                            <th class="py-2 pr-3 font-medium">Первичный документ</th>
                            <th class="py-2 pr-3 font-medium">Источник</th>
                            <th class="py-2 pr-3 font-medium">Содержание операции</th>
                            <th class="py-2 font-medium text-right">Доход (₽)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-800/60">
                        <tr v-for="entry in filteredEntries" :key="`${entry.row_number}_${entry.document_number}`" class="hover:bg-zinc-800/30">
                            <td class="py-2 pr-3 font-mono text-zinc-500">{{ entry.row_number }}</td>
                            <td class="py-2 pr-3 font-mono text-zinc-300">{{ entry.date_formatted }}</td>
                            <td class="py-2 pr-3 text-zinc-400">{{ entry.quarter }}</td>
                            <td class="py-2 pr-3 font-mono text-sky-300">{{ entry.document_number }}</td>
                            <td class="py-2 pr-3 text-zinc-300">{{ entry.source_type }}</td>
                            <td class="py-2 pr-3 text-zinc-400 max-w-md truncate">{{ entry.description }}</td>
                            <td class="py-2 font-mono font-semibold text-zinc-100 text-right">
                                {{ formatMoney(entry.amount) }}
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="border-t-2 border-zinc-700 bg-zinc-950/60 font-bold">
                            <td colspan="6" class="py-2.5 pr-3 text-right text-zinc-300">Итого по выборке (точно в копейках):</td>
                            <td class="py-2.5 font-mono text-emerald-300 text-right">{{ formatMoney(filteredEntriesTotal) }} ₽</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Printable Paper-Compliant КУДиР Block (Uppercase + Dashes in empty cells) -->
        <div class="hidden print:block kudir-print bg-white text-black p-4">
            <h1 class="text-base font-bold uppercase text-center mb-1">
                КНИГА УЧЁТА ДОХОДОВ И РАСХОДОВ (УСН «ДОХОДЫ» 6%) ЗА {{ report.year }} ГОД
            </h1>
            <p class="text-xs uppercase text-center mb-4">
                ИП БЕЗ СОТРУДНИКОВ • УМЕНЬШЕНИЕ НАЛОГА НА СТРАХОВЫЕ ВЗНОСЫ ДО 100%
            </p>

            <h2 class="text-xs font-bold uppercase mb-2">ИТОГИ НАРАСТАЮЩИМ ИТОГОМ (ОКРУГЛЕННЫЕ ДО ПОЛНЫХ РУБЛЕЙ)</h2>
            <table class="w-full border-collapse border border-black text-[11px] uppercase mb-6">
                <thead>
                    <tr>
                        <th class="border border-black p-1 text-left">ПЕРИОД</th>
                        <th class="border border-black p-1 text-right">ДОХОД (ТОЧНО)</th>
                        <th class="border border-black p-1 text-right">ДОХОД ДЛЯ КУДИР (РУБ.)</th>
                        <th class="border border-black p-1 text-right">ВЗНОСЫ (РУБ.)</th>
                        <th class="border border-black p-1 text-right">НАЛОГ 6% (РУБ.)</th>
                        <th class="border border-black p-1 text-right">К УПЛАТЕ (РУБ.)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in report.periods" :key="`print_${p.key}`">
                        <td class="border border-black p-1">{{ p.label }} ({{ p.period_range }})</td>
                        <td class="border border-black p-1 text-right">{{ formatMoney(p.income_exact) }}</td>
                        <td class="border border-black p-1 text-right font-bold">{{ p.income_rounded }}</td>
                        <td class="border border-black p-1 text-right">{{ p.contributions_rounded || '—' }}</td>
                        <td class="border border-black p-1 text-right">{{ p.tax_calculated }}</td>
                        <td class="border border-black p-1 text-right font-bold">{{ p.tax_payable_cumulative }}</td>
                    </tr>
                </tbody>
            </table>

            <h2 class="text-xs font-bold uppercase mb-2">РАЗДЕЛ I. ДОХОДЫ И РАСХОДЫ</h2>
            <table class="w-full border-collapse border border-black text-[10px] uppercase">
                <thead>
                    <tr>
                        <th class="border border-black p-1">№ П/П</th>
                        <th class="border border-black p-1">ДАТА И № ДОКУМЕНТА</th>
                        <th class="border border-black p-1">СОДЕРЖАНИЕ ОПЕРАЦИИ</th>
                        <th class="border border-black p-1 text-right">ДОХОДЫ (РУБ.)</th>
                        <th class="border border-black p-1 text-right">РАСХОДЫ (РУБ.)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="entry in report.entries" :key="`print_row_${entry.row_number}`">
                        <td class="border border-black p-1 text-center">{{ entry.row_number }}</td>
                        <td class="border border-black p-1">{{ entry.date_formatted }} {{ entry.document_number }}</td>
                        <td class="border border-black p-1">{{ entry.description }}</td>
                        <td class="border border-black p-1 text-right">{{ formatMoney(entry.amount) }}</td>
                        <td class="border border-black p-1 text-center">—</td>
                    </tr>
                    <tr v-if="report.entries.length === 0">
                        <td class="border border-black p-1 text-center">—</td>
                        <td class="border border-black p-1 text-center">—</td>
                        <td class="border border-black p-1 text-center">—</td>
                        <td class="border border-black p-1 text-center">—</td>
                        <td class="border border-black p-1 text-center">—</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Help Modal: Why Cumulative Periods & Rounding? -->
        <AdminModal
            :open="showHelpModal"
            title="Как считаются итоги КУДиР и зачем округление?"
            size="lg"
            @close="showHelpModal = false"
        >
            <div class="space-y-4 text-xs text-zinc-300 leading-relaxed">
                <div class="rounded-lg bg-sky-500/10 border border-sky-500/20 p-3.5">
                    <div class="font-bold text-sky-300 mb-1">1. Что за периоды «1 кв., полугодие, 9 мес., год» (нарастающий итог)?</div>
                    <p>
                        По ст. 346.19 и ст. 346.21 НК РФ налог УСН считается <strong>не по отдельным кварталам, а нарастающим итогом с 1 января</strong>:
                    </p>
                    <ul class="list-disc pl-5 mt-1.5 space-y-1 text-zinc-300">
                        <li><strong>1 квартал:</strong> с 1 января по 31 марта;</li>
                        <li><strong>Полугодие:</strong> с 1 января по 30 июня (1 + 2 кварталы);</li>
                        <li><strong>9 месяцев:</strong> с 1 января по 30 сентября (1 + 2 + 3 кварталы);</li>
                        <li><strong>Календарный год:</strong> с 1 января по 31 декабря.</li>
                    </ul>
                    <p class="mt-1.5 text-zinc-400">
                        Это нужно, чтобы сумма уплаченных страховых взносов и авансов переносилась между кварталами автоматически: например, если вы уплатили годовые взносы в 1 квартале, остаток вычета перенесётся на полугодие и 9 месяцев.
                    </p>
                </div>

                <div class="rounded-lg bg-amber-500/10 border border-amber-500/20 p-3.5">
                    <div class="font-bold text-amber-300 mb-1">2. Почему в приложении копейки есть, а в КУДиР — полные рубли?</div>
                    <p>
                        Все заказы, комиссии (12% и 5%), чеки 54-ФЗ / 422-ФЗ, кошельки пользователей и выплаты по СБП <strong>обязательно</strong> ведутся в точных рублях и копейках. Если округлять каждую отдельную сделку, баланс номинального счёта разойдётся с выпиской банка.
                    </p>
                    <p class="mt-1.5">
                        В налоговой отчётности (ст. 52 НК РФ, КУДиР и декларация УСН) до полных рублей округляется <strong>итоговая налоговая база</strong>:
                    </p>
                    <ul class="list-disc pl-5 mt-1 space-y-0.5 font-mono text-[11px] text-amber-200">
                        <li>менее 50 копеек отбрасываются: 124 530,49 ₽ → 124 530 ₽</li>
                        <li>50 копеек и более округляются вверх: 124 530,50 ₽ → 124 531 ₽</li>
                    </ul>
                </div>

                <div class="rounded-lg bg-emerald-500/10 border border-emerald-500/20 p-3.5">
                    <div class="font-bold text-emerald-300 mb-1">3. Как уменьшается налог УСН 6% (ИП без сотрудников)?</div>
                    <p>
                        Исчисленный налог (6% от округлённого дохода) уменьшается на сумму уплаченных страховых взносов <strong>вплоть до 100% (до нуля)</strong>. В карточках вы видите как общую сумму налога нарастающим итогом, так и реальный остаток к доплате за текущий период (за вычетом уже начисленных ранее авансов).
                    </p>
                </div>
            </div>

            <template #footer>
                <AdminButton variant="primary" @click="showHelpModal = false">Понятно</AdminButton>
            </template>
        </AdminModal>

        <!-- Add Contribution Modal -->
        <AdminModal
            :open="showContributionModal"
            title="Добавить уплаченный страховой взнос"
            size="md"
            @close="showContributionModal = false"
        >
            <form class="space-y-4" @submit.prevent="submitContribution">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Дата уплаты</label>
                        <input
                            v-model="contribForm.paid_at"
                            type="date"
                            required
                            class="w-full px-3 py-2 rounded-lg bg-zinc-950 border border-zinc-700 text-sm text-zinc-100"
                        />
                        <div v-if="contribForm.errors.paid_at" class="text-xs text-rose-400 mt-1">{{ contribForm.errors.paid_at }}</div>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Сумма (₽, с копейками)</label>
                        <input
                            v-model="contribForm.amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                            placeholder="49500.00"
                            class="w-full px-3 py-2 rounded-lg bg-zinc-950 border border-zinc-700 text-sm text-zinc-100 font-mono"
                        />
                        <div v-if="contribForm.errors.amount" class="text-xs text-rose-400 mt-1">{{ contribForm.errors.amount }}</div>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Тип взноса</label>
                    <select
                        v-model="contribForm.type"
                        class="w-full px-3 py-2 rounded-lg bg-zinc-950 border border-zinc-700 text-sm text-zinc-100"
                    >
                        <option value="fixed_ip">Фиксированные страховые взносы ИП</option>
                        <option value="one_percent">Дополнительный взнос 1% свыше 300 000 ₽</option>
                        <option value="other">Прочие страховые взносы</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Номер платёжного документа (опционально)</label>
                    <input
                        v-model="contribForm.document_number"
                        type="text"
                        placeholder="ПП № 124 от 20.03.2026"
                        class="w-full px-3 py-2 rounded-lg bg-zinc-950 border border-zinc-700 text-sm text-zinc-100"
                    />
                </div>

                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Назначение / комментарий</label>
                    <input
                        v-model="contribForm.description"
                        type="text"
                        required
                        class="w-full px-3 py-2 rounded-lg bg-zinc-950 border border-zinc-700 text-sm text-zinc-100"
                    />
                    <div v-if="contribForm.errors.description" class="text-xs text-rose-400 mt-1">{{ contribForm.errors.description }}</div>
                </div>
            </form>

            <template #footer>
                <AdminButton variant="secondary" @click="showContributionModal = false">Отмена</AdminButton>
                <AdminButton variant="primary" :loading="contribForm.processing" @click="submitContribution">
                    Сохранить
                </AdminButton>
            </template>
        </AdminModal>
    </div>
</template>

<style scoped>
@media print {
    .kudir-print {
        display: block !important;
    }
}
</style>
