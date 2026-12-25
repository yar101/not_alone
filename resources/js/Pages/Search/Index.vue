<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from "vue";
import { router, usePage, InfiniteScroll } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import PublicLayout from "@/Layouts/PublicLayout.vue";
import { Head } from "@inertiajs/vue3";
import IdolBadge from "@/Components/IdolBadge.vue";
import UserCardAvatar from "@/Components/UserCardAvatar.vue";
import UserCard from "@/Components/UserCard.vue";
import SiteModal from "@/Components/Site/SiteModal.vue";
import SearchFilters from "@/Components/Search/SearchFilters.vue";
import AppSelect from "@/Components/AppSelect.vue";
import {
    ArrowLeft,
    ArrowRight,
    SortUp,
    SortDown,
} from "@element-plus/icons-vue";
import { useTranslations } from "@/composables/useTranslations";

const { __, transChoice, locale } = useTranslations();
const page = usePage();
const isGuest = computed(() => !page.props.auth?.user);
const activeLayout = computed(() => (isGuest.value ? PublicLayout : AppLayout));

function localName(item) {
    return locale.value?.current === "en" && item?.name_en
        ? item.name_en
        : (item?.name_ru ?? item?.name ?? "");
}

const props = defineProps({
    users: Object,
    totalCount: { type: Number, default: null },
    traits: Array,
    interestCategories: Array,
    serviceCategories: Array,
    filters: Object,
});

const LANGUAGES = [
    { code: "ru", label: "Русский" },
    { code: "en", label: "English" },
    { code: "de", label: "Deutsch" },
    { code: "fr", label: "Français" },
    { code: "es", label: "Español" },
    { code: "zh", label: "中文" },
    { code: "ja", label: "日本語" },
    { code: "ko", label: "한국어" },
    { code: "uk", label: "Українська" },
    { code: "pl", label: "Polski" },
    { code: "tr", label: "Türkçe" },
    { code: "ar", label: "العربية" },
];

const TIMEZONES = [
    { value: 'Europe/Kaliningrad', label: 'Калининградское время (UTC+2)' },
    { value: 'Europe/Moscow', label: 'Московское время (UTC+3)' },
    { value: 'Europe/Samara', label: 'Самарское время (UTC+4)' },
    { value: 'Asia/Yekaterinburg', label: 'Екатеринбургское время (UTC+5)' },
    { value: 'Asia/Omsk', label: 'Омское время (UTC+6)' },
    { value: 'Asia/Krasnoyarsk', label: 'Красноярское время (UTC+7)' },
    { value: 'Asia/Irkutsk', label: 'Иркутское время (UTC+8)' },
    { value: 'Asia/Yakutsk', label: 'Якутское время (UTC+9)' },
    { value: 'Asia/Vladivostok', label: 'Владивостокское время (UTC+10)' },
    { value: 'Asia/Magadan', label: 'Магаданское время (UTC+11)' },
    { value: 'Asia/Kamchatka', label: 'Камчатское время (UTC+12)' },
];

// ── Reactive filters ────────────────────────────────────────
const f = ref({
    name: props.filters.name ?? "",
    gender: props.filters.gender ?? "",
    age_from: props.filters.age_from ?? "",
    age_to: props.filters.age_to ?? "",
    is_idol: props.filters.is_idol ?? "1",
    rating_from: props.filters.rating_from ?? "",
    rating_to: props.filters.rating_to ?? "",
    traits: props.filters.traits
        ? [].concat(props.filters.traits).map(Number)
        : [],
    interests: props.filters.interests
        ? [].concat(props.filters.interests).map(Number)
        : [],
    languages: props.filters.languages
        ? [].concat(props.filters.languages)
        : [],
    timezone: props.filters.timezone ?? "",
    service_categories: props.filters.service_categories
        ? [].concat(props.filters.service_categories).map(Number)
        : [],
    sort_by: props.filters.sort_by ?? "rating",
    sort_dir: props.filters.sort_dir ?? "desc",
});

