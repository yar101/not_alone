<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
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
    lastAvatarRejection: { type: Object, default: null },
});

const emit = defineEmits(['report']);

const editModal = ref(false);
const lightboxOpen = ref(false);
const lightboxIndex = ref(0);
const lightboxAvatarId = ref(null);
const showInlineUploader = ref(false);
const confirmDeleteOpen = ref(false);
const deleteTarget = ref(null); // { mode: 'item' | 'current', avatarId: number|null, replaceWithUpload: boolean }
const deleteSubmitting = ref(false);

watch(editModal, (val) => {
    if (!val) {
        showInlineUploader.value = false;
    }
});

function hasAvatarRemarks(av) {
    if (!props.isOwner || !av || !props.profileModeration) return false;
    if (props.profileModeration.status !== 'has_remarks') return false;
    if (props.profileModeration.pending_avatar_id && av.id === props.profileModeration.pending_avatar_id) {
        return true;
    }
    return av.moderation_status === 'pending' && (props.profileModeration.flagged_fields || []).includes('avatar');
}

function getAvatarRemarksText(av) {
    if (!hasAvatarRemarks(av)) return '';
    const fieldComment = props.profileModeration?.field_comments?.avatar;
    const adminComment = props.profileModeration?.admin_comment;
    if (typeof fieldComment === 'string' && fieldComment.trim()) return fieldComment.trim();
    if (typeof adminComment === 'string' && adminComment.trim()) return adminComment.trim();
    return 'Модератор отметил замечания к этой аватарке.';
}

const activeAvatarHasRemarks = computed(() => hasAvatarRemarks(activeLightboxAvatar.value));
const activeAvatarRemarksText = computed(() => getAvatarRemarksText(activeLightboxAvatar.value));

const ownerAvatars = computed(() => {
    const history = (props.avatarHistory || []).filter((av) => Boolean(av?.url));
    if (history.length > 0) {
        return history;
    }
    if (props.user?.avatar_url) {
        return [
            {
                id: 'current',
                url: props.user.avatar_url,
                is_active: true,
                moderation_status: 'approved',
                virtual: true,
            },
        ];
    }
    return [];
});

const activeLightboxAvatar = computed(() => {
    if (!props.isOwner) {
        return props.user?.avatar_url
            ? { id: 'current', url: props.user.avatar_url, is_active: true, moderation_status: 'approved', virtual: true }
            : null;
    }
    return ownerAvatars.value[lightboxIndex.value] ?? ownerAvatars.value[0] ?? null;
});

watch(ownerAvatars, (list) => {
    if (!list.length) {
        lightboxIndex.value = 0;
        lightboxAvatarId.value = null;
        if (props.isOwner) lightboxOpen.value = false;
        return;
    }
    if (lightboxAvatarId.value !== null) {
        const foundIdx = list.findIndex((av) => av.id === lightboxAvatarId.value);
        if (foundIdx !== -1) {
            lightboxIndex.value = foundIdx;
            return;
        }
    }
    if (lightboxIndex.value >= list.length) {
        lightboxIndex.value = list.length - 1;
    }
    lightboxAvatarId.value = list[lightboxIndex.value]?.id ?? null;
});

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

