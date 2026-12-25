<script setup>
import { ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminBadge from '@/Components/Admin/UI/AdminBadge.vue';
import AdminPagination from '@/Components/Admin/AdminPagination.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    items: Object,
    filters: Object,
    counts: Object,
});

const search = ref(props.filters?.search || '');

const STATUS_LABELS = {
    pending: 'Ожидает',
    has_remarks: 'С замечаниями',
    approved: 'Одобрено',
    rejected: 'Отклонено',
};

const FIELD_LABELS = {
    about: 'О себе',
    voice: 'Аудио',
    avatar: 'Аватар',
};

function badgeVariant(status) {
    return { pending: 'warning', has_remarks: 'warning', approved: 'success', rejected: 'danger' }[status] || 'neutral';
}

function setStatus(status) {
    router.get(route('admin.profile-moderation.index'), { status, search: search.value || undefined }, { preserveState: false });
}

function doSearch() {
    router.get(route('admin.profile-moderation.index'), { status: props.filters?.status || 'pending', search: search.value || undefined }, { preserveState: false });
}
</script>

<template>
    <div class="space-y-6">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-zinc-100">Модерация профилей</h1>
            <p class="text-xs text-zinc-400 mt-1">Проверка изменений полей «О себе», аудиовизитки и аватарок всех пользователей.</p>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 overflow-x-auto text-xs">
                <button
                    v-for="tab in [
                        { key: 'pending', label: 'Ожидают', count: counts?.pending ?? 0 },
                        { key: 'has_remarks', label: 'С замечаниями', count: counts?.has_remarks ?? 0 },
                        { key: 'approved', label: 'Одобрено', count: counts?.approved ?? 0 },
                        { key: 'rejected', label: 'Отклонено', count: counts?.rejected ?? 0 },
                        { key: 'all', label: 'Все', count: counts?.all ?? 0 },
                    ]"
                    :key="tab.key"
                    class="px-3 py-1.5 rounded-lg border text-xs font-medium transition flex items-center gap-2"
                    :class="(filters?.status || 'pending') === tab.key ? 'border-violet-500/50 bg-violet-500/15 text-violet-300' : 'border-zinc-800 bg-zinc-900/60 text-zinc-400 hover:text-zinc-200'"
                    @click="setStatus(tab.key)"
                >
                    <span>{{ tab.label }}</span>
                    <span class="px-1.5 rounded bg-zinc-800 text-[10px]">{{ tab.count }}</span>
                </button>
            </div>

            <form class="flex items-center gap-2" @submit.prevent="doSearch">
                <input
                    v-model="search"
                    type="text"
                    placeholder="Ник или эл. почта..."
                    class="h-9 px-3 rounded-lg border border-zinc-800 bg-zinc-900 text-xs text-zinc-100 placeholder-zinc-500 focus:outline-none focus:border-violet-500"
                />
                <button type="submit" class="h-9 px-3.5 rounded-lg bg-zinc-800 border border-zinc-700 text-xs font-medium text-zinc-200 hover:bg-zinc-700 transition">Найти</button>
            </form>
        </div>

        <div class="rounded-xl border border-zinc-800 bg-zinc-900/60 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-zinc-800 bg-zinc-950/40 text-zinc-400">
                        <th class="py-3 px-4">#</th>
                        <th class="py-3 px-4">Пользователь</th>
                        <th class="py-3 px-4">Поля</th>
                        <th class="py-3 px-4">Статус</th>
                        <th class="py-3 px-4">Создано</th>
                        <th class="py-3 px-4 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-800/60 text-zinc-300">
                    <tr v-if="!items?.data?.length">
                        <td colspan="6" class="py-10 text-center text-zinc-500">Запросов на модерацию нет</td>
                    </tr>
                    <tr v-for="item in items?.data" :key="item.id" class="hover:bg-zinc-800/30">
                        <td class="py-3 px-4 font-mono text-zinc-500">#{{ item.id }}</td>
                        <td class="py-3 px-4">
                            <div class="font-medium text-zinc-100">{{ item.user.name }}</div>
                            <div class="text-[11px] text-zinc-500">{{ item.user.email }}</div>
                        </td>
                        <td class="py-3 px-4">
                            <div class="flex flex-wrap gap-1">
                                <span v-for="f in item.changed_fields" :key="f" class="px-2 py-0.5 rounded bg-zinc-800 text-[11px]">
                                    {{ FIELD_LABELS[f] || f }}
                                </span>
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            <AdminBadge :variant="badgeVariant(item.status)" size="sm">
                                {{ STATUS_LABELS[item.status] || item.status }}
                            </AdminBadge>
                        </td>
                        <td class="py-3 px-4 font-mono text-[11px] text-zinc-500">{{ item.created_at }}</td>
                        <td class="py-3 px-4 text-right">
                            <Link :href="route('admin.profile-moderation.show', item.id)" class="text-violet-400 hover:underline">
                                {{ ['pending', 'has_remarks'].includes(item.status) ? 'Проверить →' : 'Открыть →' }}
                            </Link>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="items?.links?.length > 3" class="p-4 border-t border-zinc-800">
                <AdminPagination :pagination="items" />
            </div>
        </div>
    </div>
</template>
