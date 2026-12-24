<script setup>
import { ref, onMounted, onUnmounted } from "vue";
import { Link } from "@inertiajs/vue3";

const STORAGE_KEY = "na_cookie_consent_v1";
const visible = ref(false);

function reopen() {
    visible.value = true;
}

onMounted(() => {
    try {
        visible.value = !window.localStorage.getItem(STORAGE_KEY);
    } catch {
        visible.value = false;
    }
    window.addEventListener("na:open-cookie-banner", reopen);
});

onUnmounted(() => {
    window.removeEventListener("na:open-cookie-banner", reopen);
});

function choose(value) {
    try {
        window.localStorage.setItem(STORAGE_KEY, value);
        window.dispatchEvent(new CustomEvent("na:cookie-consent", { detail: { value } }));
    } catch {
        // ignore storage restrictions
    }
    visible.value = false;
}
</script>

<template>
    <div v-if="visible" class="cookie-banner" role="region" aria-label="Уведомление о cookie">
        <p class="cookie-banner__text">
            Мы используем обязательные технические файлы куки (cookie) для работы сайта, авторизации
            и безопасности, а также — с вашего согласия — российские сервисы веб-аналитики для
            улучшения сервиса. Зарубежные трекеры не используются. Подробнее — в
            <Link href="/privacy" class="cookie-banner__link">Политике обработки ПДн</Link>.
        </p>
        <div class="cookie-banner__actions">
            <button type="button" class="cookie-btn cookie-btn--ghost" @click="choose('necessary')">
                Только необходимые
            </button>
            <button type="button" class="cookie-btn cookie-btn--primary" @click="choose('all')">
                Принять
            </button>
        </div>
    </div>
</template>

<style scoped>
.cookie-banner {
    position: fixed;
    left: 1rem;
    right: 1rem;
    bottom: 1rem;
    z-index: 950;
    max-width: 780px;
    margin: 0 auto;
    padding: 0.9rem 1.15rem;
    border-radius: 14px;
    background: rgba(14, 10, 26, 0.94);
    border: 1px solid rgba(255, 178, 239, 0.25);
    backdrop-filter: blur(18px);
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.45);
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.85rem;
}

.cookie-banner__text {
    margin: 0;
    flex: 1 1 360px;
    font-size: 0.8rem;
    line-height: 1.45;
    color: rgba(255, 255, 255, 0.8);
}

.cookie-banner__link {
    color: #ffb2ef;
    text-decoration: underline;
    text-underline-offset: 2px;
}

.cookie-banner__actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-shrink: 0;
}

.cookie-btn {
    border-radius: 8px;
    padding: 0.45rem 0.85rem;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    transition: opacity 0.15s ease, background-color 0.15s ease;
}

.cookie-btn--ghost {
    background: transparent;
    border: 1px solid rgba(255, 255, 255, 0.2);
    color: rgba(255, 255, 255, 0.78);
}

.cookie-btn--primary {
    background: linear-gradient(135deg, #ff79d8, #c084fc);
    border: none;
    color: #12081f;
}

.cookie-btn:hover {
    opacity: 0.9;
}
</style>