function onLightboxKey(e) {
    if (confirmDeleteOpen.value) {
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            cancelDeleteAvatar();
        }
        return;
    }
    if (!lightboxOpen.value) return;
    if (e.key === 'Escape') {
        e.preventDefault();
        e.stopPropagation();
        lightboxOpen.value = false;
    } else if (props.isOwner && ownerAvatars.value.length > 1) {
        if (e.key === 'ArrowRight') {
            e.preventDefault();
            nextLightboxAvatar();
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            prevLightboxAvatar();
        }
    }
}
onMounted(() => {
    document.addEventListener('keydown', onLightboxKey, true);
});
onUnmounted(() => {
    document.removeEventListener('keydown', onLightboxKey, true);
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

function setLightboxIndex(idx) {
    if (!ownerAvatars.value.length) return;
    const safeIdx = ((idx % ownerAvatars.value.length) + ownerAvatars.value.length) % ownerAvatars.value.length;
    lightboxIndex.value = safeIdx;
    lightboxAvatarId.value = ownerAvatars.value[safeIdx]?.id ?? null;
}

function openOwnerGallery(startIndex = null) {
    if (!ownerAvatars.value.length) return;
    if (startIndex !== null && startIndex >= 0 && startIndex < ownerAvatars.value.length) {
        setLightboxIndex(startIndex);
    } else {
        const activeIdx = ownerAvatars.value.findIndex((av) => av.is_active);
        setLightboxIndex(activeIdx >= 0 ? activeIdx : 0);
    }
    lightboxOpen.value = true;
}

function nextLightboxAvatar() {
    if (ownerAvatars.value.length <= 1) return;
    setLightboxIndex(lightboxIndex.value + 1);
}

function prevLightboxAvatar() {
    if (ownerAvatars.value.length <= 1) return;
    setLightboxIndex(lightboxIndex.value - 1);
}

function toggleInlineUploader() {
    showInlineUploader.value = !showInlineUploader.value;
}

function onInlineAvatarUploaded() {
    showInlineUploader.value = false;
    editModal.value = false;
}

function onAvatarClick() {
    if (props.isOwner) {
        if (ownerAvatars.value.length > 0) {
            openOwnerGallery();
        }
        return;
    }
    if (props.user.avatar_url) lightboxOpen.value = true;
}

function requestDeleteCurrentAvatar() {
    deleteTarget.value = { mode: 'current', avatarId: null, replaceWithUpload: false };
    confirmDeleteOpen.value = true;
}

function requestDeleteAvatarItem(avatarId, replaceWithUpload = false) {
    deleteTarget.value = { mode: 'item', avatarId, replaceWithUpload };
    confirmDeleteOpen.value = true;
}

function cancelDeleteAvatar() {
    if (deleteSubmitting.value) return;
    confirmDeleteOpen.value = false;
    deleteTarget.value = null;
}

function confirmDeleteAvatar() {
    const target = deleteTarget.value;
    if (!target || deleteSubmitting.value) return;
    deleteSubmitting.value = true;

    const onSuccess = () => {
        confirmDeleteOpen.value = false;
        deleteTarget.value = null;
        if (target.replaceWithUpload) {
            lightboxOpen.value = false;
            editModal.value = true;
            showInlineUploader.value = true;
        }
    };
    const onFinish = () => {
        deleteSubmitting.value = false;
    };

    if (target.mode === 'current') {
        router.delete(route('profile.delete.avatar'), {
            preserveScroll: true,
            onSuccess,
            onFinish,
        });
        return;
    }

    router.delete(route('profile.avatars.destroy', target.avatarId), {
        preserveScroll: true,
        onSuccess,
        onFinish,
    });
}

function activateAvatar(avatarId) {
    router.post(route('profile.avatars.activate', avatarId), {}, { preserveScroll: true });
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
            <div class="avatar-wrapper" :class="{ 'avatar-clickable': (isOwner && ownerAvatars.length > 0) || (!isOwner && user.avatar_url) }" @click="onAvatarClick">
                <AvatarUploader :user="user" :size="190" :editable="false" />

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

        <!-- История аватарок владельца в одну строку под главной аватаркой -->
        <div v-if="isOwner && ownerAvatars.length > 0" class="header-avatar-history" role="list" aria-label="История аватарок">
            <button
                v-for="(av, idx) in ownerAvatars"
                :key="av.id"
                type="button"
                class="header-av-chip"
                :class="{
                    'is-active': av.is_active,
                    'is-pending': av.moderation_status === 'pending' && !hasAvatarRemarks(av),
                    'is-remarks': hasAvatarRemarks(av),
                }"
                :title="hasAvatarRemarks(av) ? __('profile.header.avatar_gallery.status_remarks') : (av.moderation_status === 'pending' ? __('profile.header.avatar_gallery.status_pending') : (av.is_active ? __('profile.header.avatar_gallery.status_active') : 'Открыть аватарку'))"
                role="listitem"
                @click="openOwnerGallery(idx)"
            >
                <img :src="av.url" alt="" />
                <span v-if="hasAvatarRemarks(av)" class="header-av-chip__badge header-av-chip__badge--remarks" aria-hidden="true">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </span>
                <span v-else-if="av.moderation_status === 'pending'" class="header-av-chip__badge header-av-chip__badge--pending" aria-hidden="true">
                    <i class="fa-solid fa-clock"></i>
                </span>
            </button>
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


        <!-- Lightbox / Owner Avatar Gallery -->
        <Teleport to="body">
            <Transition name="lb">
                <div v-if="lightboxOpen && activeLightboxAvatar" class="lightbox" role="dialog" aria-modal="true" aria-label="Просмотр аватарок" @click="lightboxOpen = false">
                    <button type="button" class="lightbox-close" aria-label="Закрыть" @click.stop="lightboxOpen = false">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>

                    <div class="lightbox-stage" @click.stop>
                        <button
                            v-if="isOwner && ownerAvatars.length > 1"
                            type="button"
                            class="lightbox-nav lightbox-nav--prev"
                            aria-label="Предыдущая аватарка"
                            @click="prevLightboxAvatar"
                        >
                            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                        </button>

                        <div class="lightbox-frame">
                            <div v-if="isOwner" class="lightbox-top-bar">
                                <span v-if="activeAvatarHasRemarks" class="lightbox-status lightbox-status--remarks">
                                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                    <span>{{ __('profile.header.avatar_gallery.status_remarks') }}</span>
                                </span>
                                <span v-else-if="activeLightboxAvatar.is_active" class="lightbox-status lightbox-status--active">
                                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                                    <span>{{ __('profile.header.avatar_gallery.status_active') }}</span>
                                </span>
                                <span v-else-if="activeLightboxAvatar.moderation_status === 'pending'" class="lightbox-status lightbox-status--pending">
                                    <i class="fa-solid fa-clock" aria-hidden="true"></i>
                                    <span>{{ __('profile.header.avatar_gallery.status_pending') }}</span>
                                </span>
                            </div>

                            <img :src="activeLightboxAvatar.url" class="lightbox-img" alt="Avatar" />

                            <div v-if="isOwner && activeAvatarHasRemarks" class="lightbox-remarks">
                                <div class="lightbox-remarks__title">
                                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                    <span>{{ __('profile.header.avatar_gallery.remarks_title') }}</span>
                                </div>
                                <p class="lightbox-remarks__text">{{ activeAvatarRemarksText }}</p>
                            </div>
                        </div>

                        <button
                            v-if="isOwner && ownerAvatars.length > 1"
                            type="button"
                            class="lightbox-nav lightbox-nav--next"
                            aria-label="Следующая аватарка"
                            @click="nextLightboxAvatar"
                        >
                            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div v-if="isOwner" class="lightbox-controls" @click.stop>
                        <!-- Лента миниатюр -->
                        <div v-if="ownerAvatars.length > 1" class="lightbox-thumbs">
                            <button
                                v-for="(av, idx) in ownerAvatars"
                                :key="av.id"
                                type="button"
                                class="lightbox-thumb"
                                :class="{
                                    'is-current': idx === lightboxIndex,
                                    'is-active': av.is_active,
                                    'is-pending': av.moderation_status === 'pending' && !hasAvatarRemarks(av),
                                    'is-remarks': hasAvatarRemarks(av),
                                }"
                                :aria-label="`Аватарка ${idx + 1}`"
                                @click="setLightboxIndex(idx)"
                            >
                                <img :src="av.url" alt="" />
                            </button>
                        </div>

                        <!-- Все элементы управления ПОД лентой с аватарками -->
                        <div class="lightbox-actions-bar">
                            <span v-if="ownerAvatars.length > 1" class="lightbox-counter">
                                <i class="fa-solid fa-images" aria-hidden="true"></i>
                                <span>{{ lightboxIndex + 1 }} / {{ ownerAvatars.length }}</span>
                            </span>

                            <template v-if="!activeLightboxAvatar.virtual">
                                <button
                                    v-if="activeAvatarHasRemarks"
                                    type="button"
                                    class="lightbox-btn lightbox-btn--primary"
                                    @click="requestDeleteAvatarItem(activeLightboxAvatar.id, true)"
                                >
                                    <i class="fa-solid fa-upload" aria-hidden="true"></i>
                                    <span>{{ __('profile.header.avatar_gallery.delete_and_upload') }}</span>
                                </button>
                                <button
                                    v-else-if="activeLightboxAvatar.moderation_status === 'approved' && !activeLightboxAvatar.is_active"
                                    type="button"
                                    class="lightbox-btn lightbox-btn--primary"
                                    @click="activateAvatar(activeLightboxAvatar.id)"
                                >
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                    <span>{{ __('profile.header.avatar_gallery.make_active') }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="lightbox-btn lightbox-btn--danger"
                                    @click="requestDeleteAvatarItem(activeLightboxAvatar.id, false)"
                                >
                                    <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                    <span>{{ __('common.delete') }}</span>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>

        <!-- Подтверждение удаления аватарки через SiteModal -->
        <SiteModal
            :show="confirmDeleteOpen"
            :z-index="10010"
            variant="pink"
            :compact="true"
            max-width="420px"
            :no-history="true"
            @close="cancelDeleteAvatar"
        >
            <div class="av-confirm">
                <div class="av-confirm__icon" aria-hidden="true">
                    <i class="fa-solid fa-trash"></i>
                </div>
                <h3 class="av-confirm__title">{{ __('profile.header.avatar_gallery.delete_confirm_title') }}</h3>
                <p class="av-confirm__text">
                    {{ deleteTarget?.replaceWithUpload
                        ? __('profile.header.avatar_gallery.delete_replace_confirm_body')
                        : __('profile.header.avatar_gallery.delete_confirm_body') }}
                </p>
                <div class="av-confirm__actions">
                    <button type="button" class="av-confirm__btn av-confirm__btn--cancel" :disabled="deleteSubmitting" @click="cancelDeleteAvatar">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        <span>{{ __('common.cancel') }}</span>
                    </button>
                    <button type="button" class="av-confirm__btn av-confirm__btn--danger" :disabled="deleteSubmitting" @click="confirmDeleteAvatar">
                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                        <span>{{ deleteTarget?.replaceWithUpload ? __('profile.header.avatar_gallery.delete_and_upload') : __('common.delete') }}</span>
                    </button>
                </div>
            </div>
        </SiteModal>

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
                        <span>Показывать возраст</span>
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

                <div class="edit-field">
                    <label class="edit-label">{{ __('common.avatar') }}</label>
                    <div class="avatar-edit-actions">
                        <button class="upload-avatar-btn" type="button" @click="toggleInlineUploader">
                            <i class="fa-solid fa-upload" aria-hidden="true"></i>
                            <span>{{ __('profile.header.avatar_gallery.upload_new') }}</span>
                        </button>
                        <button v-if="user.avatar_url" class="delete-avatar-btn" type="button" @click="requestDeleteCurrentAvatar">
                            <i class="fa-solid fa-trash" aria-hidden="true"></i>
                            <span>{{ __('profile.header.delete_avatar') }}</span>
                        </button>
                    </div>
                    <AvatarUploader
                        v-if="showInlineUploader"
                        :user="user"
                        inline
                        @cancel="showInlineUploader = false"
                        @uploaded="onInlineAvatarUploaded"
                    />
                    <div v-if="isOwner && lastAvatarRejection" class="mod-notice mod-notice--rejected">
                        <div class="mod-notice__title">
                            <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
                            <span>Предыдущая аватарка отклонена</span>
                        </div>
                        <div class="mod-notice__text">{{ lastAvatarRejection.reason }}</div>
                    </div>
                </div>

                <div v-if="isOwner && profileModeration" class="mod-notice" :class="'mod-notice--' + profileModeration.status">
                    <div class="mod-notice__title">
                        <i :class="profileModeration.status === 'has_remarks' ? 'fa-solid fa-triangle-exclamation' : 'fa-solid fa-clock'" aria-hidden="true"></i>
                        <span>{{ profileModeration.status === 'has_remarks' ? 'Есть замечания модератора' : 'Изменения профиля на модерации' }}</span>
                    </div>
                    <div v-if="profileModeration.admin_comment" class="mod-notice__text">{{ profileModeration.admin_comment }}</div>
                </div>

                <div v-if="ownerAvatars.length" class="edit-field">
                    <div class="edit-label-row">
                        <label class="edit-label">История аватарок ({{ avatarHistory.length }}/10)</label>
                        <button type="button" class="av-open-all-btn" @click="openOwnerGallery()">
                            <i class="fa-solid fa-images" aria-hidden="true"></i>
                            <span>{{ __('profile.header.avatar_gallery.open_all') }}</span>
                        </button>
                    </div>
                    <div class="avatar-history-grid">
                        <div
                            v-for="(av, idx) in ownerAvatars"
                            :key="av.id"
                            class="av-hist-slot"
                        >
                            <button
                                type="button"
                                class="av-hist-item"
                                :class="{
                                    'is-active': av.is_active,
                                    'is-pending': av.moderation_status === 'pending' && !hasAvatarRemarks(av),
                                    'is-remarks': hasAvatarRemarks(av),
                                }"
                                :title="hasAvatarRemarks(av) ? __('profile.header.avatar_gallery.status_remarks') : (av.moderation_status === 'pending' ? 'На модерации — нажмите для просмотра' : 'Нажмите для просмотра')"
                                @click="openOwnerGallery(idx)"
                            >
                                <img :src="av.url" alt="" />
                            </button>
                            <span v-if="hasAvatarRemarks(av)" class="av-hist-badge av-hist-badge--remarks" aria-hidden="true">
                                <i class="fa-solid fa-triangle-exclamation"></i>
                            </span>
                            <span v-else-if="av.is_active" class="av-hist-badge" aria-hidden="true">
                                <i class="fa-solid fa-check"></i>
                            </span>
                            <span v-else-if="av.moderation_status === 'pending'" class="av-hist-badge av-hist-badge--pending" aria-hidden="true">
                                <i class="fa-solid fa-clock"></i>
                            </span>
                            <button v-if="!av.virtual" type="button" class="av-hist-del" title="Удалить" @click.stop="requestDeleteAvatarItem(av.id, false)">
                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            </button>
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
    width: 34px;
    height: 34px;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 55%);
    background: color-mix(in srgb, var(--color-base-1), transparent 88%);
    color: color-mix(in srgb, var(--color-base-1), transparent 10%);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: color 0.15s, border-color 0.15s, background 0.15s, box-shadow 0.15s, transform 0.15s;
}

