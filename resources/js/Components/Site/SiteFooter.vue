<script setup>
import { Link } from "@inertiajs/vue3";

const links = [
    { label: "Каталог", href: "/search" },
    { label: "Оплата и возврат", href: "/payment-info" },
    { label: "Оферта и ПС", href: "/terms" },
    { label: "Агентский договор", href: "/agent-offer" },
    { label: "Тарифы и выплаты", href: "/tariffs" },
    { label: "Соглашение ПЭП", href: "/pep-agreement" },
    { label: "Политика ПДн", href: "/privacy" },
    { label: "Правила площадки", href: "/rules" },
    { label: "Контакты", href: "/contacts" },
];

function openCookieSettings() {
    if (typeof window !== "undefined") {
        window.dispatchEvent(new CustomEvent("na:open-cookie-banner"));
    }
}
</script>

<template>
    <footer class="site-footer">
        <div class="site-footer__inner">
            <div class="site-footer__links">
                <Link
                    v-for="item in links"
                    :key="item.href"
                    :href="item.href"
                    class="site-footer__link"
                >
                    {{ item.label }}
                </Link>
                <button
                    type="button"
                    class="site-footer__link site-footer__btn"
                    @click="openCookieSettings"
                >
                    Настройки cookie
                </button>
            </div>

            <div class="site-footer__payments">
                <div class="site-footer__logos">
                    <img src="/images/payments/sbp.svg" alt="СБП" width="88" height="32" class="site-footer__pay-logo" />
                    <img src="/images/payments/mir.svg" alt="Мир" width="88" height="32" class="site-footer__pay-logo" />
                </div>
                <span class="site-footer__security">
                    Оплата в рублях (₽). Безопасность платежей: TLS, 3-D Secure / Mir Accept, PCI DSS.
                </span>
            </div>

            <div class="site-footer__meta">
                <span class="site-footer__age" aria-label="Возрастное ограничение 18 плюс">18+</span>
                <span>
                    ИП [[TODO_LEGAL: ФИО_ИП]] · ИНН [[TODO_LEGAL: ИНН_ИП]] · ОГРНИП [[TODO_LEGAL: ОГРНИП]]
                </span>
                <span>
                    Тел.: [[TODO_LEGAL: ТЕЛЕФОН_ПОДДЕРЖКИ]]
                </span>
                <span>
                    Адрес для претензий: [[TODO_LEGAL: ПОЧТОВЫЙ_АДРЕС_ДЛЯ_ПРЕТЕНЗИЙ]]
                </span>
                <span>
                    РКН и правообладатели: [[TODO_LEGAL: EMAIL_РКН_И_ПРАВООБЛАДАТЕЛЕЙ]]
                </span>
            </div>
        </div>
    </footer>
</template>

<style scoped>
.site-footer {
    position: relative;
    z-index: 10;
    width: 100%;
    margin-top: auto;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    background: rgba(8, 6, 16, 0.72);
    backdrop-filter: blur(16px);
    padding: 1.15rem 1.5rem;
}

.site-footer__inner {
    max-width: 1200px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.site-footer__links {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.6rem 1.25rem;
}

.site-footer__link {
    font-size: 0.8rem;
    color: rgba(255, 255, 255, 0.65);
    text-decoration: none;
    transition: color 0.15s ease;
}

.site-footer__link:hover {
    color: #ffb2ef;
}

.site-footer__btn {
    background: none;
    border: none;
    padding: 0;
    cursor: pointer;
    font-family: inherit;
}

.site-footer__payments {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem 1rem;
}

.site-footer__logos {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.site-footer__pay-logo {
    display: block;
    height: 26px;
    width: auto;
}

.site-footer__security {
    font-size: 0.74rem;
    color: rgba(255, 255, 255, 0.52);
}

.site-footer__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.45rem 1rem;
    font-size: 0.74rem;
    color: rgba(255, 255, 255, 0.42);
    line-height: 1.45;
}

.site-footer__age {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.08rem 0.42rem;
    border-radius: 5px;
    border: 1px solid rgba(255, 178, 239, 0.45);
    color: #ffb2ef;
    font-weight: 700;
    font-size: 0.72rem;
}
</style>
