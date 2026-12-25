<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { Edit, Setting, MoreFilled, Picture, Location } from '@element-plus/icons-vue';
import SiteModal from '@/Components/Site/SiteModal.vue';
import AppSelect from '@/Components/AppSelect.vue';
import AppCheckbox from '@/Components/AppCheckbox.vue';
import AvatarUploader from '@/Components/AvatarUploader.vue';
import IdolBadge from '@/Components/IdolBadge.vue';
import { useTranslations } from '@/composables/useTranslations';

const { __, transChoice } = useTranslations();

function ageLabel(n) { return `${n} ${transChoice('search.age.years', n)}`; }

const props = defineProps({
    user: { type: Object, required: true },
    isOwner: { type: Boolean, default: false },
    isIdol: { type: Boolean, default: false },
    isFollowing: { type: Boolean, default: false },
    rating: { default: null },
    followersCount: { type: Number, default: 0 },
    completedOrdersCount: { type: Number, default: 0 },
    purchasedOrdersCount: { type: Number, default: 0 },
    canReport: { type: Boolean, default: false },
    avatarHistory: { type: Array, default: () => [] },
    profileModeration: { type: Object, default: null },
});

const emit = defineEmits(['report']);

const editModal = ref(false);
const lightboxOpen = ref(false);

// ── Marquee для имени ──────────────────────────────────────
const nameWrapRef = ref(null);
const nameRef = ref(null);
const hasNameOverflow = ref(false);
const nameScrollOffset = ref('0px');

function measureNameScroll() {
    if (!nameWrapRef.value || !nameRef.value) return;
    const overflow = nameRef.value.scrollWidth - nameWrapRef.value.clientWidth;
    hasNameOverflow.value = overflow > 4;
    nameScrollOffset.value = hasNameOverflow.value ? `-${overflow}px` : '0px';
}

onMounted(() => {
    measureNameScroll();
    window.addEventListener('resize', measureNameScroll);
});
onUnmounted(() => window.removeEventListener('resize', measureNameScroll));

function onEsc(e) {
    if (e.key === 'Escape') {
        lightboxOpen.value = false;
    }
}
onMounted(() => {
    document.addEventListener('keydown', onEsc);
});
onUnmounted(() => {
    document.removeEventListener('keydown', onEsc);
});

const form = useForm({
    gender: props.user.gender ?? '',
    birth_date: props.user.birth_date ?? '',
    timezone: props.user.timezone ?? '',
    show_age: Boolean(props.user.show_age),
    is_profile_public: Boolean(props.user.is_profile_public),
});

const TIMEZONES = [
    { value: 'Europe/Kaliningrad', label: 'Калининград UTC+2' },
    { value: 'Europe/Moscow', label: 'Москва UTC+3' },
    { value: 'Europe/Samara', label: 'Самара UTC+4' },
    { value: 'Asia/Yekaterinburg', label: 'Екатеринбург UTC+5' },
    { value: 'Asia/Omsk', label: 'Омск UTC+6' },
    { value: 'Asia/Krasnoyarsk', label: 'Красноярск UTC+7' },
    { value: 'Asia/Irkutsk', label: 'Иркутск UTC+8' },
    { value: 'Asia/Yakutsk', label: 'Якутск UTC+9' },
    { value: 'Asia/Vladivostok', label: 'Владивосток UTC+10' },
    { value: 'Asia/Magadan', label: 'Магадан UTC+11' },
    { value: 'Asia/Kamchatka', label: 'Камчатка UTC+12' },
];

function detectTimezone() {
    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (tz) {
        const found = TIMEZONES.find(t => t.value === tz);
        if (found) {
            form.timezone = tz;
        }
    }
}

const currentYear = new Date().getFullYear();

function parseBd(dateStr) {
    if (!dateStr) return { y: '', m: '', d: '' };
    const [y, m, d] = dateStr.split('-');
    return { y: parseInt(y), m: parseInt(m), d: parseInt(d) };
}

const bd = computed(() => parseBd(props.user.birth_date));
const bdDay = ref(bd.value.d || '');
const bdMonth = ref(bd.value.m || '');
const bdYear = ref(bd.value.y || '');