watch(
    () => props.filters,
    (val) => {
        f.value.name = val.name ?? "";
        f.value.gender = val.gender ?? "";
        f.value.age_from = val.age_from ?? "";
        f.value.age_to = val.age_to ?? "";
        f.value.is_idol = val.is_idol ?? "1";
        f.value.rating_from = val.rating_from ?? "";
        f.value.rating_to = val.rating_to ?? "";
        f.value.traits = val.traits ? [].concat(val.traits).map(Number) : [];
        f.value.interests = val.interests
            ? [].concat(val.interests).map(Number)
            : [];
        f.value.languages = val.languages ? [].concat(val.languages) : [];
        f.value.timezone = val.timezone ?? "";
        f.value.service_categories = val.service_categories
            ? [].concat(val.service_categories).map(Number)
            : [];
        f.value.sort_by = val.sort_by ?? "rating";
        f.value.sort_dir = val.sort_dir ?? "desc";

        appliedFilters.value = JSON.parse(JSON.stringify(f.value));
    },
    { deep: true },
);

// Snapshot of last applied state (excluding sort_*)
const appliedFilters = ref(JSON.parse(JSON.stringify(f.value)));

const DIRTY_KEYS = [
    "name",
    "gender",
    "age_from",
    "age_to",
    "is_idol",
    "rating_from",
    "rating_to",
    "traits",
    "interests",
    "languages",
    "timezone",
    "service_categories",
];

const isDirty = computed(() =>
    DIRTY_KEYS.some(
        (k) =>
            JSON.stringify(f.value[k]) !==
            JSON.stringify(appliedFilters.value[k]),
    ),
);

const hasNonDefaultFilters = computed(() =>
    DIRTY_KEYS.some((k) => {
        const val = f.value[k];
        if (k === "is_idol") return val !== "1";
        if (Array.isArray(val)) return val.length > 0;
        return val !== "" && val !== null && val !== undefined;
    }),
);

const showFooter = computed(() => isDirty.value || hasNonDefaultFilters.value);

function apply() {
    const params = {};
    Object.entries(f.value).forEach(([k, v]) => {
        if (k === "is_idol") {
            if (v !== "1") params[k] = v;
            return;
        }
        if (v !== "" && v !== null && !(Array.isArray(v) && v.length === 0)) {
            params[k] = v;
        }
    });
    router.get(route("users.catalog"), params, {
        preserveState: true,
        replace: true,
        reset: ["users"],
        onStart: () => {
            loading.value = true;
            startTime = Date.now();
        },
        onFinish: () => {
            const elapsed = Date.now() - startTime;
            const delay = Math.max(0, MIN_LOADING_MS - elapsed);
            setTimeout(() => {
                loading.value = false;
            }, delay);
        }
    });
}

function applyFilters() {
    appliedFilters.value = JSON.parse(JSON.stringify(f.value));
    apply();
}

// Sort watchers — apply immediately, don't affect isDirty
watch(() => f.value.sort_by, apply);
watch(() => f.value.sort_dir, apply);

function resetFilters() {
    f.value = {
        name: "",
        gender: "",
        age_from: "",
        age_to: "",
        is_idol: "1",
        rating_from: "",
        rating_to: "",
        traits: [],
        interests: [],
        languages: [],
        timezone: "",
        service_categories: [],
        sort_by: "rating",
        sort_dir: "desc",
    };
    appliedFilters.value = JSON.parse(JSON.stringify(f.value));
    router.get(
        route("users.catalog"),
        {},
        {
            preserveState: false,
            replace: true,
            reset: ["users"],
            onStart: () => {
                loading.value = true;
                startTime = Date.now();
            },
            onFinish: () => {
                const elapsed = Date.now() - startTime;
                const delay = Math.max(0, MIN_LOADING_MS - elapsed);
                setTimeout(() => {
                    loading.value = false;
                }, delay);
            }
        },
    );
}

const mobileFiltersOpen = ref(false);
const loading = ref(false);
let startTime = 0;
const MIN_LOADING_MS = 400;

function applyAndClose() {
    mobileFiltersOpen.value = false;
    setTimeout(() => {
        applyFilters();
    }, 50);
}

function resetAndClose() {
    mobileFiltersOpen.value = false;
    setTimeout(() => {
        resetFilters();
    }, 50);
}

const showResetConfirm = ref(false);

function openResetConfirm() {
    showResetConfirm.value = true;
}

function confirmReset() {
    showResetConfirm.value = false;
    if (mobileFiltersOpen.value) {
        resetAndClose();
    } else {
        resetFilters();
    }
}

function toggleSortDir() {
    f.value.sort_dir = f.value.sort_dir === "desc" ? "asc" : "desc";
}

