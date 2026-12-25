<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminBadge from '@/Components/Admin/UI/AdminBadge.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminPagination from '@/Components/Admin/AdminPagination.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    appeals: Object,
    status_filter: String,
    counts: Object,
});

const selected = ref(null);
const decision = ref('approved');
const adminComment = ref('');
const submitting = ref(false);

const STATUS_LABELS = {
    pending: 'На рассмотрении',
    approved: 'Удовлетворена',
    rejected: 'Отклонена',
};

function setFilter(status) {
    router.get(route('admin.appeals.index'), { status }, { preserveState: false });
}

function openModal(item, dec) {
    selected.value = item;
    decision.value = dec;
    adminComment.value = '';
}

function submitDecision() {
    if (!selected.value || !adminComment.value.trim() || submitting.value) return;
    submitting.value = true;
    router.patch(
        route('admin.appeals.resolve', selected.value.id),
        { decision: decision.value, admin_comment: adminComment.value.trim() },
        {
            preserveScroll: true,
            onFinish: () => { submitting.value = false; },
            onSuccess: () => { selected.value = null; },
        }
    );
}
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-100">Апелляции на блокировки</h1>
            <p class="text-xs text-zinc-400 mt-1">
                Срок рассмотрения — 10 рабочих дней. При удовлетворении аккаунт разблокируется и удаляется из Реестра (SLA 3 р.д.).
            </p>
        </div>

        <div class="flex items-center gap-1.5 text-xs">
            <button
                v-for="tab in [
                    { key: 'pending', label: 'На рассмотрении', count: counts?.pending ?? 0 },
                    { key: 'approved', label: 'Удовлетворены', count: counts?.approved ?? 0 },
                    { key: 'rejected', label: 'Отклонены', count: counts?.rejected ?? 0 },
                    { key: 'all', label: 'Все', count: counts?.all ?? 0 },
                ]"
                :key="tab.key"
                class="px-3 py-1.5 rounded-lg border flex items-center gap-2"
                :class="(status_filter || 'pending') === tab.key ? 'border-violet-500/50 bg-violet-500/15 text-violet-300' : 'border-zinc-800 bg-zinc-900/60 text-zinc-400'"
                @click="setFilter(tab.key)"
            >
                <span>{{ tab.label }}</span>
                <span class="px-1.5 rounded bg-zinc-800 text-[10px]">{{ tab.count }}</span>
            </button>
        </div>

        <div class="rounded-xl border border-zinc-800 bg-zinc-900/60 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-zinc-800 bg-zinc-950/40 text-zinc-400">
                        <th class="py-3 px-4">#</th>
                        <th class="py-3 px-4">Пользователь</th>
                        <th class="py-3 px-4">Причина бана</th>
                        <th class="py-3 px-4">Текст апелляции</th>
                        <th class="py-3 px-4">SLA до</th>
                        <th class="py-3 px-4">Статус</th>
                        <th class="py-3 px-4 text-right">Действия</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60 text-zinc-300">
                    <tr v-if="!appeals?.data?.length">
                        <td colspan="7" class="py-10 text-center text-zinc-500">Апелляций пока нет</td>
                    </tr>
                    <tr v-for="a in appeals?.data" :key="a.id">
                        <td class="py-3 px-4 font-mono text-zinc-500">#{{ a.id }}</td>
                        <td class="py-3 px-4">
                            <div class="font-medium text-zinc-100">{{ a.user.name }}</div>
                            <div class="text-[11px] text-zinc-500">{{ a.user.email }}</div>
                        </td>
                        <td class="py-3 px-4 max-w-[180px]">{{ a.rule_reference }}</td>
                        <td class="py-3 px-4 max-w-[300px] whitespace-pre-wrap">{{ a.reason_text }}</td>
                        <td class="py-3 px-4 font-mono text-[11px]" :class="a.is_overdue ? 'text-rose-400 font-semibold' : 'text-zinc-400'">
                            {{ a.sla_due_at || '—' }}
                            <span v-if="a.is_overdue" class="block">просрочено!</span>
                        </td>
                        <td class="py-3 px-4">
                            <AdminBadge :variant="a.status === 'pending' ? 'warning' : (a.status === 'approved' ? 'success' : 'danger')" size="sm">
                                {{ STATUS_LABELS[a.status] || a.status }}
                            </AdminBadge>
                        </td>
                        <td class="py-3 px-4 text-right whitespace-nowrap">
                            <div v-if="a.status === 'pending'" class="flex justify-end gap-1.5">
                                <AdminButton variant="primary" size="sm" @click="openModal(a, 'approved')">Удовлетворить</AdminButton>
                                <AdminButton variant="destructive" size="sm" @click="openModal(a, 'rejected')">Отклонить</AdminButton>
                            </div>
                            <span v-else class="text-[11px] text-zinc-500">{{ a.admin_name || '—' }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="appeals?.links?.length > 3" class="p-4 border-t border-zinc-800">
                <AdminPagination :pagination="appeals" />
            </div>
        </div>

        <div v-if="selected" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4" @click.self="selected = null">
            <div class="w-full max-w-md rounded-xl border border-zinc-800 bg-zinc-900 p-5 space-y-3 text-xs">
                <h2 class="text-base font-bold text-zinc-100">
                    {{ decision === 'approved' ? 'Удовлетворить апелляцию' : 'Отклонить апелляцию' }} #{{ selected.id }}
                </h2>
                <textarea
                    v-model="adminComment"
                    rows="3"
                    placeholder="Обоснование решения (увидит пользователь в письме)..."
                    class="w-full px-3 py-2 rounded-lg border border-zinc-800 bg-zinc-950 text-xs text-zinc-100"
                />
                <div class="flex justify-end gap-2">
                    <AdminButton variant="outline" size="sm" @click="selected = null">Отмена</AdminButton>
                    <AdminButton
                        :variant="decision === 'approved' ? 'primary' : 'destructive'"
                        size="sm"
                        :disabled="!adminComment.trim() || submitting"
                        :loading="submitting"
                        @click="submitDecision"
                    >
                        Подтвердить
                    </AdminButton>
                </div>
            </div>
        </div>
    </div>
</template>
