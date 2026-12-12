<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { Plus, Edit, Delete, Check } from '@element-plus/icons-vue';
import { ElMessage, ElMessageBox } from 'element-plus';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminPageHeader from '@/Components/Admin/AdminPageHeader.vue';
import AdminTable from '@/Components/Admin/UI/AdminTable.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminInput from '@/Components/Admin/UI/AdminInput.vue';
import AdminModal from '@/Components/Admin/UI/AdminModal.vue';
import ServicesNavTabs from '@/Components/Admin/ServicesNavTabs.vue';
import CoinIcon from '@/Components/Common/CoinIcon.vue';
import { formatMoney } from '@/Utils/money';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    limits:             Array,
    categories:         Array,
    globalLimits:       { type: Object, default: () => ({ min_price: null, max_price: null, low_rating_max_price: null }) },
    ratingLowThreshold: { type: Number, default: 30 },
});

const globalForm = useForm({
    min_price:            props.globalLimits?.min_price ?? '',
    max_price:            props.globalLimits?.max_price ?? '',
    low_rating_max_price: props.globalLimits?.low_rating_max_price ?? '',
});

function saveGlobal() {
    globalForm
        .transform((data) => ({
            min_price:            data.min_price === '' ? null : Number(data.min_price),
            max_price:            data.max_price === '' ? null : Number(data.max_price),
            low_rating_max_price: data.low_rating_max_price === '' ? null : Number(data.low_rating_max_price),
        }))
        .post(route('admin.services.price-limits.global'), {
            preserveScroll: true,
            onSuccess: () => ElMessage.success('Глобальные лимиты сохранены'),
        });
}

const showForm  = ref(false);
const editingId = ref(null);

const form = useForm({
    category_id:          '',
    min_price:            '',
    max_price:            '',
    low_rating_max_price: '',
});

const usedCategoryIds = computed(() => new Set((props.limits ?? []).map(l => l.category_id)));

function getCategoryName(cat) {
    if (!cat) return '—';
    if (typeof cat.name === 'object') return cat.name?.ru || cat.name?.en || '—';
    return cat.name_ru || cat.name || '—';
}

function openAdd() {
    editingId.value            = null;
    form.category_id          = '';
    form.min_price            = '';
    form.max_price            = '';
    form.low_rating_max_price = '';
    form.clearErrors();
    showForm.value            = true;
}

function openEdit(limit) {
    editingId.value            = limit.id;
    form.category_id          = limit.category_id;
    form.min_price            = limit.min_price ?? '';
    form.max_price            = limit.max_price ?? '';
    form.low_rating_max_price = limit.low_rating_max_price ?? '';
    form.clearErrors();
    showForm.value            = true;
}

function closeForm() {
    showForm.value  = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
}

function submit() {
    const transformed = form.transform((data) => ({
        category_id:          data.category_id,
        min_price:            data.min_price === '' ? null : Number(data.min_price),
        max_price:            data.max_price === '' ? null : Number(data.max_price),
        low_rating_max_price: data.low_rating_max_price === '' ? null : Number(data.low_rating_max_price),
    }));

    if (editingId.value) {
        transformed.patch(route('admin.services.price-limits.update', editingId.value), {
            preserveScroll: true,
            onSuccess: closeForm,
        });
    } else {
        transformed.post(route('admin.services.price-limits.store'), {
            preserveScroll: true,
            onSuccess: closeForm,
        });
    }
}

function destroyLimit(id) {
    ElMessageBox.confirm('Удалить этот лимит цены?', 'Удаление лимита', {
        confirmButtonText: 'Удалить',
        cancelButtonText: 'Отмена',
        type: 'warning',
        confirmButtonClass: 'el-button--danger',
    }).then(() => {
        router.delete(route('admin.services.price-limits.destroy', id), { preserveScroll: true });
    }).catch(() => {});
}
</script>

