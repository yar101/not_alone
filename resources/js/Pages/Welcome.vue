<script setup>
import { ref, computed, onMounted } from "vue";
import { Head, usePage, router } from "@inertiajs/vue3";
import { ElNotification } from "element-plus";
import StartBtn from "@/Components/Site/StartBtn.vue";
import AuthModal from "@/Components/Site/AuthModal.vue";
import { useTranslations } from "@/composables/useTranslations";
import LocaleLoader from "@/Components/LocaleLoader.vue";
import PublicLayout from "@/Layouts/PublicLayout.vue";

defineOptions({
    layout: (h, page) => h(PublicLayout, { activePage: "home" }, () => page),
});

const page = usePage();
const showAuthModal = ref(false);

const { __ } = useTranslations();

onMounted(() => {
    if (page.props.errors?.ban) {
        ElNotification({
            title: "Доступ ограничен",
            message: page.props.errors.ban,
            type: "error",
            duration: 9000,
        });
    }
});

const startBtnLabel = computed(() => {
    return page.props.auth?.user ? __("welcome.enter") : __("welcome.start");
});

const handleStartClick = () => {
    if (page.props.auth?.user) {
        router.visit(route("profile"));
    } else {
        showAuthModal.value = true;
    }
};

const handleLearnMoreClick = () => {
    router.visit(route("about"));
};
</script>

<template>
    <Head>
        <title>Главная</title>
        <meta
            name="description"
            content="Not Alone (18+) — платформа дружеского онлайн-общения, совместного досуга и авторского цифрового контента. Оплата в рублях (₽) через СБП и карты «Мир»."
        />
    </Head>
    <LocaleLoader />
    <!-- Фоновое изображение (Пикачу) с адаптивным позиционированием -->
    <img
        src="/pika.webp"
        alt="pika"
        class="fixed max-w-[800px] md:max-w-[1400px] left-1/2 -translate-x-1/3 max-[756px]:-translate-y-[20%] md:left-[20rem] md:translate-x-0 opacity-20 md:opacity-100 pointer-events-none z-0"
    />

    <!-- Адаптивное изображение звезды -->
    <img
        src="/star.webp"
        alt="star"
        class="fixed w-[200px] sm:w-[350px] md:w-[500px] lg:w-[570px] rotate-[15deg] opacity-[30%] md:opacity-[50%] right-[2%] bottom-[5%] md:right-[5%] md:bottom-[8%] pointer-events-none select-none z-0"
    />

    <!-- Основной контент страницы -->
    <div class="max-w-[1440px] w-full mx-auto flex flex-col justify-between flex-1 relative z-10">
        <main class="flex-1 flex flex-col items-center justify-center py-10 md:pb-[12%] px-6">
            <!-- Главная кнопка (START) -->
            <div class="scale-110 sm:scale-105 md:scale-125 mb-8 md:mb-12">
                <StartBtn
                    :label="startBtnLabel"
                    @click="handleStartClick"
                />
            </div>

            <!-- Кнопка "Узнать подробнее" -->
            <div class="mt-3 md:mt-4 flex flex-col sm:flex-row gap-3 items-center justify-center">
                <button
                    class="learn-more-btn"
                    @click="handleLearnMoreClick"
                >
                    {{ __("welcome.learn_more") }}
                </button>
                <button
                    class="learn-more-btn"
                    @click="router.visit(route('users.search'))"
                >
                    Смотреть каталог
                </button>
            </div>

            <p class="mt-5 text-center text-xs sm:text-sm text-white/70 max-w-xl px-4">
                18+ · Дружеское онлайн-общение и авторский цифровой контент · Оплата в ₽ через СБП и карты «Мир»
            </p>

            <AuthModal
                :show="showAuthModal"
                @close="showAuthModal = false"
            />
        </main>

        <div class="h-8 md:h-16"></div>
    </div>
</template>

<style scoped>
/* Стили кнопок-ссылок */
.link-button {
    background: rgba(20, 20, 20, 0.5);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 3px;
    position: relative;
    overflow: hidden;
    font-family: "Brygada 1918", serif;
    font-weight: 400;
    color: #ffb2ef;
    text-shadow: 0 0 20px rgba(255, 178, 239, 0.25);
    line-height: 0.9;
    letter-spacing: 0.08em;
    font-size: 1.6rem;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.link-left {
    background: linear-gradient(
        90deg,
        rgba(45, 20, 45, 0.35) 0%,
        rgba(20, 20, 20, 0.5) 100%
    );
}

.link-left:hover {
    border-color: rgba(255, 42, 191, 0.35);
    box-shadow:
        inset 2px 0 20px rgba(255, 42, 191, 0.12),
        0 10px 30px rgba(0, 0, 0, 0.3);
}

/* Кнопка "Узнать подробнее" */
.learn-more-btn {
    min-width: 300px;
    width: 100%;
    max-width: 380px;
    padding: 0.9rem 1.8rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    white-space: nowrap;
    background: rgba(20, 20, 20, 0.6);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 10px;
    font-family: "Inter Variable", system-ui, -apple-system, sans-serif;
    font-weight: 700;
    color: rgba(255, 255, 255, 0.95);
    font-size: 1.15rem;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
}

.learn-more-btn:hover {
    background: rgba(20, 20, 20, 0.75);
    border-color: rgba(255, 178, 239, 0.4);
    color: #ffb2ef;
    box-shadow: 0 6px 25px rgba(255, 178, 239, 0.15);
}

.learn-more-btn:active {
    transform: scale(0.98);
}

@media (max-width: 480px) {
    .learn-more-btn {
        min-width: 0;
        width: 100%;
        max-width: none;
        font-size: 1rem;
        padding: 0.8rem 1.2rem;
    }
}

html {
    scroll-behavior: smooth;
}
</style>
