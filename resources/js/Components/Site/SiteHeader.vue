<script setup>
import { ref } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import PublicNav from "@/Components/Site/PublicNav.vue";
import AuthModal from "@/Components/Site/AuthModal.vue";

defineProps({
    activePage: { type: String, default: "home" },
});

const page = usePage();
const showAuthModal = ref(false);
const authTab = ref("login");

function openAuth(tab = "login") {
    authTab.value = tab;
    showAuthModal.value = true;
}
</script>

<template>
    <header class="site-header" :class="{ 'site-header--home': activePage === 'home' }">
        <div class="site-header__inner">
            <!-- Логотип слева в нормальном потоке -->
            <component
                :is="activePage === 'home' ? 'span' : Link"
                :href="activePage !== 'home' ? '/' : undefined"
                :view-transition="activePage !== 'home' ? true : undefined"
                class="site-header__logo"
            >
                <img src="/app-logo-v3.webp" alt="Not Alone" class="site-header__logo-img" />
            </component>

            <!-- Навигация по центру -->
            <PublicNav :activePage="activePage" class="site-header__nav" />

            <!-- Кнопки входа/регистрации справа -->
            <div class="site-header__actions">
                <template v-if="page.props.auth?.user">
                    <Link :href="route('profile')" class="hdr-btn hdr-btn--primary">
                        Профиль
                    </Link>
                </template>
                <template v-else>
                    <button type="button" class="hdr-btn hdr-btn--ghost" @click="openAuth('login')">
                        Войти
                    </button>
                    <button type="button" class="hdr-btn hdr-btn--primary" @click="openAuth('register')">
                        Регистрация
                    </button>
                </template>
            </div>
        </div>
    </header>

    <AuthModal
        :show="showAuthModal"
        :initial-tab="authTab"
        @close="showAuthModal = false"
    />
</template>

<style scoped>
.site-header {
    position: sticky;
    top: var(--impersonate-banner-height, 0px);
    z-index: 40;
    width: 100%;
    flex-shrink: 0;
    background: rgba(8, 6, 16, 0.72);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
}

.site-header--home {
    background: rgba(8, 6, 16, 0.45);
    border-bottom-color: rgba(255, 255, 255, 0.04);
}

.site-header__inner {
    max-width: 1680px;
    margin: 0 auto;
    padding: 0.55rem 1.5rem;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
    align-items: center;
    gap: 1rem;
}

.site-header__logo {
    justify-self: start;
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
    text-decoration: none;
    cursor: default;
    transition: opacity 0.15s ease, transform 0.15s ease;
}

a.site-header__logo {
    cursor: pointer;
}

a.site-header__logo:hover {
    opacity: 0.92;
    transform: scale(1.02);
}

.site-header__logo-img {
    height: 52px;
    width: auto;
    display: block;
    object-fit: contain;
    filter: drop-shadow(0 2px 8px rgba(0, 0, 0, 0.35));
}

.site-header--home .site-header__logo-img {
    height: 72px;
}

.site-header__nav {
    justify-self: center;
    display: flex;
    justify-content: center;
}

.site-header__actions {
    justify-self: end;
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-shrink: 0;
}

.hdr-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.48rem 0.95rem;
    border-radius: 9px;
    font-family: "Rubik", sans-serif;
    font-size: 0.86rem;
    font-weight: 500;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.hdr-btn--ghost {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.14);
    color: rgba(255, 255, 255, 0.88);
}

.hdr-btn--ghost:hover {
    background: rgba(255, 255, 255, 0.1);
    border-color: rgba(255, 255, 255, 0.28);
    color: #fff;
}

.hdr-btn--primary {
    background: rgba(255, 178, 239, 0.16);
    border: 1px solid rgba(255, 178, 239, 0.42);
    color: #ffb2ef;
}

.hdr-btn--primary:hover {
    background: rgba(255, 178, 239, 0.26);
    border-color: rgba(255, 178, 239, 0.65);
    color: #fff;
}

@media (max-width: 960px) {
    .site-header__inner {
        padding: 0.55rem 1rem;
        grid-template-columns: auto 1fr auto;
        gap: 0.65rem;
    }

    .site-header__logo-img,
    .site-header--home .site-header__logo-img {
        height: 40px;
    }

    .hdr-btn {
        padding: 0.42rem 0.72rem;
        font-size: 0.8rem;
    }
}

@media (max-width: 640px) {
    .site-header__actions .hdr-btn--ghost {
        display: none;
    }
}
</style>