<template>
    <div class="space-y-6 max-w-7xl mx-auto">
        <!-- Sub-navigation Tabs -->
        <ServicesNavTabs active="price-limits" />

        <!-- Header -->
        <AdminPageHeader
            title="Лимиты цен на услуги"
            subtitle="Глобальные ограничения по умолчанию и переопределения по категориям для защиты клиентов и антифрода"
            :count="limits?.length"
        >
            <template #actions>
                <AdminButton variant="primary" @click="openAdd">
                    <template #icon><el-icon><Plus /></el-icon></template>
                    Добавить лимит категории
                </AdminButton>
            </template>
        </AdminPageHeader>

        <!-- Global default service limits -->
        <form @submit.prevent="saveGlobal" class="bg-zinc-900/60 border border-zinc-800 rounded-xl p-5 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-zinc-800 pb-3">
                <div>
                    <h3 class="text-sm font-semibold text-zinc-100 uppercase tracking-wider flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-violet-500"></span>
                        Глобальные лимиты услуг по умолчанию
                    </h3>
                    <p class="text-xs text-zinc-400 mt-0.5">
                        Применяются ко всем категориям, если для категории не задано собственное значение. Пустое поле означает отсутствие ограничения (для минимума — 1 🪙).
                    </p>
                </div>
                <AdminButton type="submit" variant="primary" size="sm" :loading="globalForm.processing">
                    <template #icon><el-icon><Check /></el-icon></template>
                    Сохранить глобальные
                </AdminButton>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <AdminInput
                    v-model="globalForm.min_price"
                    label="Минимальная цена (🪙)"
                    type="number"
                    min="1"
                    max="999999"
                    placeholder="По умолчанию: 1"
                    :error="globalForm.errors.min_price"
                />
                <AdminInput
                    v-model="globalForm.max_price"
                    label="Максимальная цена (🪙)"
                    type="number"
                    min="1"
                    max="999999"
                    placeholder="Без ограничения"
                    :error="globalForm.errors.max_price"
                />
                <AdminInput
                    v-model="globalForm.low_rating_max_price"
                    :label="`Лимит при рейтинге < ${ratingLowThreshold} (🪙)`"
                    type="number"
                    min="1"
                    max="999999"
                    placeholder="Без ограничения"
                    :error="globalForm.errors.low_rating_max_price"
                />
            </div>
        </form>

        <!-- Table -->
        <AdminTable :empty="!limits?.length" empty-title="Индивидуальные лимиты категорий ещё не настроены">
            <template #header>
                <tr>
                    <th class="py-3 px-4">Категория</th>
                    <th class="py-3 px-4">Минимальная цена</th>
                    <th class="py-3 px-4">Базовый лимит (рейтинг ≥ {{ ratingLowThreshold }})</th>
                    <th class="py-3 px-4">Лимит для новичков (рейтинг &lt; {{ ratingLowThreshold }})</th>
                    <th class="py-3 px-4 text-right">Действия</th>
                </tr>
            </template>

            <tr
                v-for="l in limits"
                :key="l.id"
                class="hover:bg-zinc-800/40 transition-colors"
            >
                <td class="py-3 px-4 font-semibold text-zinc-100">
                    {{ getCategoryName(l.category) }}
                </td>

                <td class="py-3 px-4">
                    <div v-if="l.min_price !== null" class="flex items-center gap-1.5 font-bold text-emerald-300 text-xs">
                        <span>от {{ formatMoney(l.min_price) }}</span>
                        <CoinIcon color="blue" size="xs" />
                    </div>
                    <div v-else class="text-xs text-zinc-500">
                        <template v-if="globalLimits?.min_price">
                            от {{ formatMoney(globalLimits.min_price) }} <span class="text-[10px]">(глоб.)</span>
                        </template>
                        <template v-else>от 1 (по умолч.)</template>
                    </div>
                </td>

                <td class="py-3 px-4">
                    <div v-if="l.max_price !== null" class="flex items-center gap-1.5 font-bold text-zinc-100 text-xs">
                        <span>до {{ formatMoney(l.max_price) }}</span>
                        <CoinIcon color="blue" size="xs" />
                    </div>
                    <div v-else class="text-xs text-zinc-500">
                        <template v-if="globalLimits?.max_price">
                            до {{ formatMoney(globalLimits.max_price) }} <span class="text-[10px]">(глоб.)</span>
                        </template>
                        <template v-else>без лимита</template>
                    </div>
                </td>

                <td class="py-3 px-4">
                    <div v-if="l.low_rating_max_price !== null" class="flex items-center gap-1.5 font-bold text-amber-300 text-xs">
                        <span>до {{ formatMoney(l.low_rating_max_price) }}</span>
                        <CoinIcon color="blue" size="xs" />
                    </div>
                    <div v-else class="text-xs text-zinc-500">
                        <template v-if="globalLimits?.low_rating_max_price">
                            до {{ formatMoney(globalLimits.low_rating_max_price) }} <span class="text-[10px]">(глоб.)</span>
                        </template>
                        <template v-else>без доп. лимита</template>
                    </div>
                    <div class="text-[10px] text-zinc-500">При рейтинге айдола &lt; {{ ratingLowThreshold }} баллов</div>
                </td>

                <td class="py-3 px-4 text-right whitespace-nowrap">
                    <div class="flex items-center justify-end gap-1.5">
                        <AdminButton variant="secondary" size="sm" @click="openEdit(l)">
                            <template #icon><el-icon :size="12"><Edit /></el-icon></template>
                            Изменить
                        </AdminButton>
                        <AdminButton variant="ghost" size="sm" class="text-rose-400 hover:text-rose-300" @click="destroyLimit(l.id)">
                            <template #icon><el-icon :size="12"><Delete /></el-icon></template>
                        </AdminButton>
                    </div>
                </td>
            </tr>
        </AdminTable>

        <!-- Modal -->
        <AdminModal
            :show="showForm"
            :title="editingId ? 'Изменить лимит цены' : 'Добавить лимит цены'"
            @close="closeForm"
        >
            <form @submit.prevent="submit" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-zinc-300 mb-1">Категория услуг *</label>
                    <select
                        v-model="form.category_id"
                        class="block w-full bg-zinc-950 border border-zinc-800 text-zinc-100 rounded-lg text-xs py-2.5 px-3 focus:outline-none focus:ring-1 focus:ring-violet-500"
                        required
                    >
                        <option value="" disabled>Выберите категорию...</option>
                        <option
                            v-for="c in categories"
                            :key="c.id"
                            :value="c.id"
                            :disabled="!editingId && usedCategoryIds.has(c.id)"
                        >
                            {{ getCategoryName(c) }}{{ !editingId && usedCategoryIds.has(c.id) ? ' (уже настроен)' : '' }}
                        </option>
                    </select>
                    <p v-if="form.errors.category_id" class="text-xs text-rose-400 mt-1">{{ form.errors.category_id }}</p>
                </div>

                <div>
                    <AdminInput
                        v-model="form.min_price"
                        label="Минимальная цена (монеты 🪙)"
                        type="number"
                        min="1"
                        max="999999"
                        :placeholder="globalLimits?.min_price ? `По умолчанию: ${globalLimits.min_price}` : 'Например: 100'"
                        :error="form.errors.min_price"
                    />
                </div>

                <div>
                    <AdminInput
                        v-model="form.max_price"
                        label="Максимальная цена (монеты 🪙)"
                        type="number"
                        min="1"
                        max="999999"
                        :placeholder="globalLimits?.max_price ? `По умолчанию: ${globalLimits.max_price}` : 'Например: 5000'"
                        :error="form.errors.max_price"
                    />
                </div>

                <div>
                    <AdminInput
                        v-model="form.low_rating_max_price"
                        :label="`Лимит для айдолов с низким рейтингом (< ${ratingLowThreshold} баллов)`"
                        type="number"
                        min="1"
                        max="999999"
                        :placeholder="globalLimits?.low_rating_max_price ? `По умолчанию: ${globalLimits.low_rating_max_price}` : 'Например: 1500'"
                        :error="form.errors.low_rating_max_price"
                    />
                    <p class="text-[11px] text-zinc-500 mt-1">
                        Оставьте пустым поле, чтобы оно наследовало глобальный лимит. Должно быть заполнено хотя бы одно поле.
                    </p>
                </div>
            </form>

            <template #footer>
                <AdminButton variant="ghost" @click="closeForm">Отмена</AdminButton>
                <AdminButton variant="primary" :loading="form.processing" @click="submit">
                    {{ editingId ? 'Сохранить изменения' : 'Создать лимит' }}
                </AdminButton>
            </template>
        </AdminModal>
    </div>
</template>
