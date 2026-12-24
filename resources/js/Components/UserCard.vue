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
    showNewbieBadge: {
        type: Boolean,
        default: true
    }
});

const { __, transChoice } = useTranslations();

function calcAge(birthDate) {
    if (!birthDate) return null;
    const diff = Date.now() - new Date(birthDate).getTime();
    return Math.floor(diff / (1000 * 60 * 60 * 24 * 365.25));
}

function pluralRu(n, one, few, many) {
    const abs = Math.abs(Number(n) || 0) % 100;
    const rem = abs % 10;
    if (abs > 10 && abs < 20) return many;
    if (rem > 1 && rem < 5) return few;
    if (rem === 1) return one;
    return many;
}

const formatRub = (val) => new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 0 }).format(Math.round(Number(val)));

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
        :class="{ 'is-compact': compact }"
    >
        <UserCardAvatar :user="user" :compact="compact" :show-newbie-badge="showNewbieBadge" />
        <div class="card-body">
            <div class="card-name-row">
                <div class="card-name">{{ user.name }}</div>
            </div>
            <div class="card-badges">
                <span
                    v-if="user.gender"
                    class="card-badge"
                    :class="
                        user.gender === 'female'
                            ? 'card-badge--female'
                            : 'card-badge--male'
                    "
                >
                    <i :class="user.gender === 'female' ? 'fa-solid fa-venus' : 'fa-solid fa-mars'"></i>
                </span>
                <span
                    v-if="calcAge(user.birth_date)"
                    class="card-badge card-badge--age"
                    >{{ calcAge(user.birth_date) }}
                    {{
                        transChoice(
                            "search.age.years",
                            calcAge(user.birth_date),
                        )
                    }}</span
                >
            </div>

            <div v-if="hasIdolStats" class="card-badges card-stats">
                <span v-if="user.active_services_count != null" class="card-badge card-badge--idol-stat">
                    {{ user.active_services_count }} {{ pluralRu(user.active_services_count, 'услуга', 'услуги', 'услуг') }}
                </span>
                <span v-if="user.min_service_price != null" class="card-badge card-badge--price">
                    от {{ formatRub(user.min_service_price) }} ₽
                </span>
                <span v-if="user.trial_services_count > 0" class="card-badge card-badge--trial">
                    Пробная 0 ₽
                </span>
                <span v-if="user.completed_orders_count != null" class="card-badge card-badge--idol-orders">
                    {{ user.completed_orders_count }} выполн.
                </span>
            </div>

            <div v-else-if="hasClientStats" class="card-badges card-stats">
                <span class="card-badge card-badge--client-orders">
                    {{ user.purchased_orders_count }} {{ pluralRu(user.purchased_orders_count, 'заказ', 'заказа', 'заказов') }}
                </span>
            </div>
        </div>
    </Link>
</template>

<style scoped>
.user-card {
    position: relative;
    display: flex;
    flex-direction: column;
    background: linear-gradient(
        135deg,
        rgba(255, 255, 255, 0.05) 0%,
        rgba(255, 255, 255, 0.02) 100%
    );
    border: 1px solid rgba(255, 178, 239, 0.08);
    border-radius: 12px;
    padding: 1rem 0.75rem;
    text-decoration: none;
    transition: all 0.3s ease;
    min-width: 0;
    overflow: hidden;
    align-items: center;
    text-align: center;
}

.user-card.is-compact {
    padding: 0.75rem 0.5rem;
}

.user-card:hover {
    border-color: rgba(255, 178, 239, 0.3);
    box-shadow:
        0 6px 16px -4px rgba(0, 0, 0, 0.4),
        0 0 10px rgba(255, 178, 239, 0.05);
}

.user-card:hover :deep(.card-avatar) {
    border-color: rgba(255, 178, 239, 0.5);
}

.user-card:hover :deep(.card-avatar.is-male) {
    border-color: rgba(100, 210, 255, 0.5);
}

.card-body {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    min-width: 0;
    align-items: center;
    text-align: center;
    width: 100%;
    padding-top: 0.4rem;
}

.is-compact .card-body {
    gap: 0.2rem;
    padding-top: 0.25rem;
}

.card-name-row {
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 0;
    width: 100%;
}

.card-name {
    font-size: 0.95rem;
    font-weight: 600;
    color: #fff;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
    max-width: 100%;
    display: block;
    letter-spacing: 0.01em;
}

.is-compact .card-name {
    font-size: 0.88rem;
}

.card-badges {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    justify-content: center;
}

.is-compact .card-badges {
    gap: 0.25rem;
}

.card-badge {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.2rem 0.5rem;
    border-radius: 6px;
    font-size: 0.75rem;
    font-weight: 500;
    border: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(255, 255, 255, 0.03);
    color: rgba(255, 255, 255, 0.5);
    white-space: nowrap;
    transition: all 0.2s;
}

.is-compact .card-badge {
    padding: 0.15rem 0.4rem;
    font-size: 0.7rem;
}

.user-card:hover .card-badge {
    border-color: rgba(255, 255, 255, 0.15);
    color: rgba(255, 255, 255, 0.7);
}

.card-badge--female {
    border-color: rgba(255, 178, 239, 0.25);
    background: rgba(255, 178, 239, 0.05);
    color: rgba(255, 178, 239, 0.8);
}

.card-badge--male {
    border-color: rgba(100, 210, 255, 0.25);
    background: rgba(100, 210, 255, 0.05);
    color: rgba(100, 210, 255, 0.8);
}

.card-badge--age {
    background: rgba(255, 255, 255, 0.02);
}

.card-stats {
    margin-top: 0.1rem;
}

.card-badge--idol-stat,
.card-badge--idol-orders {
    border-color: rgba(255, 178, 239, 0.28);
    background: rgba(255, 178, 239, 0.07);
    color: rgba(255, 210, 245, 0.92);
}

.card-badge--price {
    border-color: rgba(255, 178, 239, 0.42);
    background: rgba(255, 178, 239, 0.14);
    color: #fff;
    font-weight: 600;
}

.card-badge--trial {
    border-color: rgba(74, 222, 128, 0.35);
    background: rgba(74, 222, 128, 0.1);
    color: #86efac;
}

.card-badge--client-orders {
    border-color: rgba(100, 210, 255, 0.35);
    background: rgba(100, 210, 255, 0.1);
    color: #9be2ff;
}
</style>