.owner-menu > .action-pill:hover {
    color: #fff;
    border-color: color-mix(in srgb, var(--color-base-1), transparent 15%);
    background: color-mix(in srgb, var(--color-base-1), transparent 72%);
    box-shadow: 0 0 10px color-mix(in srgb, var(--color-base-1), transparent 55%);
    transform: scale(1.04);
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
    padding: 1.5rem 0 0.9rem;
    position: relative;
    z-index: 2;
}

.header-avatar-history {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: safe center;
    gap: 0.45rem;
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
    padding: 0.25rem 0.35rem 0.85rem;
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.14) transparent;
}
.header-avatar-history::-webkit-scrollbar {
    height: 3px;
}
.header-avatar-history::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.14);
    border-radius: 999px;
}

.header-av-chip {
    position: relative;
    flex: 0 0 auto;
    width: 34px;
    height: 34px;
    padding: 0;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.04);
    cursor: pointer;
    overflow: visible;
    transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
.header-av-chip:hover {
    transform: translateY(-1px) scale(1.06);
    border-color: rgba(255, 255, 255, 0.42);
}
.header-av-chip.is-active {
    border-color: var(--color-base-1);
    box-shadow: 0 0 0 1px color-mix(in srgb, var(--color-base-1), transparent 55%), 0 0 10px color-mix(in srgb, var(--color-base-1), transparent 60%);
}
.header-av-chip.is-pending {
    border-style: dashed;
    border-color: #f59e0b;
}
.header-av-chip.is-remarks {
    border-style: dashed;
    border-color: #f43f5e;
}
.header-av-chip img {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
    display: block;
}
.header-av-chip__badge {
    position: absolute;
    right: -3px;
    bottom: -3px;
    width: 15px;
    height: 15px;
    border-radius: 5px;
    background: rgba(15, 11, 24, 0.94);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 8px;
    line-height: 1;
}
.header-av-chip__badge--pending {
    border: 1px solid rgba(245, 158, 11, 0.55);
    color: #fcd34d;
}
.header-av-chip__badge--remarks {
    border: 1px solid rgba(244, 63, 94, 0.65);
    color: #fda4af;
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
    margin-left: auto;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.45rem 0.95rem;
    font-size: 0.85rem;
    font-weight: 500;
    border: 1px solid rgba(244, 63, 94, 0.48);
    border-radius: var(--profile-border-radius, 8px);
    background: rgba(244, 63, 94, 0.14);
    color: #fda4af;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s;
}