const sortOptions = computed(() => [
    { value: "rating", label: "по рейтингу" },
    { value: "created_at", label: "по дате регистрации" },
]);

// ── Active chips ─────────────────────────────────────────────
const activeChips = computed(() => {
    const chips = [];
    if (f.value.name)
        chips.push({
            label: __("search.active.name", { value: f.value.name }),
            key: "name",
        });
    if (f.value.gender)
        chips.push({
            label: __("search.active.gender", {
                value:
                    f.value.gender === "male"
                        ? __("gender.male")
                        : __("gender.female"),
            }),
            key: "gender",
        });
    if (f.value.age_from || f.value.age_to)
        chips.push({
            label: __("search.active.age", {
                from: f.value.age_from || "…",
                to: f.value.age_to || "…",
            }),
            key: "age",
        });
    if (f.value.is_idol !== "1")
        chips.push({
            label: __("search.active.idol", {
                value:
                    f.value.is_idol === "all"
                        ? __("common.any")
                        : __("common.no"),
            }),
            key: "is_idol",
        });
    if (f.value.rating_from || f.value.rating_to)
        chips.push({
            label: __("search.active.rating", {
                from: f.value.rating_from || "…",
                to: f.value.rating_to || "…",
            }),
            key: "rating",
        });
    f.value.traits.forEach((id) => {
        const t = props.traits.find((x) => x.id === id);
        if (t) chips.push({ label: localName(t), key: "traits", value: id });
    });
    f.value.interests.forEach((id) => {
        for (const cat of props.interestCategories) {
            const i = cat.interests.find((x) => x.id === id);
            if (i) {
                chips.push({
                    label: localName(i),
                    key: "interests",
                    value: id,
                });
                break;
            }
        }
    });
    f.value.languages.forEach((code) => {
        const l = LANGUAGES.find((x) => x.code === code);
        if (l) chips.push({ label: l.label, key: "languages", value: code });
    });
    if (f.value.timezone) {
        const tzObj = TIMEZONES.find(t => t.value === f.value.timezone);
        chips.push({ label: tzObj ? tzObj.label : f.value.timezone, key: "timezone" });
    }
    f.value.service_categories.forEach((id) => {
        const c = (props.serviceCategories ?? []).find((x) => x.id === id);
        if (c)
            chips.push({
                label: localName(c),
                key: "service_categories",
                value: id,
            });
    });
    return chips;
});

function resetChip(chip) {
    if (chip.key === "name") f.value.name = "";
    else if (chip.key === "gender") f.value.gender = "";
    else if (chip.key === "age") {
        f.value.age_from = "";
        f.value.age_to = "";
    } else if (chip.key === "is_idol") f.value.is_idol = "1";
    else if (chip.key === "rating") {
        f.value.rating_from = "";
        f.value.rating_to = "";
    } else if (chip.key === "timezone") f.value.timezone = "";
    else if (
        ["traits", "interests", "languages", "service_categories"].includes(
            chip.key,
        )
    )
        f.value[chip.key] = f.value[chip.key].filter((v) => v !== chip.value);
}

// ── Windowed pagination ──────────────────────────────────────
const visiblePageLinks = computed(() => {
    if (!props.users.links) return [];
    const pages = props.users.links.slice(1, -1);
    if (pages.length <= 7)
        return pages.map((p) => ({ ...p, isEllipsis: false }));

    const currentIdx = pages.findIndex((p) => p.active);
    const delta = 1;
    const result = [];

    pages.forEach((page, i) => {
        const keep =
            i === 0 ||
            i === pages.length - 1 ||
            Math.abs(i - currentIdx) <= delta;
        if (keep) {
            result.push({ ...page, isEllipsis: false });
        } else if (result.length && !result[result.length - 1].isEllipsis) {
            result.push({
                label: "…",
                url: null,
                active: false,
                isEllipsis: true,
            });
        }
    });

    return result;
});

// ── Helpers ─────────────────────────────────────────────────
function calcAge(birthDate) {
    if (!birthDate) return null;
    const diff = Date.now() - new Date(birthDate).getTime();
    return Math.floor(diff / (1000 * 60 * 60 * 24 * 365.25));
}

function genderLabel(g) {
    if (g === "male") return __("gender.abbr.male");
    if (g === "female") return __("gender.abbr.female");
    return "";
}