const yearOptions = computed(() => {
    const years = [];
    for (let y = currentYear - 18; y >= currentYear - 100; y--) years.push(y);
    return years;
});

const dayOptions = computed(() => {
    if (!bdMonth.value) return Array.from({ length: 31 }, (_, i) => i + 1);
    const days = new Date(bdYear.value || 2000, parseInt(bdMonth.value), 0).getDate();
    return Array.from({ length: days }, (_, i) => i + 1);
});

const monthOptions = computed(() =>
    Array.from({ length: 12 }, (_, i) => ({ value: i + 1, label: __(`auth.month.${i + 1}`) }))
);
const timezoneOptions = computed(() => [
    { value: '', label: __('common.not_specified') },
    ...TIMEZONES,
]);

function submitEdit() {
    if (bdDay.value && bdMonth.value && bdYear.value) {
        form.birth_date = `${bdYear.value}-${String(bdMonth.value).padStart(2, '0')}-${String(bdDay.value).padStart(2, '0')}`;
    } else {
        form.birth_date = '';
    }
    form.patch(route('profile.update.header'), {
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => editModal.value = false,
    });
}

function onAvatarClick() {
    if (!props.isOwner && props.user.avatar_url) lightboxOpen.value = true;
}

function deleteAvatar() {
    router.delete(route('profile.delete.avatar'), {
        preserveScroll: true,
        onSuccess: () => editModal.value = false,
    });
}

function activateAvatar(avatarId) {
    router.post(route('profile.avatars.activate', avatarId), {}, { preserveScroll: true });
}

function removeAvatarItem(avatarId) {
    router.delete(route('profile.avatars.destroy', avatarId), { preserveScroll: true });
}
</script>