.delete-avatar-btn:hover {
    border-color: rgba(244, 63, 94, 0.8);
    background: rgba(244, 63, 94, 0.25);
    color: #ffe4e6;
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

/* Lightbox / Owner Avatar Gallery */
.lightbox {
    position: fixed;
    inset: 0;
    z-index: 9998;
    background: rgba(0, 0, 0, 0.9);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1rem;
    padding: 2.5rem 1.25rem 1.5rem;
    cursor: zoom-out;
    backdrop-filter: blur(8px);
}

.lightbox-close {
    position: absolute;
    top: 1rem;
    right: 1.25rem;
    width: 38px;
    height: 38px;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(18, 14, 28, 0.76);
    color: rgba(255, 255, 255, 0.85);
    font-size: 1rem;
    line-height: 1;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: border-color 0.15s, background 0.15s, color 0.15s;
}
.lightbox-close:hover {
    border-color: var(--color-base-1);
    color: #fff;
    background: rgba(255, 178, 239, 0.14);
}

.lightbox-stage {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 1rem;
    max-width: 100%;
    cursor: default;
}

.lightbox-frame {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
}

.lightbox-top-bar {
    width: 100%;
    display: flex;
    justify-content: flex-end;
    min-height: 26px;
}

.lightbox-img {
    max-width: min(76vw, 560px);
    max-height: 58vh;
    object-fit: contain;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 55%);
    box-shadow: 0 0 60px color-mix(in srgb, var(--color-base-1), transparent 85%);
    cursor: default;
}