// ── InfiniteScroll version-change recovery ──────────────────
// Inertia v3 <InfiniteScroll> calls router.reload() with async: true,
// which silently ignores 409 X-Inertia-Version mismatches. Reload the
// page when a user-initiated "Показать ещё" click hits a new deploy version.
let manualLoadMorePending = false;
let removeLocationListener = null;

function loadMore(fetch) {
    manualLoadMorePending = true;
    fetch({
        onFinish: () => {
            manualLoadMorePending = false;
        },
    });
}

onMounted(() => {
    removeLocationListener = router.on("location", (event) => {
        if (manualLoadMorePending && event.detail?.versionChange) {
            event.preventDefault();
            manualLoadMorePending = false;
            window.location.reload();
        }
    });
});

onUnmounted(() => {
    removeLocationListener?.();
});
</script>

<template>
    <Head>
        <title>Каталог</title>
        <meta name="description" content="Каталог исполнителей и собеседников (18+) на платформе Not Alone: фильтры по интересам, категориям услуг и ценам в рублях (₽)." />
    </Head>
    <component :is="activeLayout" v-bind="isGuest ? { activePage: 'catalog' } : {}">
        <div class="search-page">
            <!-- Results -->
            <div class="search-results">
                <!-- Sort bar -->
                <div class="sort-bar">
                    <div class="sort-controls">
                        <span class="sort-label">{{ __("search.sort_by") }}</span>
                        <AppSelect
                            v-model="f.sort_by"
                            :options="sortOptions"
                            class="sort-select"
                        />
                        <button
                            @click="toggleSortDir"
                            class="sort-dir-btn"
                            :title="
                                f.sort_dir === 'desc'
                                    ? __('search.sort.desc')
                                    : __('search.sort.asc')
                            "
                        >
                            <el-icon
                                ><SortDown
                                    v-if="f.sort_dir === 'desc'" /><SortUp
                                    v-else
                            /></el-icon>
                        </button>
                    </div>
                    <div class="sort-bar-right">
                        <div class="found-count">
                            <template v-if="totalCount !== null">
                                {{ __("search.found", { count: totalCount }) }}
                            </template>
                            <template v-else-if="users?.data">
                                Показано: {{ users.data.length }}
                            </template>
                        </div>
                        <button
                            class="mobile-filters-toggle"
                            @click="mobileFiltersOpen = !mobileFiltersOpen"
                        >
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="4" y1="6" x2="20" y2="6" />
                                <line x1="8" y1="12" x2="16" y2="12" />
                                <line x1="10" y1="18" x2="14" y2="18" />
                            </svg>
                            {{ __("search.filters.title") }}
                            <span v-if="isDirty || hasNonDefaultFilters" class="mobile-filters-dot"></span>
                        </button>
                    </div>
                </div>

                <!-- Cards (единый скролл страницы + нативный Inertia v3 InfiniteScroll) -->
                <div class="results-body">
                    <Transition name="results-fade" mode="out-in">
                        <div v-if="loading" key="loader" class="results-loading">
                            <div class="glass-loader">
                                <span class="dot"></span>
                                <span class="dot"></span>
                                <span class="dot"></span>
                            </div>
                        </div>

                        <div v-else-if="users?.data?.length > 0" key="grid">
                            <InfiniteScroll
                                data="users"
                                manual
                                preserve-url
                                items-element=".user-grid"
                            >
                                <div class="user-grid">
                                    <UserCard
                                        v-for="user in users.data"
                                        :key="user.id"
                                        :user="user"
                                        :wide="true"
                                        :show-newbie-badge="false"
                                    />
                                </div>

                                <template #next="{ fetch, loading: loadingMore, hasMore }">
                                    <div v-if="hasMore" class="load-more-wrap">
                                        <button
                                            type="button"
                                            class="load-more-btn"
                                            :disabled="loadingMore"
                                            @click="() => loadMore(fetch)"
                                        >
                                            <span v-if="loadingMore">Загружаем…</span>
                                            <span v-else>Показать ещё</span>
                                        </button>
                                    </div>
                                </template>
                            </InfiniteScroll>
                        </div>

                        <div v-else key="empty" class="no-results">
                            <p>{{ __("search.empty") }}</p>
                        </div>
                    </Transition>
                </div>
            </div>

            <!-- Sidebar (right) -->
            <aside
                class="search-sidebar"
                :class="{ 'search-sidebar--mobile-open': mobileFiltersOpen }"
            >
                <div class="sidebar-inner">
                    <h2 class="sidebar-title">
                        {{ __("search.filters.title") }}
                    </h2>

                    <SearchFilters
                        v-model="f"
                        :traits="traits"
                        :interest-categories="interestCategories"
                        :service-categories="serviceCategories"
                        :languages="LANGUAGES"
                        :timezones="TIMEZONES"
                        :active-chips="activeChips"
                        @reset-chip="resetChip"
                    />
                </div>

                <Transition name="slide-up">
                    <div v-if="showFooter" class="sidebar-footer">
                        <button v-if="isDirty" class="apply-btn" @click="applyFilters">
                            {{ __("search.filters.apply") }}
                        </button>
                        <button v-if="hasNonDefaultFilters || isDirty" class="reset-btn" @click="openResetConfirm">
                            <i class="fa-solid fa-arrow-rotate-left"></i>
                            {{ __("search.filters.reset") }}
                        </button>
                    </div>
                </Transition>
            </aside>
        </div>
    </component>

    <!-- Mobile filters modal -->
    <SiteModal
        :show="mobileFiltersOpen"
        variant="pink"
        @close="mobileFiltersOpen = false"
    >
        <div class="mf-wrap">
            <h2 class="mf-title">{{ __("search.filters.title") }}</h2>

            <SearchFilters
                v-model="f"
                :traits="traits"
                :interest-categories="interestCategories"
                :service-categories="serviceCategories"
                :languages="LANGUAGES"
                :timezones="TIMEZONES"
                :active-chips="activeChips"
                @reset-chip="resetChip"
            />

            <!-- Липкие кнопки Применить и Сбросить -->
            <Transition name="slide-up">
                <div v-if="showFooter" class="mf-footer">
                    <button
                        v-if="isDirty"
                        type="button"
                        class="apply-btn"
                        @click.stop="applyAndClose"
                    >
                        {{ __("search.filters.apply") }}
                    </button>
                    <button
                        v-if="hasNonDefaultFilters || isDirty"
                        type="button"
                        class="reset-btn"
                        @click.stop="openResetConfirm"
                    >
                        <i class="fa-solid fa-arrow-rotate-left"></i>
                        {{ __("search.filters.reset") }}
                    </button>
                </div>
            </Transition>
        </div>
    </SiteModal>

    <!-- Confirm Reset Modal -->
    <SiteModal
        :show="showResetConfirm"
        variant="pink"
        :compact="true"
        max-width="420px"
        @close="showResetConfirm = false"
    >
        <div class="filter-reset-modal">
            <div class="filter-reset-modal__icon">
                <i class="fa-solid fa-arrow-rotate-left"></i>
            </div>
            <h3 class="filter-reset-modal__title">
                {{ __("search.filters.reset_confirm_title") }}
            </h3>
            <p class="filter-reset-modal__text">
                {{ __("search.filters.reset_confirm_text") }}
            </p>
            <div class="filter-reset-modal__actions">
                <button
                    type="button"
                    class="filter-reset-modal__btn filter-reset-modal__btn--cancel"
                    @click="showResetConfirm = false"
                >
                    {{ __("common.cancel") }}
                </button>
                <button
                    type="button"
                    class="filter-reset-modal__btn filter-reset-modal__btn--confirm"
                    @click="confirmReset"
                >
                    {{ __("search.filters.reset") }}
                </button>
            </div>
        </div>
    </SiteModal>
