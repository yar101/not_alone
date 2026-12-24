<script setup>
import { computed } from 'vue';
import { Link } from "@inertiajs/vue3";
import { useTranslations } from "@/composables/useTranslations";
import UserCardAvatar from "@/Components/UserCardAvatar.vue";

const props = defineProps({
    user: {
        type: Object,
        required: true
    },
    compact: {
        type: Boolean,
        default: false
    },
    wide: {
        type: Boolean,
        default: false
    },
    showNewbieBadge: {
        type: Boolean,
        default: true
    }
});

const { transChoice } = useTranslations();

function pluralRu(n, one, few, many) {
    const abs = Math.abs(Number(n) || 0) % 100;
    const rem = abs % 10;
    if (abs > 10 && abs < 20) return many;
    if (rem > 1 && rem < 5) return few;
    if (rem === 1) return one;
    return many;
}

const formatRub = (val) =>
    new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 0 }).format(Math.round(Number(val)));

const displayAge = computed(() => {
    const n = Number(props.user.age);
    return Number.isFinite(n) && n >= 18 ? Math.floor(n) : null;
});

const aboutLine = computed(() => {
    const text = String(props.user.about ?? '').replace(/\s+/g, ' ').trim();
    return text.length > 0 ? text : null;
});

const hasIdolStats = computed(() =>
    props.user.is_idol && (
        props.user.active_services_count != null
        || props.user.min_service_price != null
        || props.user.trial_services_count > 0
        || props.user.completed_orders_count != null
    )
);

const hasClientStats = computed(() =>
    !props.user.is_idol && props.user.purchased_orders_count != null
);
</script>

<template>
    <Link
        :href="route('profile.show', { user: user.id }) + '#about'"
        class="user-card"
        :class="{
            'is-compact': compact,
            'is-wide': wide,
            'is-male': user.gender === 'male',
        }"
    >
        <!-- Левая колонка: аватар + статус/рейтинг -->
        <div class="card-media">
            <UserCardAvatar
                :user="user"
                :compact="!wide"
                :show-newbie-badge="showNewbieBadge"
            />
        </div>

        <!-- Правая колонка: имя, метаданные, описание, цена/статистика -->
        <div class="card-body">
            <div class="card-header-row">
                <div class="card-name" :title="user.name">{{ user.name }}</div>
                <div class="card-meta">
                    <span
                        v-if="user.gender"
                        class="card-badge"
                        :class="user.gender === 'female' ? 'card-badge--female' : 'card-badge--male'"
                        :aria-label="user.gender === 'female' ? 'Женский пол' : 'Мужской пол'"
                    >
                        <i :class="user.gender === 'female' ? 'fa-solid fa-venus' : 'fa-solid fa-mars'"></i>
                    </span>
                    <span v-if="displayAge" class="card-badge card-badge--age">
                        {{ displayAge }} {{ transChoice("search.age.years", displayAge) }}
                    </span>
                </div>
            </div>

            <p v-if="aboutLine" class="card-about">{{ aboutLine }}</p>

            <div v-if="hasIdolStats" class="card-stats">
                <span v-if="user.min_service_price != null" class="card-badge card-badge--price">
                    от {{ formatRub(user.min_service_price) }} ₽
                </span>
                <span v-if="user.trial_services_count > 0" class="card-badge card-badge--trial">
                    Пробная 0 ₽
                </span>
                <span v-if="user.active_services_count != null" class="card-badge card-badge--idol-stat">
                    {{ user.active_services_count }} {{ pluralRu(user.active_services_count, 'услуга', 'услуги', 'услуг') }}
                </span>
                <span v-if="user.completed_orders_count != null" class="card-badge card-badge--idol-orders">
                    {{ user.completed_orders_count }} выполн.
                </span>
            </div>

            <div v-else-if="hasClientStats" class="card-stats">
                <span class="card-badge card-badge--client-orders">
                    {{ user.purchased_orders_count }} {{ pluralRu(user.purchased_orders_count, 'заказ', 'заказа', 'заказов') }}
                </span>
            </div>
        </div>

        <div v-if="wide" class="card-arrow" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="9 18 15 12 9 6" />
            </svg>
        </div>
    </Link>
</template>

<style scoped>
.user-card {
    position: relative;
    display: flex;
    flex-direction: row;
    align-items: center;
    gap: 0.95rem;
    background: linear-gradient(
        135deg,
        rgba(22, 16, 36, 0.56) 0%,
        rgba(12, 9, 22, 0.44) 100%
    );
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255, 178, 239, 0.12);
    border-radius: 14px;
    padding: 0.85rem 1rem;
    text-decoration: none;
    transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
    min-width: 0;
    overflow: hidden;
    text-align: left;
}

.user-card:hover {
    border-color: rgba(255, 178, 239, 0.42);
    background: linear-gradient(
        135deg,
        rgba(34, 22, 50, 0.68) 0%,
        rgba(18, 12, 30, 0.56) 100%
    );
    box-shadow: 0 10px 28px -8px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    transform: translateY(-1px);
}

.user-card.is-male:hover {
    border-color: rgba(100, 210, 255, 0.42);
}

.card-media {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 96px;
}

.card-media :deep(.card-avatar-wrap) {
    margin-bottom: 0;
}

.card-media :deep(.card-avatar) {
    width: 78px;
    height: 78px;
}

.card-media :deep(.user-active-frame) {
    width: 78px;
    height: 78px;
}