.lightbox-remarks {
    width: 100%;
    max-width: min(76vw, 560px);
    padding: 0.7rem 0.9rem;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid rgba(244, 63, 94, 0.45);
    background: rgba(244, 63, 94, 0.12);
    color: #ffe4e6;
    font-size: 0.85rem;
    line-height: 1.45;
    text-align: left;
}
.lightbox-remarks__title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-weight: 600;
    color: #fda4af;
    margin-bottom: 0.2rem;
}
.lightbox-remarks__text {
    margin: 0;
    color: rgba(255, 228, 230, 0.92);
}

.lightbox-nav {
    flex-shrink: 0;
    width: 42px;
    height: 42px;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid rgba(255, 255, 255, 0.18);
    background: rgba(18, 14, 28, 0.76);
    color: #fff;
    font-size: 1rem;
    line-height: 1;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: border-color 0.15s, background 0.15s, transform 0.15s;
}
.lightbox-nav:hover {
    border-color: var(--color-base-1);
    background: rgba(255, 178, 239, 0.14);
    transform: scale(1.04);
}

.lightbox-counter {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.46rem 0.8rem;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid rgba(255, 255, 255, 0.14);
    background: rgba(255, 255, 255, 0.06);
    font-size: 0.82rem;
    color: rgba(255, 255, 255, 0.82);
    font-variant-numeric: tabular-nums;
}
.lightbox-status {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.3rem 0.72rem;
    border-radius: var(--profile-border-radius, 8px);
    font-size: 0.78rem;
    font-weight: 600;
}
.lightbox-status--active {
    background: rgba(16, 185, 129, 0.18);
    border: 1px solid rgba(16, 185, 129, 0.45);
    color: #6ee7b7;
}
.lightbox-status--pending {
    background: rgba(245, 158, 11, 0.18);
    border: 1px solid rgba(245, 158, 11, 0.45);
    color: #fcd34d;
}
.lightbox-status--remarks {
    background: rgba(244, 63, 94, 0.2);
    border: 1px solid rgba(244, 63, 94, 0.55);
    color: #fda4af;
}

