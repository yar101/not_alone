<script setup>
import { useForm, Link } from '@inertiajs/vue3';
import { Check, Setting } from '@element-plus/icons-vue';
import { ElMessage } from 'element-plus';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import AdminPageHeader from '@/Components/Admin/AdminPageHeader.vue';
import AdminButton from '@/Components/Admin/UI/AdminButton.vue';
import AdminInput from '@/Components/Admin/UI/AdminInput.vue';
import ContentPacksNavTabs from '@/Components/Admin/ContentPacksNavTabs.vue';
import CoinIcon from '@/Components/Common/CoinIcon.vue';
import { formatMoney } from '@/Utils/money';

defineOptions({ layout: AdminLayout });

const props = defineProps({
    settings:           { type: Object, required: true },
    ratingLowThreshold: { type: Number, default: 30 },
});

const form = useForm({
    min_price:            props.settings.min_price ?? 100,
    max_price:            props.settings.max_price ?? 10000,
    low_rating_max_price: props.settings.low_rating_max_price ?? '',
});

function save() {
    form
        .transform((data) => ({
            min_price:            Number(data.min_price),
            max_price:            Number(data.max_price),
            low_rating_max_price: data.low_rating_max_price === '' || data.low_rating_max_price === null
                ? null
                : Number(data.low_rating_max_price),
        }))
        .patch(route('admin.content-packs.price-limits.update'), {
            preserveScroll: true,
            onSuccess: () => ElMessage.success('Лимиты цен для контент-паков сохранены'),
        });
}
</script>

<template>
    <div class="space-y-6 max-w-5xl mx-auto">
        <ContentPacksNavTabs active="price-limits" />

        <AdminPageHeader
            title="Лимиты цен на контент-паки"
            subtitle="Минимальная, максимальная цена и ограничение для айдолов с низким рейтингом (синхронизировано с Настройками платформы)"
        >
            <template #actions>
                <Link :href="route('admin.settings.index')">
                    <AdminButton variant="secondary" size="sm">
                        <template #icon><el-icon><Setting /></el-icon></template>
                        Настройки платформы
                    </AdminButton>
                </Link>
            </template>
        </AdminPageHeader>

        <!-- Summary banner -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="bg-zinc-900/60 border border-zinc-800 rounded-xl p-4">
                <div class="text-[11px] uppercase tracking-wider text-zinc-400">Минимальная цена</div>
                <div class="mt-1 flex items-center gap-1.5 text-lg font-bold text-emerald-300">
                    <span>от {{ formatMoney(form.min_price || 0) }}</span>
                    <CoinIcon color="blue" size="sm" />
                </div>
            </div>
            <div class="bg-zinc-900/60 border border-zinc-800 rounded-xl p-4">
                <div class="text-[11px] uppercase tracking-wider text-zinc-400">Максимальная цена (рейтинг ≥ {{ ratingLowThreshold }})</div>
                <div class="mt-1 flex items-center gap-1.5 text-lg font-bold text-zinc-100">
                    <span>до {{ formatMoney(form.max_price || 0) }}</span>
                    <CoinIcon color="blue" size="sm" />
                </div>
            </div>
            <div class="bg-zinc-900/60 border border-zinc-800 rounded-xl p-4">
                <div class="text-[11px] uppercase tracking-wider text-zinc-400">Лимит новичков (рейтинг &lt; {{ ratingLowThreshold }})</div>
                <div class="mt-1 flex items-center gap-1.5 text-lg font-bold text-amber-300">
                    <template v-if="form.low_rating_max_price !== '' && form.low_rating_max_price !== null">
                        <span>до {{ formatMoney(form.low_rating_max_price) }}</span>
                        <CoinIcon color="blue" size="sm" />
                    </template>
                    <span v-else class="text-sm text-zinc-400 font-normal">Совпадает с общим максимумом</span>
                </div>
            </div>
        </div>

        <!-- Form -->
        <form @submit.prevent="save" class="bg-zinc-900/60 border border-zinc-800 rounded-xl p-6 shadow-sm space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <AdminInput
                    v-model.number="form.min_price"
                    label="Минимальная цена пака (🪙) *"
                    type="number"
                    min="1"
                    max="999999"
                    hint="Айдол не сможет создать или изменить пак с ценой ниже этого значения"
                    :error="form.errors.min_price"
                    required
                />

                <AdminInput
                    v-model.number="form.max_price"
                    label="Максимальная цена пака (🪙) *"
                    type="number"
                    min="1"
                    max="999999"
                    hint="Общий верхний предел стоимости контент-пака"
                    :error="form.errors.max_price"
                    required
                />

                <div class="md:col-span-2">
                    <AdminInput
                        v-model="form.low_rating_max_price"
                        :label="`Лимит максимальной цены при низком рейтинге (< ${ratingLowThreshold} баллов) (🪙)`"
                        type="number"
                        min="1"
                        max="999999"
                        placeholder="Оставьте пустым, если дополнительный лимит не нужен"
                        hint="Действует для айдолов с рейтингом ниже порога, установленного в разделе «Настройки платформы → Рейтинг»"
                        :error="form.errors.low_rating_max_price"
                    />
                </div>
            </div>

            <div class="flex justify-end pt-2 border-t border-zinc-800">
                <AdminButton type="submit" variant="primary" :loading="form.processing">
                    <template #icon><el-icon><Check /></el-icon></template>
                    Сохранить лимиты
                </AdminButton>
            </div>
        </form>
    </div>
</template>
