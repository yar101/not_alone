<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from "vue";
import { router, Link } from "@inertiajs/vue3";
import { useTranslations } from "@/composables/useTranslations";
import LocaleSwitcher from "@/Components/Site/LocaleSwitcher.vue";

const props = defineProps({
    activePage: { type: String, default: "home" },
});

const { __ } = useTranslations();

const tabs = computed(() => [
    {
        key: "home",
        label: __("nav.home"),
        icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9.5z"/><polyline points="9 21 9 12 15 12 15 21"/></svg>`,
    },
    {
        key: "catalog",
        label: "Каталог",
        icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>`,
    },
    {
        key: "about",
        label: __("nav.about"),
        icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L13.8 9.2L21 12L13.8 14.8L12 22L10.2 14.8L3 12L10.2 9.2L12 2Z"/></svg>`,
    },
    /* {
        key: "news",
        label: __("nav.news"),
        icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2Zm0 0a2 2 0 0 1-2-2v-9c0-1.1.9-2 2-2h2"/><path d="M18 14h-8M15 18h-5M10 6h8v4h-8z"/></svg>`,
    }, */
    {
        key: "contacts",
        label: __("nav.contacts"),
        icon: `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>`,
    },
]);

const visualActive = ref(props.activePage);
const mobileMenuOpen = ref(false);

watch(
    () => props.activePage,
    (val) => {
        visualActive.value = val;
    }
);

// Запрещаем скролл когда мобильное меню открыто
function toggleBodyScroll(enable) {
    if (enable) {
        document.body.style.overflow = 'auto';
    } else {
        document.body.style.overflow = 'hidden';
    }
}

// Закрываем мобильное меню при ресайзе на десктопный размер
function handleResize() {
    if (window.innerWidth > 768 && mobileMenuOpen.value) {
        mobileMenuOpen.value = false;
        toggleBodyScroll(true);
    }
}

onMounted(() => window.addEventListener("resize", handleResize));
onUnmounted(() => {
    window.removeEventListener("resize", handleResize);
    // Сбрасываем скролл при размонтировании
    document.body.style.overflow = 'auto';
});

function getHref(tab) {
    if (tab.key === "home") return "/";
    if (tab.key === "catalog") return route("users.catalog");
    if (tab.key === "about") return route("about");
    // if (tab.key === "news") return route("news");
    if (tab.key === "contacts") return route("contacts");
}

function toggleMobileMenu() {
    mobileMenuOpen.value = !mobileMenuOpen.value;
    // Задержка вызова toggleBodyScroll до следующего цикла, чтобы mobileMenuOpen.value обновилось
    nextTick(() => {
        toggleBodyScroll(!mobileMenuOpen.value);
    });
}

function closeMobileMenu() {
    if (mobileMenuOpen.value) {
        mobileMenuOpen.value = false;
        toggleBodyScroll(true);
    }
}

function onTabClick(tab) {
    if (props.activePage === tab.key) return;
    visualActive.value = tab.key;

    // Закрываем мобильное меню перед переходом
    if (mobileMenuOpen.value) {
        mobileMenuOpen.value = false;
        toggleBodyScroll(true);
    }

    router.visit(getHref(tab));
}
</script>

<template>
    <div class="pub-nav" :class="{ 'pub-nav--mobile-open': mobileMenuOpen }">
        <!-- Кнопка-бургер (видна только на мобильных) -->
        <button
            class="pub-mobile-toggle"
            @click="toggleMobileMenu"
            aria-label="Открыть меню"
            :aria-expanded="mobileMenuOpen"
        >
            <span class="pub-mobile-toggle__text">{{ __("nav.menu") }}</span>
            <svg
                width="24"
                height="24"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
            >
                <line x1="4" y1="6" x2="20" y2="6" />
                <line x1="4" y1="12" x2="20" y2="12" />
                <line x1="4" y1="18" x2="20" y2="18" />
            </svg>
        </button>

        <!-- Основная навигация -->
        <nav class="pub-tabs" :class="{ 'pub-tabs--open': mobileMenuOpen }">
            <template v-for="(tab, index) in tabs" :key="tab.key">
                <button
                    class="pub-tab"
                    :class="{ 'pub-tab--active': visualActive === tab.key }"
                    @click="onTabClick(tab)"
                >
                    <span class="pub-tab__icon" v-html="tab.icon" />
                    {{ tab.label }}
                </button>
            </template>

            <!-- Разделитель для десктопа -->
            <div v-show="false" class="pub-tabs__divider" />

            <!-- Свитчер языков -->
            <div v-show="false" class="pub-locale-wrap">
                <LocaleSwitcher />
            </div>
        </nav>

        <!-- Оверлей для мобильного меню -->
        <div
            v-if="mobileMenuOpen"
            class="pub-nav__overlay"
            @click="closeMobileMenu"
        />
    </div>
</template>