.lightbox-controls {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.75rem;
    max-width: min(92vw, 720px);
    cursor: default;
}

.lightbox-actions-bar {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    flex-wrap: wrap;
    justify-content: center;
}

.lightbox-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.5rem 1rem;
    border-radius: var(--profile-border-radius, 8px);
    font-size: 0.84rem;
    font-weight: 500;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}
.lightbox-btn--primary {
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 35%);
    background: color-mix(in srgb, var(--color-base-1), transparent 82%);
    color: #fff;
}
.lightbox-btn--primary:hover {
    background: color-mix(in srgb, var(--color-base-1), transparent 70%);
}
.lightbox-btn--danger {
    border: 1px solid rgba(244, 63, 94, 0.48);
    background: rgba(244, 63, 94, 0.14);
    color: #fda4af;
}
.lightbox-btn--danger:hover {
    background: rgba(244, 63, 94, 0.25);
    color: #ffe4e6;
}

.lightbox-thumbs {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 0.5rem;
    max-width: 100%;
    overflow-x: auto;
    padding: 0.25rem 0.35rem;
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.18) transparent;
}
.lightbox-thumb {
    flex: 0 0 auto;
    width: 46px;
    height: 46px;
    padding: 0;
    border-radius: 50%;
    border: 2px solid rgba(255, 255, 255, 0.18);
    background: transparent;
    cursor: pointer;
    overflow: hidden;
    opacity: 0.65;
    transition: opacity 0.15s, border-color 0.15s, transform 0.15s;
}
.lightbox-thumb:hover {
    opacity: 0.95;
}
.lightbox-thumb.is-active {
    border-color: rgba(16, 185, 129, 0.75);
}
.lightbox-thumb.is-pending {
    border-style: dashed;
    border-color: #f59e0b;
}
.lightbox-thumb.is-remarks {
    border-style: dashed;
    border-color: #f43f5e;
}
.lightbox-thumb.is-current {
    opacity: 1;
    border-color: var(--color-base-1);
    transform: scale(1.08);
    box-shadow: 0 0 12px color-mix(in srgb, var(--color-base-1), transparent 55%);
}
.lightbox-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

