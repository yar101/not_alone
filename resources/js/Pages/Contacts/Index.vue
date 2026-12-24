<script setup>
import { Head } from "@inertiajs/vue3";
import LocaleLoader from "@/Components/LocaleLoader.vue";
import PublicLayout from "@/Layouts/PublicLayout.vue";

defineOptions({
    layout: (h, page) => h(PublicLayout, { activePage: "contacts" }, () => page),
});

const contacts = [
    {
        title: "Email поддержки",
        value: "[[TODO_LEGAL: EMAIL_ПОДДЕРЖКИ]]",
        link: "mailto:[[TODO_LEGAL: EMAIL_ПОДДЕРЖКИ]]",
        icon: "M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z",
        color: "#ffb2ef",
    },
    {
        title: "Телефон поддержки ([[TODO_LEGAL: ГРАФИК_ПОДДЕРЖКИ]])",
        value: "[[TODO_LEGAL: ТЕЛЕФОН_ПОДДЕРЖКИ]]",
        link: "tel:[[TODO_LEGAL: ТЕЛЕФОН_ПОДДЕРЖКИ]]",
        icon: "M6.62 10.79a15.05 15.05 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24 11.36 11.36 0 003.56.57 1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1 11.36 11.36 0 00.57 3.56 1 1 0 01-.25 1.01l-2.2 2.22z",
        color: "#9be2ff",
    },
];
</script>

<template>
    <Head>
        <title>Контакты</title>
        <meta
            name="description"
            content="Контакты поддержки, реквизиты оператора ИП, телефон, график работы и адрес для обращений РКН и правообладателей платформы Not Alone (18+)."
        />
    </Head>

    <LocaleLoader />

    <main class="flex-1 flex flex-col items-center justify-center px-6 relative z-10">
        <div class="w-full max-w-[500px] flex flex-col gap-3">
            <a
                v-for="c in contacts"
                :key="c.title"
                :href="c.link"
                class="minimal-link group"
            >
                <div class="minimal-link__icon" :style="{ color: c.color }">
                    <svg viewBox="0 0 24 24" fill="currentColor">
                        <path :d="c.icon" />
                    </svg>
                </div>
                <div class="minimal-link__content">
                    <span class="minimal-link__value">{{ c.value }}</span>
                    <span class="minimal-link__label">{{ c.title }}</span>
                </div>
            </a>
        </div>

        <div class="legal-requisites">
            <h2 class="legal-requisites__title">Реквизиты и юридические обращения</h2>
            <p class="legal-requisites__row"><strong>Оператор:</strong> ИП [[TODO_LEGAL: ФИО_ИП]]</p>
            <p class="legal-requisites__row"><strong>ИНН / ОГРНИП:</strong> [[TODO_LEGAL: ИНН_ИП]] / [[TODO_LEGAL: ОГРНИП]]</p>
            <p class="legal-requisites__row"><strong>Банковские реквизиты:</strong> р/с [[TODO_LEGAL: РАСЧЕТНЫЙ_СЧЕТ_ИП]], [[TODO_LEGAL: НАИМЕНОВАНИЕ_БАНКА_ИП]], БИК [[TODO_LEGAL: БИК_БАНКА_ИП]], к/с [[TODO_LEGAL: КОРР_СЧЕТ_ИП]]</p>
            <p class="legal-requisites__row"><strong>Телефон и график работы:</strong> [[TODO_LEGAL: ТЕЛЕФОН_ПОДДЕРЖКИ]] ([[TODO_LEGAL: ГРАФИК_ПОДДЕРЖКИ]])</p>
            <p class="legal-requisites__row"><strong>Поддержка и апелляции (30 дней):</strong> [[TODO_LEGAL: EMAIL_ПОДДЕРЖКИ]]</p>
            <p class="legal-requisites__row"><strong>Почтовый адрес для претензий:</strong> [[TODO_LEGAL: ПОЧТОВЫЙ_АДРЕС_ДЛЯ_ПРЕТЕНЗИЙ]]</p>
            <p class="legal-requisites__row"><strong>РКН, правообладатели и удаление контента (до 24 ч, ст. 15.1, 15.3, 15.7 № 149-ФЗ):</strong> [[TODO_LEGAL: EMAIL_РКН_И_ПРАВООБЛАДАТЕЛЕЙ]] — подробнее в <a href="/rules" style="color: #ffb2ef; text-decoration: underline;">Правилах площадки</a></p>
            <p class="legal-requisites__row"><strong>Возрастное ограничение:</strong> 18+</p>
        </div>

        <!-- Балансировочный отступ снизу -->
        <div class="h-16"></div>
    </main>
</template>

<style scoped>
.legal-requisites {
    width: 100%;
    max-width: 500px;
    margin-top: 1.5rem;
    padding: 1.1rem 1.5rem;
    border-radius: 12px;
    background: rgba(10, 7, 20, 0.7);
    border: 1px solid rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
}

.legal-requisites__title {
    margin: 0 0 0.65rem;
    font-size: 0.9rem;
    font-weight: 600;
    color: #ffb2ef;
}

.legal-requisites__row {
    margin: 0.3rem 0;
    font-size: 0.82rem;
    line-height: 1.45;
    color: rgba(255, 255, 255, 0.74);
}
.minimal-link {
    display: flex;
    align-items: center;
    gap: 1.25rem;
    padding: 1.1rem 1.5rem;
    background: rgba(10, 7, 20, 0.7);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.14), 0 4px 20px rgba(0, 0, 0, 0.3);
    border-radius: 12px;
    transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
    text-decoration: none;
}

.minimal-link:hover {
    background: rgba(15, 12, 25, 0.85);
    border-color: rgba(255, 178, 239, 0.35);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2), 0 6px 24px rgba(0, 0, 0, 0.4);
    transform: translateX(4px);
}

.minimal-link__icon {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
    opacity: 0.7;
    transition: opacity 0.15s ease;
}

.minimal-link:hover .minimal-link__icon {
    opacity: 1;
}

.minimal-link__icon svg {
    width: 100%;
    height: 100%;
}

.minimal-link__content {
    display: flex;
    flex-direction: column;
}

.minimal-link__value {
    font-size: 1.25rem;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.85);
    line-height: 1.2;
}

.minimal-link__label {
    font-size: 0.72rem;
    color: rgba(255, 255, 255, 0.4);
    text-transform: uppercase;
    margin-top: 0.15rem;
}

@media (max-width: 640px) {
    .minimal-link {
        padding: 1rem 1.25rem;
    }
    .minimal-link__value {
        font-size: 1.1rem;
    }
}
</style>
