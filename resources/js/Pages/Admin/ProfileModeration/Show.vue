<script setup>
import { ref, computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminBadge from '@/Components/Admin/UI/AdminBadge.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    requestItem: Object,
});

const fieldKeys = computed(() => Object.keys(props.requestItem?.fields || {}));
const canModerate = computed(() => ['pending', 'has_remarks'].includes(props.requestItem?.status));

// Per-field independent decisions: media fields (`avatar`, `voice`) only allow approved / rejected
const fieldDecisions = ref(
    Object.fromEntries(
        Object.keys(props.requestItem?.fields || {}).map((k) => [k, 'approved'])
    )
);
const fieldComments = ref(
    Object.fromEntries(
        Object.entries(props.requestItem?.fields || {}).map(([k, f]) => [k, f.admin_comment || ''])
    )
);
const adminComment = ref(props.requestItem?.admin_comment || '');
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

function isMediaField(key) {
    return key === 'avatar' || key === 'voice';
}

function setAllDecisions(val) {
    for (const k of fieldKeys.value) {
        fieldDecisions.value[k] = val;
    }
}

const hasAnySelection = computed(() =>
    fieldKeys.value.length > 0 && fieldKeys.value.every((k) => Boolean(fieldDecisions.value[k]))
);

function submit() {
    if (!hasAnySelection.value || submitting.value) return;
    submitting.value = true;
    router.post(
        route('admin.profile-moderation.decide', props.requestItem.id),
        {
            field_decisions: fieldDecisions.value,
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
                <Link :href="route('admin.profile-moderation.index')" class="text-xs text-violet-400 hover:underline">
                    <i class="fa-solid fa-arrow-left mr-1"></i> К списку
                </Link>
                <h1 class="text-xl font-bold text-zinc-100 mt-1">
                    Модерация профиля #{{ requestItem.id }} — {{ requestItem.user.name }}
                </h1>
                <p class="text-xs text-zinc-500">{{ requestItem.user.email }} · создано {{ requestItem.created_at }}</p>
            </div>
            <AdminBadge :variant="statusVariant(requestItem.status)">
                {{ STATUS_LABELS[requestItem.status] || requestItem.status }}
            </AdminBadge>
        </div>

        <div v-if="canModerate && fieldKeys.length > 1" class="flex flex-wrap items-center gap-2 text-xs">
            <span class="text-zinc-500 mr-1">Быстрый выбор:</span>
            <button
                type="button"
                class="px-3 py-1.5 rounded-lg border border-emerald-500/40 bg-emerald-500/10 text-emerald-200 hover:bg-emerald-500/20"
                @click="setAllDecisions('approved')"
            >
                <i class="fa-solid fa-check mr-1"></i> Одобрить всё
            </button>
            <button
                type="button"
                class="px-3 py-1.5 rounded-lg border border-rose-500/40 bg-rose-500/10 text-rose-200 hover:bg-rose-500/20"
                @click="setAllDecisions('rejected')"
            >
                <i class="fa-solid fa-xmark mr-1"></i> Отклонить всё
            </button>
        </div>

        <div class="space-y-4">
            <div
                v-for="(field, key) in requestItem.fields"
                :key="key"
                class="p-4 rounded-xl border border-zinc-800 bg-zinc-900/60 space-y-3 text-xs"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-zinc-100">{{ field.label }}</h2>

                    <div v-if="canModerate" class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-lg border transition"
                            :class="fieldDecisions[key] === 'approved'
                                ? 'border-emerald-500 bg-emerald-500/20 text-emerald-200'
                                : 'border-zinc-700 bg-zinc-950 text-zinc-400 hover:border-zinc-600'"
                            @click="fieldDecisions[key] = 'approved'"
                        >
                            <i class="fa-solid fa-check mr-1"></i> Одобрить
                        </button>
                        <button
                            v-if="!isMediaField(key)"
                            type="button"
                            class="px-2.5 py-1 rounded-lg border transition"
                            :class="fieldDecisions[key] === 'has_remarks'
                                ? 'border-amber-500 bg-amber-500/20 text-amber-200'
                                : 'border-zinc-700 bg-zinc-950 text-zinc-400 hover:border-zinc-600'"
                            @click="fieldDecisions[key] = 'has_remarks'"
                        >
                            <i class="fa-solid fa-triangle-exclamation mr-1"></i> С замечанием
                        </button>
                        <button
                            type="button"
                            class="px-2.5 py-1 rounded-lg border transition"
                            :class="fieldDecisions[key] === 'rejected'
                                ? 'border-rose-500 bg-rose-500/20 text-rose-200'
                                : 'border-zinc-700 bg-zinc-950 text-zinc-400 hover:border-zinc-600'"
                            @click="fieldDecisions[key] = 'rejected'"
                        >
                            <i class="fa-solid fa-xmark mr-1"></i> Отклонить
                        </button>
                    </div>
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

                <div v-if="canModerate && fieldDecisions[key] !== 'approved'" class="space-y-1.5">
                    <input
                        v-model="fieldComments[key]"
                        type="text"
                        :placeholder="fieldDecisions[key] === 'has_remarks' ? 'Опишите, что нужно поправить в тексте...' : 'Причина отклонения (будет показана пользователю)...'"
                        class="w-full px-3 py-2 rounded-lg border border-zinc-700 bg-zinc-950 text-xs text-zinc-100"
                    />
                    <p v-if="isMediaField(key)" class="text-[11px] text-rose-300/80">
                        <i class="fa-solid fa-trash-can mr-1"></i>
                        При отклонении файл сразу удаляется из хранилища, слот освобождается, а причина отправляется пользователю.
                    </p>
                </div>

                <div v-else-if="!canModerate && field.admin_comment" class="p-2.5 rounded-lg border border-rose-500/30 bg-rose-500/10 text-rose-200">
                    {{ field.admin_comment }}
                </div>
            </div>
        </div>

        <div v-if="canModerate" class="p-4 rounded-xl border border-zinc-800 bg-zinc-900/60 space-y-3 text-xs">
            <textarea
                v-model="adminComment"
                rows="2"
                placeholder="Общий комментарий модератора (необязательно)..."
                class="w-full px-3 py-2 rounded-lg border border-zinc-800 bg-zinc-950 text-xs text-zinc-100"
            />

            <div class="flex justify-end">
                <AdminButton variant="primary" size="sm" :disabled="!hasAnySelection || submitting" :loading="submitting" @click="submit">
                    Сохранить решение
                </AdminButton>
            </div>
        </div>
    </div>
</template>
