<script setup>
import { ref, inject } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import PublicNav from "@/Components/Site/PublicNav.vue";
import AuthModal from "@/Components/Site/AuthModal.vue";

defineProps({
    activePage: { type: String, default: "home" },
});

const page = usePage();
const injectedOpenAuth = inject("openAuth", null);
const showAuthModal = ref(false);
const authTab = ref("login");

function openAuth(tab = "login") {
    if (injectedOpenAuth) {
        injectedOpenAuth(tab);
        return;
    }
    authTab.value = tab;
    showAuthModal.value = true;
}
</script>

<template>
    <header class="site-header">
        <div class="site-header__inner">
            <!-- Логотип слева в нормальном потоке -->
            <component
                :is="activePage === 'home' ? 'span' : Link"
                :href="activePage !== 'home' ? '/' : undefined"
                :view-transition="activePage !== 'home' ? true : undefined"
                class="site-header__logo"
            >
                <img
                    src="/app-logo-v4.webp"
                    alt="Not Alone"
                    width="107"
                    height="72"
                    decoding="sync"
                    fetchpriority="high"
                    class="site-header__logo-img"
                />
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
        v-if="!injectedOpenAuth"
        :show="showAuthModal"
        :initial-tab="authTab"
        @close="showAuthModal = false"
    />
</template>
