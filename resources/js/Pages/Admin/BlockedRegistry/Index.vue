<script setup>
import { ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminBadge from '@/Components/Admin/UI/AdminBadge.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminPagination from '@/Components/Admin/AdminPagination.vue';
import { Lock, Search } from '@element-plus/icons-vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    entries: Object,
    logs: Object,
    filters: Object,
    stats: Object,
});

const search = ref(props.filters?.search || '');
const activeTab = ref(props.filters?.tab || 'entries');

function applySearch() {
    router.get(route('admin.blocked-registry.index'), {
        search: search.value || undefined,
        tab: activeTab.value,
    }, { preserveState: true, preserveScroll: true });
}

function resetSearch() {
    search.value = '';
    applySearch();
}

function switchTab(tab) {
    activeTab.value = tab;
    router.get(route('admin.blocked-registry.index'), {
        search: search.value || undefined,
        tab,
    }, { preserveState: true, preserveScroll: true });
}

function fmtDate(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleString('ru-RU', {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit',
    });
}

const ACTION_LABELS = {
    create: 'Добавление при бане',
    remove_on_unban: 'Удаление при разбане',
    expire_cleanup: 'Автоочистка (3 года)',
    view: 'Просмотр реестра',
    search: 'Поиск по реестру',
};

function actionVariant(action) {
    if (action === 'create') return 'danger';
    if (action === 'remove_on_unban') return 'success';
    if (action === 'expire_cleanup') return 'warning';
    return 'neutral';
}
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-zinc-100 flex items-center gap-2.5">
                    <el-icon class="text-rose-400"><Lock /></el-icon>
                    <span>Реестр заблокированных</span>
                </h1>
                <p class="text-xs text-zinc-400 mt-1 max-w-2xl">
                    Хранение хэшей (HMAC-SHA256) электронной почты и телефонов СБП сроком 3 года (п. 10.3 Оферты).
                    Каждое обращение фиксируется в неизменяемом журнале аудита.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <span class="px-3 py-1.5 rounded-lg border border-zinc-800 bg-zinc-900/80 text-xs text-zinc-300">
                    Активных записей: <strong class="text-zinc-100 font-mono">{{ stats?.active_count ?? 0 }}</strong>
                </span>
                <span class="px-3 py-1.5 rounded-lg border border-zinc-800 bg-zinc-900/80 text-xs text-zinc-300">
                    В журнале: <strong class="text-zinc-100 font-mono">{{ stats?.total_logs ?? 0 }}</strong>
                </span>
            </div>
        </div>

        <!-- Tabs & Search -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 text-xs overflow-x-auto">
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border text-xs font-medium transition flex items-center gap-2 whitespace-nowrap"
                    :class="activeTab === 'entries'
                        ? 'border-violet-500/50 bg-violet-500/15 text-violet-300'
                        : 'border-zinc-800 bg-zinc-900/60 text-zinc-400 hover:text-zinc-200'"
                    @click="switchTab('entries')"
                >
                    <span>Записи</span>
                    <span class="px-1.5 rounded bg-zinc-800 text-[10px] font-mono">{{ entries?.total ?? 0 }}</span>
                </button>
                <button
                    type="button"
                    class="px-3 py-1.5 rounded-lg border text-xs font-medium transition flex items-center gap-2 whitespace-nowrap"
                    :class="activeTab === 'logs'
                        ? 'border-violet-500/50 bg-violet-500/15 text-violet-300'
                        : 'border-zinc-800 bg-zinc-900/60 text-zinc-400 hover:text-zinc-200'"
                    @click="switchTab('logs')"
                >
                    <span>Журнал обращений</span>
                    <span class="px-1.5 rounded bg-zinc-800 text-[10px] font-mono">{{ logs?.total ?? 0 }}</span>
                </button>
            </div>

            <form v-if="activeTab === 'entries'" class="flex items-center gap-2 w-full lg:w-auto" @submit.prevent="applySearch">
                <div class="flex items-center gap-2 h-9 px-3 flex-1 lg:w-80 rounded-lg border border-zinc-800 bg-zinc-900/80 focus-within:border-violet-500">
                    <el-icon class="text-zinc-500 shrink-0"><Search /></el-icon>
                    <input
                        id="blocked-registry-search"
                        v-model="search"
                        name="search"
                        type="text"
                        placeholder="Ник, пункт, IP, эл. почта или телефон..."
                        class="w-full h-full bg-transparent text-xs text-zinc-100 placeholder-zinc-500 focus:outline-none border-0 p-0"
                    />
                </div>
                <AdminButton type="submit" variant="primary" size="sm">Найти</AdminButton>
                <AdminButton v-if="search" type="button" variant="outline" size="sm" @click="resetSearch">Сбросить</AdminButton>
            </form>
        </div>

        <!-- Entries Table -->
        <div v-if="activeTab === 'entries'" class="rounded-xl border border-zinc-800 bg-zinc-900/60 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-zinc-800 bg-zinc-950/40 text-zinc-400">
                            <th class="py-3 px-4 font-medium">#</th>
                            <th class="py-3 px-4 font-medium">Аккаунт</th>
                            <th class="py-3 px-4 font-medium">Хэш эл. почты</th>
                            <th class="py-3 px-4 font-medium">Хэш телефона</th>
                            <th class="py-3 px-4 font-medium">IP / Устройство</th>
                            <th class="py-3 px-4 font-medium">Пункт / Причина</th>
                            <th class="py-3 px-4 font-medium">Заблокирован</th>
                            <th class="py-3 px-4 font-medium">Хранится до</th>
                            <th class="py-3 px-4 font-medium">Админ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-800/60 text-zinc-300">
                        <tr v-if="!entries?.data?.length">
                            <td colspan="9" class="py-12 text-center text-zinc-500">Записи не найдены.</td>
                        </tr>
                        <tr v-for="item in entries?.data" :key="item.id" class="hover:bg-zinc-800/30 transition">
                            <td class="py-3 px-4 font-mono text-zinc-500">#{{ item.id }}</td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-zinc-100">{{ item.nickname || '—' }}</div>
                                <div v-if="item.user_id" class="text-[11px]">
                                    <Link :href="route('admin.users.show', item.user_id)" class="text-violet-400 hover:underline">
                                        Пользователь #{{ item.user_id }}
                                    </Link>
                                </div>
                            </td>
                            <td class="py-3 px-4"><code class="font-mono text-[11px] text-zinc-400">{{ item.email_hash_preview }}</code></td>
                            <td class="py-3 px-4"><code class="font-mono text-[11px] text-zinc-400">{{ item.phone_hash_preview || '—' }}</code></td>
                            <td class="py-3 px-4">
                                <div class="font-mono text-[11px]">{{ item.ip_address || '—' }}</div>
                                <div v-if="item.device_fingerprint_preview" class="text-[10px] text-zinc-500 font-mono">
                                    {{ item.device_fingerprint_preview }}
                                </div>
                            </td>
                            <td class="py-3 px-4 max-w-[200px]">{{ item.rule_reference }}</td>
                            <td class="py-3 px-4 font-mono text-[11px] text-zinc-400 whitespace-nowrap">{{ fmtDate(item.blocked_at) }}</td>
                            <td class="py-3 px-4 font-mono text-[11px] text-zinc-400 whitespace-nowrap">{{ fmtDate(item.expires_at) }}</td>
                            <td class="py-3 px-4 text-zinc-300">{{ item.admin_name || 'Система' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="entries?.links?.length > 3" class="p-4 border-t border-zinc-800">
                <AdminPagination :pagination="entries" />
            </div>
        </div>

        <!-- Access Logs Table -->
        <div v-else class="rounded-xl border border-zinc-800 bg-zinc-900/60 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-zinc-800 bg-zinc-950/40 text-zinc-400">
                            <th class="py-3 px-4 font-medium">#</th>
                            <th class="py-3 px-4 font-medium">Дата</th>
                            <th class="py-3 px-4 font-medium">Действие</th>
                            <th class="py-3 px-4 font-medium">Запись</th>
                            <th class="py-3 px-4 font-medium">Администратор</th>
                            <th class="py-3 px-4 font-medium">IP</th>
                            <th class="py-3 px-4 font-medium">User-Agent</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-800/60 text-zinc-300">
                        <tr v-if="!logs?.data?.length">
                            <td colspan="7" class="py-12 text-center text-zinc-500">Журнал пока пуст.</td>
                        </tr>
                        <tr v-for="log in logs?.data" :key="log.id" class="hover:bg-zinc-800/30 transition">
                            <td class="py-3 px-4 font-mono text-zinc-500">#{{ log.id }}</td>
                            <td class="py-3 px-4 font-mono text-[11px] text-zinc-400 whitespace-nowrap">{{ fmtDate(log.created_at) }}</td>
                            <td class="py-3 px-4">
                                <AdminBadge :variant="actionVariant(log.action)" size="sm">
                                    {{ ACTION_LABELS[log.action] || log.action }}
                                </AdminBadge>
                            </td>
                            <td class="py-3 px-4 font-mono text-zinc-400">{{ log.entry_id ? `#${log.entry_id}` : '—' }}</td>
                            <td class="py-3 px-4">{{ log.admin_name }}</td>
                            <td class="py-3 px-4 font-mono text-[11px] text-zinc-400">{{ log.ip_address || '—' }}</td>
                            <td class="py-3 px-4 max-w-[240px] truncate text-[11px] text-zinc-500" :title="log.user_agent || undefined">{{ log.user_agent || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="logs?.links?.length > 3" class="p-4 border-t border-zinc-800">
                <AdminPagination :pagination="logs" />
            </div>
        </div>
    </div>
</template>