/* Confirm delete modal */
.av-confirm {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    gap: 0.85rem;
    padding: 0.25rem 0.15rem 0.1rem;
}
.av-confirm__icon {
    width: 50px;
    height: 50px;
    border-radius: var(--profile-border-radius, 8px);
    border: 1px solid rgba(244, 63, 94, 0.45);
    background: rgba(244, 63, 94, 0.14);
    color: #fda4af;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
}
.av-confirm__title {
    margin: 0;
    font-size: 1.08rem;
    font-weight: 700;
    color: #fff;
}
.av-confirm__text {
    margin: 0;
    font-size: 0.88rem;
    line-height: 1.5;
    color: rgba(255, 255, 255, 0.74);
    max-width: 34ch;
}
.av-confirm__actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.55rem;
    width: 100%;
    margin-top: 0.2rem;
}
.av-confirm__btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    padding: 0.55rem 1rem;
    border-radius: var(--profile-border-radius, 8px);
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s ease;
}
.av-confirm__btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.av-confirm__btn--cancel {
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: transparent;
    color: rgba(255, 255, 255, 0.78);
}
.av-confirm__btn--cancel:hover:not(:disabled) {
    border-color: rgba(255, 255, 255, 0.35);
    color: #fff;
}
.av-confirm__btn--danger {
    border: 1px solid rgba(244, 63, 94, 0.55);
    background: rgba(244, 63, 94, 0.2);
    color: #ffe4e6;
}
.av-confirm__btn--danger:hover:not(:disabled) {
    background: rgba(244, 63, 94, 0.35);
}

