<script setup>
import SiteHeader from "@/Components/Site/SiteHeader.vue";
import SiteFooter from "@/Components/Site/SiteFooter.vue";
import CookieBanner from "@/Components/Site/CookieBanner.vue";
import ImpersonateBanner from "@/Components/ImpersonateBanner.vue";

defineProps({
    activePage: { type: String, default: "home" },
});
</script>

<template>
    <div class="public-layout">
        <ImpersonateBanner />
        <!-- Единые декоративные фоновые элементы -->
        <div class="fixed inset-0 overflow-hidden pointer-events-none z-0">
            <div class="circle1" />
            <div class="circle2" />
            <div class="circle3" />
        </div>

        <!-- Основная обертка с градиентным фоном -->
        <div class="min-h-screen text-white overflow-x-clip main-gradient relative z-10 flex flex-col">
            <!-- Шапка в нормальном потоке (sticky) -->
            <SiteHeader :activePage="activePage" />

            <!-- Контент -->
            <div class="flex-1 flex flex-col relative w-full">
                <slot />
            </div>

            <SiteFooter />
            <CookieBanner />
        </div>
    </div>
</template>
