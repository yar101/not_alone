<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminBadge from '@/Components/Admin/UI/AdminBadge.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    requestItem: Object,
});

const decision = ref('');
const adminComment = ref(props.requestItem?.admin_comment || '');
const flagged = ref(
    Object.entries(props.requestItem?.fields || {})
        .filter(([, f]) => f.flagged)
        .map(([k]) => k)
);
const fieldComments = ref(
    Object.fromEntries(
        Object.entries(props.requestItem?.fields || {}).map(([k, f]) => [k, f.admin_comment || ''])
    )
);
const submitting = ref(false);

const STATUS_LABELS = {
    pending: 'Ожидает проверки',
    has_remarks: 'С замечаниями',
    approved: 'Одобрено',
    rejected: 'Отклонено',
};

function statusVariant(status) {
    return { pending: 'warning', has_remarks: 'warning', approved: 'success', rejected: 'danger' }[status] || 'neutral';
}

function toggleFlag(key) {
    const idx = flagged.value.indexOf(key);
    if (idx === -1) flagged.value.push(key);
    else flagged.value.splice(idx, 1);
}

function submit() {
    if (!decision.value || submitting.value) return;
    submitting.value = true;
    router.post(
        route('admin.profile-moderation.decide', props.requestItem.id),
        {
            decision: decision.value,
            flagged_fields: flagged.value,
            field_comments: fieldComments.value,
            admin_comment: adminComment.value || null,
        },
        { onFinish: () => { submitting.value = false; } }
    );
}
</script>

<template>
    <div class="space-y-6 max-w-4xl">
        <div class="flex items-center justify-between gap-4 border-b border-zinc-800 pb-4">
            <div>
                <Link :href="route('admin.profile-moderation.index')" class="text-xs text-violet-400 hover:underline">← К списку</Link>
                <h1 class="text-xl font-bold text-zinc-100 mt-1">
                    Модерация профиля #{{ requestItem.id }} — {{ requestItem.user.name }}
                </h1>
                <p class="text-xs text-zinc-500">{{ requestItem.user.email }} · создано {{ requestItem.created_at }}</p>
            </div>
            <AdminBadge :variant="statusVariant(requestItem.status)">
                {{ STATUS_LABELS[requestItem.status] || requestItem.status }}
            </AdminBadge>
        </div>

        <div class="space-y-4">
            <div
                v-for="(field, key) in requestItem.fields"
                :key="key"
                class="p-4 rounded-xl border border-zinc-800 bg-zinc-900/60 space-y-3 text-xs"
            >
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold text-zinc-100">{{ field.label }}</h2>
                    <label v-if="['pending', 'has_remarks'].includes(requestItem.status)" class="flex items-center gap-2 text-zinc-400 cursor-pointer">
                        <input type="checkbox" :checked="flagged.includes(key)" @change="toggleFlag(key)" />
                        <span>Отметить с замечанием</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div class="p-3 rounded-lg bg-zinc-950 border border-zinc-800 space-y-2">
                        <div class="text-[11px] text-zinc-500 uppercase">Текущее (в профиле)</div>
                        <template v-if="key === 'about'">
                            <p class="text-zinc-300 whitespace-pre-wrap">{{ field.current || '— пусто —' }}</p>
                        </template>
                        <template v-else-if="key === 'voice'">
                            <audio v-if="field.current" :src="field.current" controls class="w-full" />
                            <span v-else class="text-zinc-500">— нет —</span>
                        </template>
                        <template v-else-if="key === 'avatar'">
                            <img v-if="field.current" :src="field.current" class="w-32 h-32 rounded-xl object-cover border border-zinc-700" alt="" />
                            <span v-else class="text-zinc-500">— нет —</span>
                        </template>
                    </div>

                    <div class="p-3 rounded-lg bg-violet-950/20 border border-violet-500/30 space-y-2">
                        <div class="text-[11px] text-violet-300 uppercase">Предлагаемое (на проверку)</div>
                        <template v-if="key === 'about'">
                            <p class="text-zinc-100 whitespace-pre-wrap">{{ field.pending || '— пусто —' }}</p>
                        </template>
                        <template v-else-if="key === 'voice'">
                            <audio v-if="field.pending" :src="field.pending" controls class="w-full" />
                            <span v-else class="text-zinc-500">— нет —</span>
                        </template>
                        <template v-else-if="key === 'avatar'">
                            <img v-if="field.pending" :src="field.pending" class="w-32 h-32 rounded-xl object-cover border border-violet-500/50" alt="" />
                            <span v-else class="text-zinc-500">— нет —</span>
                        </template>
                    </div>
                </div>

                <div v-if="flagged.includes(key) && ['pending', 'has_remarks'].includes(requestItem.status)">
                    <input
                        v-model="fieldComments[key]"
                        type="text"
                        placeholder="Комментарий по этому полю..."
                        class="w-full px-3 py-2 rounded-lg border border-zinc-700 bg-zinc-950 text-xs text-zinc-100"
                    />
                </div>
            </div>
        </div>

        <div v-if="['pending', 'has_remarks'].includes(requestItem.status)" class="p-4 rounded-xl border border-zinc-800 bg-zinc-900/60 space-y-3 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <button
                    type="button"
                    class="p-3 rounded-lg border text-left"
                    :class="decision === 'approved' ? 'border-emerald-500 bg-emerald-500/20 text-emerald-200' : 'border-zinc-800 bg-zinc-950 text-zinc-400'"
                    @click="decision = 'approved'"
                >
                    <div class="font-semibold">Одобрить всё</div>
                    <div class="text-[10px] opacity-75">Применить изменения к профилю</div>
                </button>
                <button
                    type="button"
                    class="p-3 rounded-lg border text-left"
                    :class="decision === 'has_remarks' ? 'border-amber-500 bg-amber-500/20 text-amber-200' : 'border-zinc-800 bg-zinc-950 text-zinc-400'"
                    @click="decision = 'has_remarks'"
                >
                    <div class="font-semibold">Отправить с замечаниями</div>
                    <div class="text-[10px] opacity-75">Старое остаётся в профиле</div>
                </button>
                <button
                    type="button"
                    class="p-3 rounded-lg border text-left"
                    :class="decision === 'rejected' ? 'border-rose-500 bg-rose-500/20 text-rose-200' : 'border-zinc-800 bg-zinc-950 text-zinc-400'"
                    @click="decision = 'rejected'"
                >
                    <div class="font-semibold">Отклонить</div>
                    <div class="text-[10px] opacity-75">Новые файлы будут удалены</div>
                </button>
            </div>

            <textarea
                v-model="adminComment"
                rows="2"
                placeholder="Общий комментарий модератора (необязательно)..."
                class="w-full px-3 py-2 rounded-lg border border-zinc-800 bg-zinc-950 text-xs text-zinc-100"
            />

            <div class="flex justify-end">
                <AdminButton variant="primary" size="sm" :disabled="!decision || submitting" :loading="submitting" @click="submit">
                    Сохранить решение
                </AdminButton>
            </div>
        </div>
    </div>
</template>