</template>

<style scoped>
/* ── Page layout (единый глобальный скролл + sticky-фильтры справа) ─── */
.search-page {
    max-width: 1680px;
    width: 100%;
    margin: 0 auto;
    padding: 1.25rem 1.5rem 2.5rem;
    display: flex;
    gap: 1.5rem;
    align-items: flex-start;
}

/* ── Sidebar ─────────────────────────────────────────────── */
.search-sidebar {
    width: 300px;
    flex-shrink: 0;
    position: sticky;
    top: calc(var(--header-sticky-offset, 84px) + var(--impersonate-banner-height, 0px));
    max-height: calc(100vh - var(--header-sticky-offset, 84px) - 2rem - var(--impersonate-banner-height, 0px));
    display: flex;
    flex-direction: column;
    border-radius: 16px;
    background: rgba(20, 15, 25, 0.48);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.14), 0 4px 20px rgba(0, 0, 0, 0.2);
    overflow: hidden;
}

.sidebar-inner {
    scrollbar-width: thin;
    scrollbar-color: rgba(224, 85, 143, 0.6) rgba(255, 255, 255, 0.04);
}

.sidebar-inner::-webkit-scrollbar {
    width: 6px;
}

.sidebar-inner::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.04);
    border-radius: 3px;
}

.sidebar-inner::-webkit-scrollbar-thumb {
    background: rgba(224, 85, 143, 0.5);
    border-radius: 3px;
}