<template>
    <div id="tour-header" class="profile-header glass-panel">

        <!-- Рейтинг — верхний левый угол -->
        <div v-if="isIdol && rating !== null" class="header-rating">
            <svg class="star-icon" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="currentColor" d="M12 1.5l3.09 6.26L22 8.77l-5 4.87 1.18 6.88L12 17.27l-6.18 3.25L7 13.64 2 8.77l6.91-1.01L12 1.5z" />
            </svg>
            <span class="rating-num">{{ rating }}</span>
        </div>

        <!-- Кнопки сверху справа -->
        <div class="header-actions">
            <button v-if="!isOwner && canReport" class="action-pill action-pill--report" @click="emit('report')" :title="__('profile.header.report')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/>
                    <line x1="4" y1="22" x2="4" y2="15"/>
                </svg>
            </button>

            <div v-if="isOwner" class="owner-menu">
                <button class="action-pill" @click="editModal = true" :title="__('profile.header.edit')">
                    <el-icon><Edit /></el-icon>
                </button>
            </div>
        </div>

        <!-- Аватар по центру -->
        <div class="header-avatar-area">
            <div class="avatar-wrapper" :class="{ 'avatar-clickable': !isOwner && user.avatar_url }" @click="onAvatarClick">
                <AvatarUploader :user="user" :size="190" :editable="isOwner" />

                <!-- Бейдж новичка — правый нижний угол аватарки -->
                <div v-if="isIdol && user.is_newbie" class="newbie-badge" @click.prevent.stop>
                    <el-tooltip :trigger="['hover', 'click']" placement="top" effect="dark" popper-class="newbie-dark-tooltip">
                        <template #content>
                            Этот айдол — новичок, у него менее 25 выполненных заказов.<br>
                            Не судите строго, у него лапки.
                        </template>
                        <img src="/not_alone_icon_without_background.png" alt="Новичок" />
                    </el-tooltip>
                </div>
            </div>
        </div>

        <!-- Имя + мета -->
        <div class="header-name-wrap">
            <div ref="nameWrapRef" class="header-name-scroller" :class="{ 'name-overflows': hasNameOverflow }"
                :style="hasNameOverflow ? { '--name-offset': nameScrollOffset } : {}">
                <h1 ref="nameRef" class="header-name">{{ user.name }}</h1>
            </div>
            <div class="header-meta">
                <IdolBadge v-if="isIdol" :gender="user.gender" />
                <span v-if="user.gender" class="meta-badge" :class="'meta-badge--' + user.gender"><i :class="user.gender === 'female' ? 'fa-solid fa-venus' : 'fa-solid fa-mars'"></i></span>
                <span v-if="user.age" class="meta-badge meta-badge--age">{{ ageLabel(user.age) }}</span>
                <span v-if="isIdol" class="meta-badge meta-badge--followers">
                    <i class="fa-solid fa-users"></i>
                    {{ followersCount }}
                </span>
                <span v-if="isIdol" class="meta-badge meta-badge--orders-idol" title="Выполнено заказов">
                    {{ completedOrdersCount }} выполн.
                </span>
                <span v-else class="meta-badge meta-badge--orders-client" title="Куплено заказов">
                    {{ purchasedOrdersCount }} куплено
                </span>
            </div>
        </div>


        <!-- Lightbox -->
        <Teleport to="body">
            <Transition name="lb">
                <div v-if="lightboxOpen" class="lightbox" @click="lightboxOpen = false">
                    <img :src="user.avatar_url" class="lightbox-img" alt="Avatar" @click.stop />
                </div>
            </Transition>
        </Teleport>

        <!-- Edit modal -->
        <SiteModal :show="editModal" variant="pink" :compact="true" @close="editModal = false">
            <div class="edit-form">
                <h3 class="edit-title">{{ __('profile.header.edit') }}</h3>

                <div class="edit-field">
                    <label for="profile-header-login" class="edit-label">{{ __('settings.login_label') }}</label>
                    <input id="profile-header-login" :value="props.user.name" class="edit-input edit-input--disabled" type="text" disabled readonly aria-describedby="profile-header-login-hint" />
                    <span id="profile-header-login-hint" class="edit-field-hint">{{ __('settings.login_cannot_change') }}</span>
                </div>

                <div class="edit-field">
                    <label class="edit-label">{{ __('auth.gender') }}</label>
                    <div class="gender-group">
                        <button type="button" class="gender-btn" :class="{ active: form.gender === 'male' }"
                            @click="form.gender = 'male'">{{ __('auth.gender.male') }}</button>
                        <button type="button" class="gender-btn" :class="{ active: form.gender === 'female' }"
                            @click="form.gender = 'female'">{{ __('auth.gender.female') }}</button>
                    </div>
                </div>

                <div class="edit-field">
                    <label class="edit-label">{{ __('auth.birth_date') }}</label>
                    <div class="dob-row">
                        <AppSelect v-model="bdDay" :options="dayOptions" :placeholder="__('auth.birth_date.day')"
                            style="flex:1;min-width:0" />
                        <AppSelect v-model="bdMonth" :options="monthOptions" :placeholder="__('auth.birth_date.month')"
                            style="flex:1;min-width:0" />
                        <AppSelect v-model="bdYear" :options="yearOptions" :placeholder="__('auth.birth_date.year')"
                            style="flex:1;min-width:0" />
                    </div>
                </div>

                <div class="edit-field">
                    <label class="edit-label label-with-btn">
                        {{ __('search.filters.timezone') }}
                        <button type="button" class="btn-auto-detect" @click="detectTimezone" title="Определить автоматически">
                            <el-icon><Location /></el-icon>
                            Определить
                        </button>
                    </label>
                    <AppSelect v-model="form.timezone" :options="timezoneOptions" :placeholder="__('profile.header.tz_ph')" />
                </div>

                <div class="edit-field edit-field--checks">
                    <label class="edit-check-row">
                        <AppCheckbox
                            :checked="form.show_age"
                            @update:checked="(val) => (form.show_age = val)"
                        />
                        <span>Показывать возраст в профиле и каталоге</span>
                    </label>
                    <label v-if="!isIdol" class="edit-check-row">
                        <AppCheckbox
                            :checked="form.is_profile_public"
                            @update:checked="(val) => (form.is_profile_public = val)"
                        />
                        <span>
                            Публичный профиль (<a href="/consents/pd-spread" target="_blank" style="color:#ffb2ef;text-decoration:underline;">согласие на распространение ПДн</a>, ст. 10.1 № 152-ФЗ)
                        </span>
                    </label>
                </div>

                <div v-if="user.avatar_url" class="edit-field">
                    <label class="edit-label">{{ __('common.avatar') }}</label>
                    <button class="delete-avatar-btn" type="button" @click="deleteAvatar">{{ __('profile.header.delete_avatar') }}</button>
                </div>

                <div v-if="isOwner && profileModeration" class="mod-notice" :class="'mod-notice--' + profileModeration.status">
                    <div class="mod-notice__title">
                        {{ profileModeration.status === 'has_remarks' ? 'Есть замечания модератора' : 'Изменения профиля на модерации' }}
                    </div>
                    <div v-if="profileModeration.admin_comment" class="mod-notice__text">{{ profileModeration.admin_comment }}</div>
                </div>

                <div v-if="avatarHistory?.length" class="edit-field">
                    <label class="edit-label">История аватарок ({{ avatarHistory.length }}/10)</label>
                    <div class="avatar-history-grid">
                        <div
                            v-for="av in avatarHistory"
                            :key="av.id"
                            class="av-hist-item"
                            :class="{ 'is-active': av.is_active, 'is-pending': av.moderation_status === 'pending' }"
                        >
                            <img :src="av.url" alt="" @click="av.moderation_status === 'approved' && !av.is_active && activateAvatar(av.id)" />
                            <span v-if="av.is_active" class="av-hist-badge">✓</span>
                            <span v-else-if="av.moderation_status === 'pending'" class="av-hist-badge av-hist-badge--pending">⏳</span>
                            <button type="button" class="av-hist-del" title="Удалить" @click="removeAvatarItem(av.id)">×</button>
                        </div>
                    </div>
                </div>

                <button class="save-btn" :disabled="form.processing" @click="submitEdit">{{ __('common.save') }}</button>
            </div>
        </SiteModal>
    </div>