.card-body {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 0.45rem;
}

.card-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    min-width: 0;
}

.card-name {
    font-size: 1rem;
    font-weight: 600;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
    letter-spacing: 0.01em;
}

.card-meta {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    flex-shrink: 0;
}

.card-about {
    margin: 0;
    font-size: 0.81rem;
    line-height: 1.4;
    color: rgba(255, 255, 255, 0.64);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.card-stats {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
}

.card-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.16rem 0.48rem;
    border-radius: 6px;
    font-size: 0.72rem;
    font-weight: 500;
    border: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(255, 255, 255, 0.03);
    color: rgba(255, 255, 255, 0.68);
    white-space: nowrap;
    line-height: 1.25;
}

.card-badge--female {
    border-color: rgba(255, 178, 239, 0.28);
    background: rgba(255, 178, 239, 0.08);
    color: rgba(255, 178, 239, 0.94);
}

.card-badge--male {
    border-color: rgba(100, 210, 255, 0.28);
    background: rgba(100, 210, 255, 0.08);
    color: rgba(100, 210, 255, 0.94);
}

.card-badge--age {
    background: rgba(255, 255, 255, 0.05);
    color: rgba(255, 255, 255, 0.8);
}

.card-badge--idol-stat,
.card-badge--idol-orders {
    border-color: rgba(255, 178, 239, 0.26);
    background: rgba(255, 178, 239, 0.07);
    color: rgba(255, 218, 247, 0.92);
}

.card-badge--price {
    border-color: rgba(255, 178, 239, 0.48);
    background: rgba(255, 178, 239, 0.16);
    color: #fff;
    font-weight: 600;
}

.card-badge--trial {
    border-color: rgba(74, 222, 128, 0.42);
    background: rgba(74, 222, 128, 0.12);
    color: #86efac;
}

.card-badge--client-orders {
    border-color: rgba(100, 210, 255, 0.36);
    background: rgba(100, 210, 255, 0.1);
    color: #9be2ff;
}

/* ── Wide full-row layout for /catalog ─────────────────────── */
.user-card.is-wide {
    min-height: 168px;
    padding: 1.4rem 1.75rem;
    gap: 1.65rem;
    border-radius: 18px;
}

.is-wide .card-media {
    width: 142px;
}

.is-wide .card-media :deep(.card-avatar) {
    width: 118px;
    height: 118px;
    border-width: 2.5px;
}

.is-wide .card-media :deep(.card-avatar__initials) {
    font-size: 2.75rem;
}

.is-wide .card-media :deep(.user-active-frame) {
    width: 118px;
    height: 118px;
}

.is-wide .card-media :deep(.card-avatar-badges) {
    transform: scale(1.08);
    transform-origin: center top;
}

.is-wide .card-body {
    gap: 0.72rem;
}

.is-wide .card-header-row {
    justify-content: flex-start;
    flex-wrap: wrap;
    gap: 0.55rem 0.85rem;
}

.is-wide .card-name {
    font-size: 1.38rem;
    font-weight: 700;
    letter-spacing: 0.005em;
}

.is-wide .card-about {
    font-size: 0.96rem;
    line-height: 1.52;
    color: rgba(255, 255, 255, 0.72);
    white-space: normal;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    max-width: 820px;
}

.is-wide .card-stats {
    gap: 0.5rem;
    margin-top: 0.1rem;
}

.is-wide .card-badge {
    padding: 0.28rem 0.72rem;
    border-radius: 8px;
    font-size: 0.84rem;
    gap: 0.35rem;
}

.is-wide .card-badge--price {
    font-size: 0.92rem;
    padding: 0.3rem 0.82rem;
}

.card-arrow {
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 10px;
    border: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(255, 255, 255, 0.03);
    color: rgba(255, 255, 255, 0.42);
    transition: color 0.2s ease, border-color 0.2s ease, background-color 0.2s ease, transform 0.2s ease;
}

.user-card:hover .card-arrow {
    color: #ffb2ef;
    border-color: rgba(255, 178, 239, 0.38);
    background: rgba(255, 178, 239, 0.1);
    transform: translateX(3px);
}

.user-card.is-male:hover .card-arrow {
    color: #9be2ff;
    border-color: rgba(100, 210, 255, 0.38);
    background: rgba(100, 210, 255, 0.1);
}

@media (max-width: 680px) {
    .user-card,
    .user-card.is-wide {
        min-height: 0;
        padding: 1rem 1.05rem;
        gap: 1rem;
        border-radius: 14px;
    }

    .card-media,
    .is-wide .card-media {
        width: 88px;
    }

    .card-media :deep(.card-avatar),
    .card-media :deep(.user-active-frame),
    .is-wide .card-media :deep(.card-avatar),
    .is-wide .card-media :deep(.user-active-frame) {
        width: 78px;
        height: 78px;
    }

    .is-wide .card-media :deep(.card-avatar__initials) {
        font-size: 1.9rem;
    }

    .is-wide .card-media :deep(.card-avatar-badges) {
        transform: none;
    }

    .is-wide .card-name {
        font-size: 1.12rem;
    }

    .is-wide .card-about {
        font-size: 0.86rem;
    }

    .is-wide .card-badge,
    .is-wide .card-badge--price {
        font-size: 0.76rem;
        padding: 0.22rem 0.55rem;
    }

    .card-arrow {
        display: none;
    }
}
</style>