.sidebar-inner::-webkit-scrollbar-thumb:hover {
    background: rgba(224, 85, 143, 0.8);
}

.sidebar-inner {
    flex: 1;
    overflow-y: auto;
    padding: 1.75rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 1.4rem;
}

.sidebar-footer {
    flex-shrink: 0;
    padding: 0.85rem 1.25rem;
    border-top: 1px solid rgba(255, 178, 239, 0.12);
    background: rgba(14, 11, 24, 0.95);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.apply-btn {
    width: 100%;
    padding: 0.65rem 1rem;
    border-radius: 6px;
    border: 1px solid rgba(255, 178, 239, 0.25);
    background: rgba(255, 178, 239, 0.08);
    color: var(--color-base-1);
    font-size: 0.92rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: inherit;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
}

.apply-btn:hover {
    background: rgba(255, 178, 239, 0.16);
    border-color: rgba(255, 178, 239, 0.45);
    color: #fff;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12);
}

.slide-up-enter-active,
.slide-up-leave-active {
    transition:
        opacity 0.2s,
        transform 0.2s;
}

.slide-up-enter-from,
.slide-up-leave-to {
    opacity: 0;
    transform: translateY(8px);
}

.sidebar-title {
    font-size: 1.05rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.7);
    margin: 0;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

/* ── Reset button ────────────────────────────────────────── */
.reset-btn {
    width: 100%;
    padding: 0.55rem 1rem;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.04);
    color: rgba(255, 255, 255, 0.6);
    font-size: 0.88rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s ease;
    font-family: inherit;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
}

.reset-btn:hover {
    background: rgba(248, 113, 113, 0.12);
    border-color: rgba(248, 113, 113, 0.4);
    color: #fca5a5;
}

/* ── Results panel ───────────────────────────────────────── */
.results-body {
    scrollbar-width: thin;
    scrollbar-color: rgba(224, 85, 143, 0.6) rgba(255, 255, 255, 0.04);
}

.results-body::-webkit-scrollbar {
    width: 6px;
}

.results-body::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.04);
    border-radius: 3px;
}

.results-body::-webkit-scrollbar-thumb {
    background: rgba(224, 85, 143, 0.5);
    border-radius: 3px;
}

.results-body::-webkit-scrollbar-thumb:hover {
    background: rgba(224, 85, 143, 0.8);
}

.search-results {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.results-body {
    display: flex;
    flex-direction: column;
    position: relative;
}

.load-more-wrap {
    display: flex;
    justify-content: center;
    padding: 1.75rem 0 0.5rem;
}

.load-more-btn {
    min-width: 220px;
    padding: 0.72rem 1.8rem;
    border-radius: 10px;
    border: 1px solid rgba(255, 178, 239, 0.36);
    background: rgba(255, 178, 239, 0.12);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    color: #ffb2ef;
    font-family: inherit;
    font-size: 0.94rem;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.15s ease;
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.28);
}

.load-more-btn:hover:not(:disabled) {
    background: rgba(255, 178, 239, 0.22);
    border-color: rgba(255, 178, 239, 0.6);
    color: #fff;
    transform: translateY(-1px);
}

.load-more-btn:disabled {
    opacity: 0.6;
    cursor: wait;
}

.results-loading-more {
    display: flex;
    justify-content: center;
    padding: 1.5rem 0 0.5rem;
}

.glass-loader--sm {
    padding: 0.75rem 1.5rem;
}

/* ── Loading state ── */
.results-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 6rem 0;
}

.glass-loader {
    display: flex;
    gap: 8px;
    padding: 1.5rem 2.5rem;
    background: rgba(255, 178, 239, 0.05);
    border: 1px solid rgba(255, 178, 239, 0.12);
    border-radius: 20px;
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.2);
}

.glass-loader .dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--color-base-1);
    box-shadow: 0 0 10px var(--color-base-1);
    animation: dot-pulse 1.4s infinite ease-in-out both;
}