</template>

<style scoped>
.profile-header {
    flex-shrink: 0;
    position: relative;
    overflow: visible;
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 0.75rem 1rem 1.5rem;
    font-family: 'Rubik', sans-serif;
}

/* Кнопки — абсолютно в правом верхнем углу */
.header-actions {
    position: absolute;
    top: 0.75rem;
    right: 0.75rem;
    display: flex;
    gap: 0.4rem;
    align-items: center;
    z-index: 10;
}

/* Бейдж новичка — в нижнем правом углу аватарки */
.newbie-badge {
    position: absolute;
    bottom: -5px;
    right: -5px;
    width: 70px;
    height: 70px;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 10;
    cursor: help;
    transition: filter 0.3s ease;
}
.newbie-badge:hover {
    filter: drop-shadow(0 0 10px rgba(255, 178, 239, 0.7));
}
.newbie-badge img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.5));
}

.action-pill {
    width: 32px;
    height: 32px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: var(--profile-border-radius, 8px);
    background: transparent;
    color: rgba(255, 255, 255, 0.55);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    text-decoration: none;
    font-size: 0.9rem;
    transition: color 0.15s, border-color 0.15s, background 0.15s;
}

.action-pill:hover {
    color: var(--color-base-1);
    border-color: color-mix(in srgb, var(--color-base-1), transparent 50%);
    background: color-mix(in srgb, var(--color-base-1), transparent 95%);
}

.action-pill--report {
    color: rgba(239, 68, 68, 0.4);
    border-color: rgba(239, 68, 68, 0.2);
}
.action-pill--report:hover {
    color: rgba(248, 113, 113, 0.9);
    border-color: rgba(239, 68, 68, 0.5);
    background: rgba(239, 68, 68, 0.07);
}

.owner-menu {
    position: relative;
}

.owner-menu > .action-pill {
    border: none;
    background: transparent;
    color: rgba(200, 70, 126, 0.75);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.15s;
}

.owner-menu > .action-pill:hover {
    color: rgba(200, 70, 126, 1);
}

.owner-menu > .action-pill .el-icon {
    font-size: 1.15rem;
}

.owner-menu__dropdown {
    position: absolute;
    top: calc(100% + 0.4rem);
    right: 0;
    background: rgb(16, 11, 20);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: var(--profile-border-radius, 8px);
    overflow: hidden;
    min-width: 180px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
    z-index: 100;
}

