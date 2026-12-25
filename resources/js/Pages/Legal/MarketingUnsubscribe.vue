<script setup>
import { Head, Link, useForm } from "@inertiajs/vue3";
import PublicLayout from "@/Layouts/PublicLayout.vue";

defineOptions({
    layout: (h, page) => h(PublicLayout, { activePage: "legal" }, () => page),
});

const props = defineProps({
    alreadyUnsubscribed: { type: Boolean, default: false },
    justUnsubscribed: { type: Boolean, default: false },
    unsubscribedAt: { type: String, default: null },
    unsubscribeAction: { type: String, required: true },
});

const form = useForm({});

function submit() {
    form.post(props.unsubscribeAction, { preserveScroll: true });
}
</script>

<template>
    <Head title="Отписка от рекламных рассылок" />

    <main class="unsub-page">
        <section class="unsub-card">
            <h1 class="unsub-title">Отписка от рекламных рассылок</h1>

            <template v-if="alreadyUnsubscribed || justUnsubscribed">
                <p class="unsub-text">
                    Вы отписаны от рекламных и информационных рассылок.
                    Сервисные уведомления (чеки, статусы заказов, коды ПЭП) продолжают поступать в рамках исполнения договоров.
                </p>
                <p v-if="unsubscribedAt" class="unsub-meta">Дата отписки: {{ unsubscribedAt }}</p>
            </template>

            <template v-else>
                <p class="unsub-text">
                    Нажмите кнопку ниже, чтобы отозвать согласие на получение рекламных и информационных рассылок (ч. 1 ст. 18 № 38-ФЗ).
                </p>
                <button type="button" class="unsub-btn" :disabled="form.processing" @click="submit">
                    {{ form.processing ? "Обработка..." : "Отписаться от рассылок" }}
                </button>
            </template>

            <div class="unsub-links">
                <Link href="/consents/marketing" class="unsub-link">Согласие на рассылки</Link>
                <Link href="/privacy" class="unsub-link">Политика ПДн</Link>
            </div>
        </section>
    </main>
</template>

<style scoped>
.unsub-page {
    flex: 1;
    width: 100%;
    padding: 2.5rem 1.25rem 4rem;
    display: flex;
    justify-content: center;
    align-items: flex-start;
}

.unsub-card {
    max-width: 520px;
    width: 100%;
    padding: 2rem;
    border-radius: 16px;
    background: rgba(10, 7, 20, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(20px);
}

.unsub-title {
    margin: 0 0 1rem;
    font-size: 1.4rem;
    color: #fff;
}

.unsub-text {
    margin: 0 0 1.25rem;
    font-size: 0.94rem;
    line-height: 1.6;
    color: rgba(255, 255, 255, 0.82);
}

.unsub-meta {
    margin: 0 0 1.25rem;
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.5);
}

.unsub-btn {
    padding: 0.7rem 1.4rem;
    border-radius: 10px;
    border: none;
    background: linear-gradient(135deg, #ff79d8, #c084fc);
    color: #12081f;
    font-weight: 600;
    cursor: pointer;
}

.unsub-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.unsub-links {
    margin-top: 1.5rem;
    padding-top: 1rem;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    gap: 1rem;
    font-size: 0.84rem;
}

.unsub-link {
    color: #ffb2ef;
    text-decoration: underline;
    text-underline-offset: 2px;
}
</style>
