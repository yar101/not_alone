<script setup>
import { ref, watch, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { ElMessageBox, ElMessage } from 'element-plus';
import draggable from 'vuedraggable';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminPageHeader from '@/Components/Admin/AdminPageHeader.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminModal from '@/Components/Admin/UI/AdminModal.vue';
import AdminInput from '@/Components/Admin/UI/AdminInput.vue';
import HtmlEditor from '@/Components/Admin/HtmlEditor.vue';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    sections: { type: Array, default: () => [] },
    audienceOptions: { type: Array, default: () => [] },
    placeholderHints: { type: Array, default: () => [] },
});

const sectionsList = ref([...props.sections]);
const selectedSectionId = ref(props.sections[0]?.id || null);

const selectedSection = computed(() =>
    props.sections.find((s) => s.id === selectedSectionId.value) || null
);

const itemsList = ref([]);

const audienceLabelMap = computed(() => {
    const map = {};
    for (const opt of props.audienceOptions) {
        map[opt.value] = opt.label;
    }
    return map;
});

watch(
    () => props.sections,
    (newVal) => {
        sectionsList.value = [...newVal];
        if (!selectedSectionId.value && newVal.length > 0) {
            selectedSectionId.value = newVal[0].id;
        }
    },
    { deep: true }
);

watch(
    selectedSection,
    (sec) => {
        itemsList.value = sec ? [...(sec.items || [])] : [];
    },
    { immediate: true, deep: true }
);

function selectSection(id) {
    selectedSectionId.value = id;
}

// ─── Reorder ──────────────────────────────────────────────────
function handleSectionsReorder() {
    const ids = sectionsList.value.map((s) => s.id);
    router.post(route('admin.idol-guide.sections.reorder'), { ids }, {
        preserveScroll: true,
        onSuccess: () => ElMessage.success('Порядок разделов обновлён'),
    });
}

function handleItemsReorder() {
    const ids = itemsList.value.map((i) => i.id);
    router.post(route('admin.idol-guide.items.reorder'), { ids }, {
        preserveScroll: true,
        onSuccess: () => ElMessage.success('Порядок вопросов обновлён'),
    });
}

// ─── Section Modal ────────────────────────────────────────────
const sectionModalOpen = ref(false);
const editingSection = ref(null);
const sectionForm = ref({
    title: '',
    slug: '',
    audience: 'client',
    description: '',
    icon: '',
    is_active: true,
});

function openCreateSection() {
    editingSection.value = null;
    sectionForm.value = {
        title: '',
        slug: '',
        audience: 'client',
        description: '',
        icon: 'fa-solid fa-star',
        is_active: true,
    };
    sectionModalOpen.value = true;
}

function openEditSection(sec) {
    editingSection.value = sec;
    sectionForm.value = {
        title: sec.title || '',
        slug: sec.slug || '',
        audience: sec.audience || 'idol',
        description: sec.description || '',
        icon: sec.icon || '',
        is_active: Boolean(sec.is_active),
    };
    sectionModalOpen.value = true;
}

function saveSection() {
    if (!sectionForm.value.title.trim()) return;

    const payload = { ...sectionForm.value };
    if (editingSection.value) {
        router.patch(route('admin.idol-guide.sections.update', editingSection.value.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                sectionModalOpen.value = false;
                ElMessage.success('Раздел обновлён');
            },
        });
    } else {
        router.post(route('admin.idol-guide.sections.store'), payload, {
            preserveScroll: true,
            onSuccess: () => {
                sectionModalOpen.value = false;
                ElMessage.success('Раздел создан');
            },
        });
    }
}

function deleteSection(sec) {
    ElMessageBox.confirm(
        `Удалить раздел «${sec.title}» и все его вопросы?`,
        'Подтверждение удаления',
        { confirmButtonText: 'Удалить', cancelButtonText: 'Отмена', type: 'warning' }
    ).then(() => {
        router.delete(route('admin.idol-guide.sections.destroy', sec.id), {
            preserveScroll: true,
            onSuccess: () => {
                if (selectedSectionId.value === sec.id) {
                    selectedSectionId.value = props.sections.find((s) => s.id !== sec.id)?.id || null;
                }
                ElMessage.success('Раздел удалён');
            },
        });
    }).catch(() => {});
}

// ─── Item Modal ───────────────────────────────────────────────
const itemModalOpen = ref(false);
const editingItem = ref(null);
const itemForm = ref({
    section_id: null,
    title: '',
    slug: '',
    content: '',
    cta_label: '',
    cta_url: '',
    is_active: true,
});

function openCreateItem() {
    if (!selectedSectionId.value) return;
    editingItem.value = null;
    itemForm.value = {
        section_id: selectedSectionId.value,
        title: '',
        slug: '',
        content: '',
        cta_label: '',
        cta_url: '',
        is_active: true,
    };
    itemModalOpen.value = true;
}