.owner-menu__item {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    width: 100%;
    padding: 0.65rem 1rem;
    background: transparent;
    border: none;
    color: rgba(255, 255, 255, 0.65);
    font-family: inherit;
    font-size: 0.88rem;
    cursor: pointer;
    text-decoration: none;
    transition: background 0.15s, color 0.15s;
    white-space: nowrap;
    text-align: left;
}

.owner-menu__item:hover {
    background: color-mix(in srgb, var(--color-base-1), transparent 93%);
    color: rgba(255, 255, 255, 0.9);
}

.owner-menu-pop-enter-active {
    transition: opacity 0.14s ease;
}
.owner-menu-pop-leave-active {
    transition: opacity 0.1s ease;
}
.owner-menu-pop-enter-from,
.owner-menu-pop-leave-to {
    opacity: 0;
}

/* Avatar */
.header-avatar-area {
    display: flex;
    justify-content: center;
    padding: 1.5rem 0 1.25rem;
    position: relative;
    z-index: 2;
}

.profile-active-frame {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%) scale(1.15);
    width: 190px;
    height: 190px;
    object-fit: contain;
    z-index: 5;
    pointer-events: none;
}

.avatar-wrapper {
    position: relative;
    display: inline-flex;
}

.avatar-clickable {
    cursor: pointer;
}

/* Имя */
.header-name-wrap {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.55rem;
    width: 100%;
    margin-bottom: 1.25rem;
}

.header-name-scroller {
    width: 100%;
    display: flex;
    justify-content: center;
    container-type: inline-size;
}

.header-name {
    font-size: clamp(1rem, 8cqi, 1.7rem);
    font-weight: 700;
    margin: 0;
    white-space: normal;
    word-break: break-word;
    text-align: center;
    color: #fff;
    letter-spacing: -0.01em;
    line-height: 1.2;
}

.header-meta {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    flex-wrap: wrap;
    justify-content: center;
}

.meta-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.3rem 0.85rem;
    border-radius: var(--profile-border-radius, 8px);
    font-size: 0.92rem;
    letter-spacing: 0.04em;
    line-height: 1;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.04);
    color: rgba(255, 255, 255, 0.55);
}

.meta-badge--female {
    border-color: color-mix(in srgb, var(--color-base-1), transparent 70%);
    background: color-mix(in srgb, var(--color-base-1), transparent 94%);
    color: color-mix(in srgb, var(--color-base-1), white 10%);
}

.meta-badge--male {
    border-color: rgba(100, 210, 255, 0.25);
    background: rgba(100, 210, 255, 0.05);
    color: rgba(100, 210, 255, 0.8);
}

.meta-badge--age {
    color: rgba(255, 255, 255, 0.45);
}

.meta-badge--followers {
    border-color: rgba(255, 178, 239, 0.25);
    background: rgba(255, 178, 239, 0.05);
    color: color-mix(in srgb, var(--color-base-1), white 20%);
}

.meta-icon {
    width: 0.85em;
    height: 0.85em;
    flex-shrink: 0;
}


/* Рейтинг — верхний левый угол */
.header-rating {
    position: absolute;
    top: 0.75rem;
    left: 0.75rem;
    display: flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0;
}

.star-icon {
    width: 20px;
    height: 20px;
    color: var(--color-base-1);
    display: block;
    flex-shrink: 0;
    filter: drop-shadow(0 0 6px color-mix(in srgb, var(--color-base-1), transparent 30%));
}

.rating-num {
    font-family: 'Dosis', sans-serif;
    font-weight: 900;
    font-size: 1.45rem;
    line-height: 1;
    color: rgba(255, 255, 255, 0.9);
    letter-spacing: 0.01em;
    font-variant-numeric: tabular-nums;
}


/* Edit form */
.edit-form {
    padding: 0.5rem 0.25rem;
}

.edit-title {
    font-size: 1.1rem;
    font-weight: 600;
    color: #fff;
    margin: 0 0 1.25rem;
    font-family: 'Rubik', sans-serif;
}

.edit-field {
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
    margin-bottom: 1rem;
}

.edit-field--checks {
    gap: 0.65rem;
}