.glass-loader .dot:nth-child(2) {
    animation-delay: 0.2s;
    background: var(--color-base-2);
    box-shadow: 0 0 10px var(--color-base-2);
}

.glass-loader .dot:nth-child(3) {
    animation-delay: 0.4s;
}

@keyframes dot-pulse {
    0%, 80%, 100% { transform: scale(0.6); opacity: 0.4; }
    40% { transform: scale(1.1); opacity: 1; }
}

/* ── Transitions ── */
.results-fade-enter-active,
.results-fade-leave-active {
    transition: opacity 0.15s ease-in-out, transform 0.15s ease-in-out;
}

.results-fade-enter-from,
.results-fade-leave-to {
    opacity: 0;
    transform: scale(0.98);
}

/* ── Sort bar ────────────────────────────────────────────── */
.sort-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 1rem 1.25rem 0;
}

.sort-controls {
    display: flex;
    align-items: center;
    gap: 0.75rem;
}

.sort-label {
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.4);
}

.sort-select {
    width: 220px;
}

.sort-dir-btn {
    padding: 0.58rem 0.75rem;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 3px;
    color: rgba(255, 255, 255, 0.85);
    font-size: 1.1rem;
    cursor: pointer;
    transition: all 0.15s;
    display: flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
}

.sort-dir-btn:hover {
    border-color: rgba(255, 255, 255, 0.2);
    background: rgba(255, 255, 255, 0.08);
}

.sort-bar-right {
    display: flex;
    align-items: center;
    gap: 1rem;
}

.found-count {
    font-size: 0.9rem;
    color: rgba(255, 255, 255, 0.35);
}

/* ── User grid (1 широкая карточка на целый ряд) ────────── */
.user-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 1.1rem;
}

/* ── No results ──────────────────────────────────────────── */
.no-results {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 4rem 0;
    color: rgba(255, 255, 255, 0.3);
    font-size: 1rem;
}

/* ── Pagination ──────────────────────────────────────────── */
.pagination {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    justify-content: center;
    flex-wrap: nowrap;
    padding-top: 0.5rem;
    flex-shrink: 0;
}

.pagination::before,
.pagination::after {
    content: "";
    flex: 1;
    height: 1.5px;
    background: linear-gradient(
        to var(--dir),
        rgba(140, 100, 230, 0.7),
        transparent
    );
    min-width: 0;
}

@media (max-width: 600px) {
    .pagination {
        gap: 0.2rem;
    }
    .page-btn {
        min-width: 34px;
        height: 34px;
        font-size: 0.82rem;
        padding: 0 0.35rem;
    }
    .page-ellipsis {
        min-width: 20px;
    }
}

.pagination::before {
    --dir: left;
}

.pagination::after {
    --dir: right;
}

.page-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 42px;
    height: 42px;
    padding: 0 0.8rem;
    border-radius: 5px;
    border: 1px solid rgba(255, 178, 239, 0.2);
    background: transparent;
    color: rgba(255, 255, 255, 0.5);
    font-size: 1rem;
    text-decoration: none;
    transition: all 0.15s;
}

.page-btn:not(.page-btn--disabled):not(.page-btn--active):hover {
    border-color: rgba(255, 178, 239, 0.5);
    color: rgba(255, 255, 255, 0.9);
    background: rgba(255, 178, 239, 0.08);
}

.page-btn--active {
    border-color: rgba(255, 178, 239, 0.6);
    background: rgba(255, 178, 239, 0.2);
    color: #ffb2ef;
}

.page-btn--disabled {
    opacity: 0.3;
    cursor: default;
}

.page-ellipsis {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 42px;
    height: 42px;
    color: rgba(255, 255, 255, 0.3);
    font-size: 1rem;
    letter-spacing: 0.05em;
}

/* ── Mobile ──────────────────────────────────────────────── */
.mobile-filters-toggle {
    display: none;
    align-items: center;
    gap: 0.4rem;
    position: relative;
    padding: 0.35rem 0.7rem;
    border: 1px solid rgba(255, 178, 239, 0.3);
    border-radius: 6px;
    background: rgba(255, 178, 239, 0.08);
    color: rgba(255, 255, 255, 0.7);
    font-size: 0.82rem;
    font-family: inherit;
    cursor: pointer;
    transition:
        border-color 0.15s,
        background 0.15s;
}
.mobile-filters-toggle:hover {
    border-color: rgba(255, 178, 239, 0.55);
    background: rgba(255, 178, 239, 0.14);
}
.mobile-filters-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #ffb2ef;
    flex-shrink: 0;
}