@media (max-width: 640px) {
    .lightbox-stage {
        gap: 0.5rem;
    }
    .lightbox-nav {
        width: 36px;
        height: 36px;
        font-size: 1.4rem;
    }
    .lightbox-img {
        max-width: 72vw;
        max-height: 55vh;
    }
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
.mod-notice--has_remarks,
.mod-notice--rejected {
    border-color: rgba(244, 63, 94, 0.4);
    background: rgba(244, 63, 94, 0.1);
    color: #fecdd3;
}
.mod-notice__title {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-weight: 600;
}
.mod-notice__text { margin-top: 2px; opacity: 0.85; }
.avatar-edit-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.55rem;
}
.upload-avatar-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.45rem 0.95rem;
    font-size: 0.85rem;
    font-weight: 500;
    border: 1px solid color-mix(in srgb, var(--color-base-1), transparent 45%);
    border-radius: var(--profile-border-radius, 8px);
    background: color-mix(in srgb, var(--color-base-1), transparent 86%);
    color: #fff;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.15s;
}
.upload-avatar-btn:hover {
    background: color-mix(in srgb, var(--color-base-1), transparent 74%);
    border-color: var(--color-base-1);
}
.edit-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}
.av-open-all-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: none;
    background: transparent;
    padding: 0;
    font-size: 0.76rem;
    color: var(--color-base-1);
    cursor: pointer;
    font-family: inherit;
    text-decoration: underline;
    text-underline-offset: 2px;
    opacity: 0.9;
    transition: opacity 0.15s;
}
.av-open-all-btn:hover {
    opacity: 1;
}
.avatar-history-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    padding-top: 2px;
}
.av-hist-slot {
    position: relative;
    width: 76px;
    height: 76px;
    flex: 0 0 auto;
}
.av-hist-item {
    width: 100%;
    height: 100%;
    padding: 0;
    border-radius: 50%;
    overflow: hidden;
    border: 2px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.04);
    cursor: pointer;
    transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
.av-hist-item:hover {
    transform: scale(1.04);
    border-color: rgba(255, 255, 255, 0.45);
}
.av-hist-item.is-active {
    border-color: var(--color-base-1);
    box-shadow: 0 0 12px color-mix(in srgb, var(--color-base-1), transparent 65%);
}
.av-hist-item.is-pending {
    border-style: dashed;
    border-color: #f59e0b;
    opacity: 0.9;
}
.av-hist-item.is-remarks {
    border-style: dashed;
    border-color: #f43f5e;
}
.av-hist-item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}
.av-hist-badge {
    position: absolute;
    left: 0;
    bottom: 0;
    width: 22px;
    height: 22px;
    border-radius: 6px;
    background: rgba(12, 10, 22, 0.94);
    border: 1px solid rgba(110, 231, 183, 0.48);
    color: #6ee7b7;
    font-size: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    pointer-events: none;
}
.av-hist-badge--pending {
    border-color: rgba(245, 158, 11, 0.55);
    color: #fcd34d;
}
.av-hist-badge--remarks {
    border-color: rgba(244, 63, 94, 0.65);
    color: #fda4af;
}
.av-hist-del {
    position: absolute;
    top: 0;
    right: 0;
    width: 22px;
    height: 22px;
    border: 1px solid rgba(255, 255, 255, 0.24);
    border-radius: 6px;
    background: rgba(12, 10, 22, 0.94);
    color: #fff;
    font-size: 11px;
    line-height: 1;
    cursor: pointer;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s, border-color 0.15s;
}
.av-hist-del:hover {
    background: rgba(225, 29, 72, 0.9);
    border-color: rgba(253, 164, 175, 0.7);
}
@media (max-width: 640px) {
    .av-hist-slot {
        width: 68px;
        height: 68px;
    }
}
</style>