.edit-check-row {
    display: flex;
    align-items: flex-start;
    gap: 0.65rem;
    font-size: 0.85rem;
    line-height: 1.4;
    color: rgba(255, 255, 255, 0.84);
    cursor: pointer;
}

.edit-check-row :deep(.app-checkbox) {
    margin-top: 0.14rem;
}

.edit-label {
    font-size: 0.68rem;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: color-mix(in srgb, var(--color-base-1), transparent 40%);
}

.edit-input {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: var(--profile-border-radius, 8px);
    padding: 0.6rem 0.75rem;
    color: rgba(255, 255, 255, 0.85);
    font-size: 0.9rem;
    font-family: inherit;
    outline: none;
    width: 100%;
    box-sizing: border-box;
    transition: border-color 0.15s;
}

.edit-input:focus {
    border-color: color-mix(in srgb, var(--color-base-1), transparent 60%);
}

.edit-input:disabled,
.edit-input--disabled {
    opacity: 0.6;
    cursor: not-allowed;
    background: rgba(255, 255, 255, 0.02);
}

.edit-field-hint {
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.4);
    margin-top: 0.2rem;
}

.edit-field-error {
    font-size: 0.75rem;
    color: color-mix(in srgb, var(--color-base-1), white 10%);
    margin-top: -0.1rem;
}

.edit-select {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: var(--profile-border-radius, 8px);
    padding: 0.6rem 0.75rem;
    color: rgba(255, 255, 255, 0.85);
    font-size: 0.9rem;
    font-family: inherit;
    outline: none;
}

.edit-select--full {
    width: 100%;
}

.dob-row {
    display: flex;
    gap: 0.5rem;
}

.dob-row .edit-select {
    flex: 1;
}

.gender-group {
    display: flex;
    gap: 0.5rem;
}

.gender-btn {
    flex: 1;
    padding: 0.45rem;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: var(--profile-border-radius, 8px);
    background: transparent;
    color: rgba(255, 255, 255, 0.4);
    font-size: 0.88rem;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s;
}

.gender-btn.active {
    border-color: var(--color-base-1);
    color: #fff;
}

.delete-avatar-btn {
    padding: 0.4rem 0.85rem;
    font-size: 0.85rem;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 65%);
    border-radius: var(--profile-border-radius, 8px);
    background: transparent;
    color: color-mix(in srgb, var(--color-base-1), white 20%);
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s;
    align-self: flex-start;
}

.delete-avatar-btn:hover {
    border-color: var(--color-base-1);
    color: var(--color-base-1);
}

.save-btn {
    width: 100%;
    margin-top: 0.5rem;
    padding: 0.8rem;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 55%);
    border-radius: var(--profile-border-radius, 8px);
    background: color-mix(in srgb, var(--color-base-1), transparent 92%);
    color: #fff;
    font-size: 0.95rem;
    cursor: pointer;
    font-family: inherit;
    transition: background 0.15s;
}

.save-btn:hover:not(:disabled) {
    background: color-mix(in srgb, var(--color-base-1), transparent 84%);
}

.save-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}

/* Avatar upload modal */
.avatar-upload-form {
    padding: 0.5rem 0.25rem;
}

.avatar-upload-form :deep(.dz-zone) {
    padding: 2.25rem 1.25rem;
    min-height: 160px;
}

.avatar-upload-form :deep(.dz-zone__text) {
    font-size: 0.95rem;
}

.avatar-upload-form :deep(.dz-zone__hint) {
    font-size: 0.78rem;
}

.avatar-upload-form :deep(.dz-zone__icon) svg {
    width: 28px;
    height: 28px;
}

/* Crop modal */
.crop-form {
    padding: 0.5rem 0.25rem;
}

/* Затемнение фона за пределами круга */
:deep(.vue-advanced-cropper__background),
:deep(.vue-advanced-cropper__image-wrapper) {
    background: #000;
}

.cropper-bg {
    background: #111;
}

.crop-wrap {
    width: 100%;
    background: #000;
    margin-bottom: 0.75rem;
    overflow: hidden;
}

.cropper {
    width: 100%;
    height: 100%;
}