function openEditItem(item) {
    editingItem.value = item;
    itemForm.value = {
        section_id: item.section_id,
        title: item.title || '',
        slug: item.slug || '',
        content: item.content || '',
        cta_label: item.cta_label || '',
        cta_url: item.cta_url || '',
        is_active: Boolean(item.is_active),
    };
    itemModalOpen.value = true;
}

function saveItem() {
    if (!itemForm.value.title.trim() || !itemForm.value.content.trim()) return;

    const payload = { ...itemForm.value };
    if (editingItem.value) {
        router.patch(route('admin.idol-guide.items.update', editingItem.value.id), payload, {
            preserveScroll: true,
            onSuccess: () => {
                itemModalOpen.value = false;
                ElMessage.success('Вопрос обновлён');
            },
        });
    } else {
        router.post(route('admin.idol-guide.items.store'), payload, {
            preserveScroll: true,
            onSuccess: () => {
                itemModalOpen.value = false;
                ElMessage.success('Вопрос создан');
            },
        });
    }
}

function deleteItem(item) {
    ElMessageBox.confirm(
        `Удалить вопрос «${item.title}»?`,
        'Подтверждение удаления',
        { confirmButtonText: 'Удалить', cancelButtonText: 'Отмена', type: 'warning' }
    ).then(() => {
        router.delete(route('admin.idol-guide.items.destroy', item.id), {
            preserveScroll: true,
            onSuccess: () => ElMessage.success('Вопрос удалён'),
        });
    }).catch(() => {});
}

async function copyToken(token) {
    try {
        await navigator.clipboard.writeText(token);
        ElMessage.success(`Скопировано: ${token}`);
    } catch {
        ElMessage.info(`Токен: ${token}`);
    }
}
</script>