@media (max-width: 768px) {
    .mobile-filters-toggle {
        display: flex;
    }

    .search-page {
        flex-direction: column;
        height: auto;
        overflow: visible;
        align-items: stretch;
    }

    .search-sidebar {
        display: none;
    }

    .search-results {
        height: auto;
        overflow: visible;
    }

    .results-body {
        overflow-y: visible;
        justify-content: flex-start;
    }

    .user-grid {
        grid-template-columns: 1fr;
    }

    /* ── Mobile Sort Bar Redesign ── */
    .sort-bar {
        flex-direction: column-reverse;
        align-items: stretch;
        gap: 1rem;
        padding: 1rem 1rem 0;
    }

    .sort-bar-right {
        display: flex;
        justify-content: space-between;
        align-items: center;
        width: 100%;
    }

    .sort-controls {
        width: 100%;
        flex-direction: row;
        gap: 0.35rem;
    }

    .sort-label {
        display: none;
    }

    .sort-select {
        flex: 1;
        width: auto;
        padding: 0.5rem 0.4rem !important;
        font-size: 0.82rem !important;
    }

    .sort-dir-btn {
        flex: 0 0 44px;
        padding: 0.5rem 0;
        height: 38px;
    }

    .pagination {
        gap: 0.25rem;
        justify-content: center;
        flex-wrap: wrap;
    }
    .page-btn {
        min-width: 32px;
        height: 32px;
        font-size: 0.82rem;
        padding: 0 0.2rem;
    }
    .page-btn .el-icon {
        font-size: 1.1rem;
    }
    .page-btn:first-child,
    .page-btn:last-child {
        min-width: 44px;
    }
    .page-ellipsis {
        min-width: 24px;
        height: 32px;
    }
}

/* ── Mobile filters modal content ────────────────────────── */
.mf-wrap {
    display: flex;
    flex-direction: column;
    gap: 1.4rem;
}

.mf-title {
    font-size: 1.05rem;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.7);
    margin: 0;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.mf-reset-btn {
    margin-top: 0.5rem;
}

.mf-footer {
    position: sticky;
    bottom: -1.25rem;
    margin: 1rem -1.25rem -1.25rem;
    padding: 0.85rem 1.25rem;
    background: rgba(14, 11, 24, 0.95);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border-top: 1px solid rgba(255, 178, 239, 0.15);
    z-index: 10;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

/* ── Filter Reset Confirm Modal ──────────────────────────── */
.filter-reset-modal {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    padding: 0.75rem 0.5rem 0.25rem;
    gap: 0.75rem;
}

.filter-reset-modal__icon {
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: rgba(248, 113, 113, 0.12);
    border: 1px solid rgba(248, 113, 113, 0.3);
    color: #fca5a5;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    margin-bottom: 0.25rem;
}

.filter-reset-modal__title {
    font-size: 1.15rem;
    font-weight: 700;
    color: rgba(255, 255, 255, 0.95);
    margin: 0;
}

.filter-reset-modal__text {
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.6);
    line-height: 1.45;
    margin: 0;
    max-width: 320px;
}

.filter-reset-modal__actions {
    display: flex;
    gap: 0.6rem;
    width: 100%;
    margin-top: 0.5rem;
}

.filter-reset-modal__btn {
    flex: 1;
    padding: 0.65rem 1rem;
    border-radius: 6px;
    font-size: 0.9rem;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    transition: all 0.15s ease;
    border: 1px solid transparent;
}

.filter-reset-modal__btn--cancel {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.12);
    color: rgba(255, 255, 255, 0.75);
}

.filter-reset-modal__btn--cancel:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
}

.filter-reset-modal__btn--confirm {
    background: rgba(248, 113, 113, 0.2);
    border-color: rgba(248, 113, 113, 0.5);
    color: #fca5a5;
}

.filter-reset-modal__btn--confirm:hover {
    background: rgba(248, 113, 113, 0.32);
    border-color: rgba(248, 113, 113, 0.8);
    color: #fff;
    box-shadow: 0 0 12px rgba(248, 113, 113, 0.25);
}
</style>