.crop-rotate-row {
    display: flex;
    justify-content: center;
    gap: 0.75rem;
    margin-bottom: 1rem;
}

.crop-rotate-btn {
    width: 38px;
    height: 38px;
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: var(--profile-border-radius, 8px);
    background: transparent;
    color: rgba(255, 255, 255, 0.55);
    font-size: 1.1rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.15s, border-color 0.15s;
}

.crop-rotate-btn:hover {
    color: var(--color-base-1);
    border-color: color-mix(in srgb, var(--color-base-1), transparent 40%);
}

.crop-error {
    padding: 0.75rem 1rem;
    margin-bottom: 1rem;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 60%);
    border-radius: var(--profile-border-radius, 8px);
    background: color-mix(in srgb, var(--color-base-1), transparent 94%);
    color: color-mix(in srgb, var(--color-base-1), white 10%);
    font-size: 0.9rem;
}

.crop-actions {
    margin-top: 0.25rem;
}

/* Lightbox */
.lightbox {
    position: fixed;
    inset: 0;
    z-index: 9998;
    background: rgba(0, 0, 0, 0.88);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: zoom-out;
    backdrop-filter: blur(6px);
}

.lightbox-img {
    max-width: min(80vw, 640px);
    max-height: 80vh;
    object-fit: contain;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 60%);
    box-shadow: 0 0 60px color-mix(in srgb, var(--color-base-1), transparent 85%);
    cursor: default;
}

.lb-enter-active,
.lb-leave-active {
    transition: opacity 0.2s ease;
}

.lb-enter-from,
.lb-leave-to {
    opacity: 0;
}
.label-with-btn {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.btn-auto-detect {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    background: rgba(255, 178, 239, 0.1);
    border: 1px solid rgba(255, 178, 239, 0.2);
    color: var(--color-base-1);
    font-size: 0.7rem;
    padding: 0.2rem 0.5rem;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.2s;
    text-transform: none;
    letter-spacing: normal;
}
.btn-auto-detect:hover {
    background: rgba(255, 178, 239, 0.2);
}

.meta-badge--orders-idol {
    border-color: rgba(255, 178, 239, 0.35);
    background: rgba(255, 178, 239, 0.1);
    color: #ffd6f6;
}

.meta-badge--orders-client {
    border-color: rgba(100, 210, 255, 0.38);
    background: rgba(100, 210, 255, 0.12);
    color: #9be2ff;
}

.mod-notice {
    padding: 0.6rem 0.75rem;
    border-radius: 8px;
    font-size: 0.76rem;
    border: 1px solid rgba(245, 158, 11, 0.35);
    background: rgba(245, 158, 11, 0.1);
    color: #fde68a;
}
.mod-notice--has_remarks {
    border-color: rgba(244, 63, 94, 0.4);
    background: rgba(244, 63, 94, 0.1);
    color: #fecdd3;
}
.mod-notice__title { font-weight: 600; }
.mod-notice__text { margin-top: 2px; opacity: 0.85; }
.avatar-history-grid { display: flex; flex-wrap: wrap; gap: 8px; }
.av-hist-item {
    position: relative;
    width: 54px;
    height: 54px;
    border-radius: 8px;
    overflow: hidden;
    border: 2px solid rgba(255,255,255,0.12);
    cursor: pointer;
}
.av-hist-item.is-active { border-color: #ffb2ef; }
.av-hist-item.is-pending { border-color: #f59e0b; opacity: 0.85; cursor: default; }
.av-hist-item img { width: 100%; height: 100%; object-fit: cover; display: block; }
.av-hist-badge {
    position: absolute;
    left: 2px;
    bottom: 2px;
    padding: 1px 4px;
    border-radius: 4px;
    background: rgba(0,0,0,0.75);
    color: #6ee7b7;
    font-size: 10px;
}
.av-hist-badge--pending { color: #fcd34d; }
.av-hist-del {
    position: absolute;
    top: 2px;
    right: 2px;
    width: 16px;
    height: 16px;
    border: none;
    border-radius: 999px;
    background: rgba(0,0,0,0.75);
    color: #fff;
    font-size: 11px;
    line-height: 16px;
    cursor: pointer;
    padding: 0;
}
</style>