<template>
    <div class="space-y-5">
        <AdminPageHeader
            title="FAQ (/guide)"
            subtitle="Текстовый FAQ для не-айдолов и айдолов с живыми плейсхолдерами"
        >
            <template #actions>
                <a
                    href="/guide"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-zinc-700 text-zinc-200 hover:bg-zinc-800 transition-colors"
                >
                    Открыть FAQ
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                        <polyline points="15 3 21 3 21 9" />
                        <line x1="10" y1="14" x2="21" y2="3" />
                    </svg>
                </a>
                <AdminButton variant="primary" size="sm" @click="openCreateSection">
                    + Раздел
                </AdminButton>
            </template>
        </AdminPageHeader>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Left: Sections (5 cols) -->
            <div class="lg:col-span-5 bg-zinc-900/60 border border-zinc-800 rounded-xl overflow-hidden shadow-sm">
                <div class="flex items-center justify-between px-4 py-3 border-b border-zinc-800 bg-zinc-950/40">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider text-zinc-300">Разделы</div>
                        <div class="text-[11px] text-zinc-500">Перетащите для изменения порядка</div>
                    </div>
                    <AdminButton variant="outline" size="sm" @click="openCreateSection">+ Добавить</AdminButton>
                </div>

                <div class="p-3">
                    <draggable
                        v-model="sectionsList"
                        item-key="id"
                        handle=".drag-handle"
                        ghost-class="opacity-40"
                        class="space-y-2"
                        @end="handleSectionsReorder"
                    >
                        <template #item="{ element }">
                            <div
                                class="group flex items-center justify-between p-3 rounded-lg border transition-colors cursor-pointer"
                                :class="selectedSectionId === element.id
                                    ? 'bg-violet-500/10 border-violet-500/40 text-zinc-100'
                                    : 'bg-zinc-950/40 border-zinc-800/80 text-zinc-300 hover:border-zinc-700'"
                                @click="selectSection(element.id)"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="drag-handle p-1 cursor-grab active:cursor-grabbing text-zinc-500 hover:text-zinc-300" title="Перетащить" @click.stop>
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <circle cx="9" cy="5" r="1.5" /><circle cx="9" cy="12" r="1.5" /><circle cx="9" cy="19" r="1.5" />
                                            <circle cx="15" cy="5" r="1.5" /><circle cx="15" cy="12" r="1.5" /><circle cx="15" cy="19" r="1.5" />
                                        </svg>
                                    </span>

                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <i v-if="element.icon" :class="[element.icon, 'text-xs text-pink-300/80 shrink-0']" />
                                            <span class="text-sm font-medium truncate">{{ element.title }}</span>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                            <span
                                                class="text-[10px] font-medium px-1.5 py-0.5 rounded"
                                                :class="element.is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-800 text-zinc-500'"
                                            >
                                                {{ element.is_active ? 'Активен' : 'Скрыт' }}
                                            </span>
                                            <span
                                                class="text-[10px] font-medium px-1.5 py-0.5 rounded"
                                                :class="element.audience === 'idol'
                                                    ? 'bg-pink-500/15 text-pink-300'
                                                    : element.audience === 'client'
                                                        ? 'bg-sky-500/15 text-sky-300'
                                                        : 'bg-zinc-700/50 text-zinc-300'"
                                            >
                                                {{ audienceLabelMap[element.audience] || element.audience }}
                                            </span>
                                            <span class="text-[11px] text-zinc-500">{{ element.items?.length || 0 }} вопр.</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1 opacity-80 group-hover:opacity-100">
                                    <button
                                        type="button"
                                        class="p-1.5 rounded hover:bg-zinc-800 text-zinc-400 hover:text-zinc-200"
                                        title="Редактировать"
                                        @click.stop="openEditSection(element)"
                                    >
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        class="p-1.5 rounded hover:bg-rose-500/20 text-zinc-400 hover:text-rose-400"
                                        title="Удалить"
                                        @click.stop="deleteSection(element)"
                                    >
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <polyline points="3 6 5 6 21 6" />
                                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </draggable>

                    <div v-if="!sectionsList.length" class="text-center py-8 text-xs text-zinc-500 italic">
                        Разделы ещё не созданы.
                    </div>
                </div>
            </div>

            <!-- Right: Items (7 cols) -->
            <div class="lg:col-span-7 bg-zinc-900/60 border border-zinc-800 rounded-xl overflow-hidden shadow-sm">
                <div class="flex items-center justify-between px-4 py-3 border-b border-zinc-800 bg-zinc-950/40">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider text-zinc-300">
                            <span v-if="selectedSection">Вопросы: {{ selectedSection.title }}</span>
                            <span v-else>Вопросы раздела</span>
                        </div>
                        <div class="text-[11px] text-zinc-500">Перетащите для сортировки внутри раздела</div>
                    </div>
                    <AdminButton v-if="selectedSectionId" variant="primary" size="sm" @click="openCreateItem">
                        + Вопрос
                    </AdminButton>
                </div>

                <div class="p-3">
                    <div v-if="!selectedSectionId" class="text-center py-12 text-sm text-zinc-500">
                        Выберите раздел в левой колонке.
                    </div>
                    <div v-else>
                        <draggable
                            v-model="itemsList"
                            item-key="id"
                            handle=".drag-handle"
                            ghost-class="opacity-40"
                            class="space-y-2"
                            @end="handleItemsReorder"
                        >
                            <template #item="{ element }">
                                <div class="group flex items-start justify-between p-3.5 rounded-lg border border-zinc-800/80 bg-zinc-950/40 hover:border-zinc-700 transition-colors">
                                    <div class="flex items-start gap-2.5 min-w-0 flex-1 pr-3">
                                        <span class="drag-handle p-1 cursor-grab active:cursor-grabbing text-zinc-500 hover:text-zinc-300 mt-0.5" title="Перетащить">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <circle cx="9" cy="5" r="1.5" /><circle cx="9" cy="12" r="1.5" /><circle cx="9" cy="19" r="1.5" />
                                                <circle cx="15" cy="5" r="1.5" /><circle cx="15" cy="12" r="1.5" /><circle cx="15" cy="19" r="1.5" />
                                            </svg>
                                        </span>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <h4 class="text-sm font-medium text-zinc-200">{{ element.title }}</h4>
                                                <span
                                                    class="text-[10px] font-medium px-1.5 py-0.5 rounded"
                                                    :class="element.is_active ? 'bg-emerald-500/15 text-emerald-300' : 'bg-zinc-800 text-zinc-500'"
                                                >
                                                    {{ element.is_active ? 'Активен' : 'Скрыт' }}
                                                </span>
                                            </div>
                                            <div class="text-xs text-zinc-500 line-clamp-2 mt-1.5 prose prose-invert max-w-none" v-html="element.content" />
                                            <div v-if="element.cta_label && element.cta_url" class="text-[11px] text-pink-300/80 mt-1.5">
                                                CTA: «{{ element.cta_label }}» → <span class="font-mono">{{ element.cta_url }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-1 opacity-80 group-hover:opacity-100 shrink-0">
                                        <button
                                            type="button"
                                            class="p-1.5 rounded hover:bg-zinc-800 text-zinc-400 hover:text-zinc-200"
                                            title="Редактировать"
                                            @click="openEditItem(element)"
                                        >
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                                                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z" />
                                            </svg>
                                        </button>
                                        <button
                                            type="button"
                                            class="p-1.5 rounded hover:bg-rose-500/20 text-zinc-400 hover:text-rose-400"
                                            title="Удалить"
                                            @click="deleteItem(element)"
                                        >
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <polyline points="3 6 5 6 21 6" />
                                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6" />
                                            </svg>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </draggable>

                        <div v-if="!itemsList.length" class="text-center py-12 text-xs text-zinc-500 italic">
                            В этом разделе пока нет вопросов.
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Section Modal -->
        <AdminModal
            :open="sectionModalOpen"
            :title="editingSection ? 'Редактировать раздел' : 'Создать раздел'"
            description="Разделы формируют оглавление на странице /guide"
            @close="sectionModalOpen = false"
        >
            <div class="space-y-4 py-2">
                <AdminInput
                    v-model="sectionForm.title"
                    label="Название раздела"
                    placeholder="Например: Знакомство и заказы"
                    required
                />
                <div>
                    <label class="block text-xs font-semibold uppercase text-zinc-400 mb-1.5">Для кого раздел</label>
                    <select
                        v-model="sectionForm.audience"
                        class="w-full rounded-lg border border-zinc-700 bg-zinc-950/80 px-3 py-2 text-sm text-zinc-100 focus:border-violet-500 focus:outline-none"
                    >
                        <option v-for="opt in audienceOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <AdminInput
                        v-model="sectionForm.slug"
                        label="Slug (якорь URL)"
                        placeholder="Авто"
                    />
                    <AdminInput
                        v-model="sectionForm.icon"
                        label="Класс иконки (FontAwesome)"
                        placeholder="fa-solid fa-user"
                    />
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase text-zinc-400 mb-1.5">Короткое описание</label>
                    <textarea
                        v-model="sectionForm.description"
                        rows="2"
                        class="w-full rounded-lg border border-zinc-700 bg-zinc-950/60 px-3 py-2 text-sm text-zinc-100 focus:border-violet-500 focus:outline-none"
                        placeholder="Одно короткое предложение под заголовком раздела"
                    />
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-zinc-300 cursor-pointer">
                    <input v-model="sectionForm.is_active" type="checkbox" class="rounded border-zinc-600 bg-zinc-900 text-violet-500" />
                    <span>Показывать раздел на сайте</span>
                </label>
            </div>
            <template #footer>
                <div class="flex items-center justify-end gap-2">
                    <AdminButton variant="outline" size="sm" @click="sectionModalOpen = false">Отмена</AdminButton>
                    <AdminButton variant="primary" size="sm" :disabled="!sectionForm.title.trim()" @click="saveSection">
                        Сохранить
                    </AdminButton>
                </div>
            </template>
        </AdminModal>

        <!-- Item Modal -->
        <AdminModal
            :open="itemModalOpen"
            :title="editingItem ? 'Редактировать вопрос' : 'Создать вопрос'"
            :description="`Вопрос в разделе «${selectedSection?.title || ''}»`"
            size="2xl"
            @close="itemModalOpen = false"
        >
            <div class="space-y-4 py-2">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <AdminInput
                            v-model="itemForm.title"
                            label="Вопрос / заголовок"
                            placeholder="Например: Как выбрать айдола и оформить первый заказ?"
                            required
                        />
                    </div>
                    <AdminInput
                        v-model="itemForm.slug"
                        label="Slug (якорь URL)"
                        placeholder="Авто"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase text-zinc-400 mb-1.5">Ответ (HTML)</label>
                    <HtmlEditor v-model="itemForm.content" />
                </div>

                <div class="rounded-lg border border-zinc-800 bg-zinc-950/50 p-3">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-zinc-400 mb-2">
                        Доступные плейсхолдеры (клик копирует токен)
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="hint in placeholderHints"
                            :key="hint.token"
                            type="button"
                            class="px-2 py-1 rounded bg-zinc-800 hover:bg-violet-500/25 border border-zinc-700 hover:border-violet-500/40 text-[11px] font-mono text-zinc-200 transition-colors"
                            :title="hint.label"
                            @click="copyToken(hint.token)"
                        >
                            {{ hint.token }}
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <AdminInput
                        v-model="itemForm.cta_label"
                        label="Текст CTA-кнопки (необязательно)"
                        placeholder="Например: Открыть каталог"
                    />
                    <AdminInput
                        v-model="itemForm.cta_url"
                        label="URL CTA-кнопки"
                        placeholder="/catalog или {profile_url}"
                    />
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-zinc-300 cursor-pointer">
                    <input v-model="itemForm.is_active" type="checkbox" class="rounded border-zinc-600 bg-zinc-900 text-violet-500" />
                    <span>Показывать вопрос на сайте</span>
                </label>
            </div>

            <template #footer>
                <div class="flex items-center justify-end gap-2">
                    <AdminButton variant="outline" size="sm" @click="itemModalOpen = false">Отмена</AdminButton>
                    <AdminButton
                        variant="primary"
                        size="sm"
                        :disabled="!itemForm.title.trim() || !itemForm.content.trim()"
                        @click="saveItem"
                    >
                        Сохранить
                    </AdminButton>
                </div>
            </template>
        </AdminModal>
    </div>
</template>
