<script setup>
import { Link } from "@inertiajs/vue3";

function openCookieSettings() {
    if (typeof window !== "undefined") {
        window.dispatchEvent(new CustomEvent("na:open-cookie-banner"));
    }
}
</script>

<template>
    <footer class="site-footer">
        <div class="site-footer__inner">
            <div class="site-footer__grid">
                <!-- Колонка 1: Платформа -->
                <div class="site-footer__col">
                    <div class="site-footer__brand-row">
                        <span class="site-footer__brand">Not Alone</span>
                        <span class="site-footer__age" aria-label="Возрастное ограничение 18 плюс">18+</span>
                    </div>
                    <p class="site-footer__desc">
                        Платформа дружеского онлайн-общения, совместного досуга и авторского цифрового контента. Все расчёты ведутся в рублях РФ (₽).
                    </p>
                    <nav class="site-footer__nav" aria-label="Навигация по платформе">
                        <Link href="/catalog" class="site-footer__link">Каталог</Link>
                        <Link href="/help" class="site-footer__link">Справка</Link>
                        <Link href="/about" class="site-footer__link">О нас</Link>
                        <Link href="/contacts" class="site-footer__link">Контакты</Link>
                    </nav>
                </div>

                <!-- Колонка 2: Документы -->
                <div class="site-footer__col">
                    <h3 class="site-footer__heading">Документы</h3>
                    <nav class="site-footer__nav" aria-label="Юридические документы">
                        <Link href="/payment-info" class="site-footer__link">Оплата и возврат</Link>
                        <Link href="/terms" class="site-footer__link">Оферта и пользовательское соглашение</Link>
                        <Link href="/agent-offer" class="site-footer__link">Агентский договор (НПД)</Link>
                        <Link href="/tariffs" class="site-footer__link">Тарифы и выплаты</Link>
                        <Link href="/pep-agreement" class="site-footer__link">Соглашение ПЭП</Link>
                    </nav>
                </div>

                <!-- Колонка 3: Конфиденциальность -->
                <div class="site-footer__col">
                    <h3 class="site-footer__heading">Конфиденциальность</h3>
                    <nav class="site-footer__nav" aria-label="Персональные данные и правила">
                        <Link href="/privacy" class="site-footer__link">Политика обработки ПДн</Link>
                        <Link href="/rules" class="site-footer__link">Правила площадки и арбитража</Link>
                        <Link href="/consents/pd" class="site-footer__link">Согласие на обработку ПДн</Link>
                        <Link href="/consents/pd-spread" class="site-footer__link">Согласие на распространение ПДн</Link>
                        <button
                            type="button"
                            class="site-footer__link site-footer__btn"
                            @click="openCookieSettings"
                        >
                            Настройки cookie
                        </button>
                    </nav>
                </div>

                <!-- Колонка 4: Оплата и безопасность -->
                <div class="site-footer__col">
                    <h3 class="site-footer__heading">Оплата и безопасность</h3>
                    <div class="site-footer__logos">
                        <span class="payment-pill">
                            <img src="/images/payments/sbp.svg" alt="Система быстрых платежей (СБП)" class="payment-pill__img payment-pill__img--sbp" />
                        </span>
                        <span class="payment-pill">
                            <img src="/images/payments/mir.svg" alt="Платёжная система Мир" class="payment-pill__img payment-pill__img--mir" />
                        </span>
                    </div>
                    <p class="site-footer__security">
                        Оплата в рублях (₽) через СБП и карты «Мир». Защита операций: TLS, 3-D Secure / Mir Accept, PCI DSS. Чеки 54-ФЗ и 422-ФЗ.
                    </p>
                </div>
            </div>

            <div class="site-footer__bottom">
                <div class="site-footer__requisites">
                    <span>ИП [[TODO_LEGAL: ФИО_ИП]]</span>
                    <span>ИНН [[TODO_LEGAL: ИНН_ИП]]</span>
                    <span>ОГРНИП [[TODO_LEGAL: ОГРНИП]]</span>
                    <span>Тел.: [[TODO_LEGAL: ТЕЛЕФОН_ПОДДЕРЖКИ]]</span>
                </div>
                <div class="site-footer__requisites">
                    <span>Адрес для претензий: [[TODO_LEGAL: ПОЧТОВЫЙ_АДРЕС_ДЛЯ_ПРЕТЕНЗИЙ]]</span>
                    <span>РКН и правообладатели: [[TODO_LEGAL: EMAIL_РКН_И_ПРАВООБЛАДАТЕЛЕЙ]]</span>
                </div>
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
    background: linear-gradient(180deg, rgba(10, 7, 20, 0.82) 0%, rgba(6, 4, 13, 0.94) 100%);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    padding: 2.5rem 1.5rem 1.75rem;
}

.site-footer__inner {
    max-width: 1680px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    gap: 2rem;
}

.site-footer__grid {
    display: grid;
    grid-template-columns: minmax(220px, 1.25fr) repeat(2, minmax(180px, 1fr)) minmax(230px, 1.15fr);
    gap: 2rem 2.25rem;
    align-items: start;
}

.site-footer__col {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    min-width: 0;
}

.site-footer__brand-row {
    display: flex;
    align-items: center;
    gap: 0.6rem;
}

.site-footer__brand {
    font-size: 1.08rem;
    font-weight: 700;
    color: #fff;
    letter-spacing: 0.01em;
}

.site-footer__age {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0.1rem 0.45rem;
    border-radius: 6px;
    border: 1px solid rgba(255, 178, 239, 0.45);
    background: rgba(255, 178, 239, 0.08);
    color: #ffb2ef;
    font-weight: 700;
    font-size: 0.72rem;
    line-height: 1.2;
}

.site-footer__desc {
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.55;
    color: rgba(255, 255, 255, 0.56);
    max-width: 320px;
}

.site-footer__heading {
    margin: 0;
    font-size: 0.78rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: rgba(255, 255, 255, 0.88);
}

.site-footer__nav {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.48rem;
}

.site-footer__link {
    font-size: 0.84rem;
    line-height: 1.35;
    color: rgba(255, 255, 255, 0.62);
    text-decoration: none;
    transition: color 0.15s ease;
    text-align: left;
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

.site-footer__logos {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.65rem;
}

.payment-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #ffffff;
    border-radius: 9px;
    padding: 6px 12px;
    height: 40px;
    box-shadow: 0 3px 12px rgba(0, 0, 0, 0.28);
}

.payment-pill__img {
    display: block;
    width: auto;
}

.payment-pill__img--sbp {
    height: 28px;
}

.payment-pill__img--mir {
    height: 20px;
}

.site-footer__security {
    margin: 0;
    font-size: 0.8rem;
    line-height: 1.5;
    color: rgba(255, 255, 255, 0.56);
}

.site-footer__bottom {
    padding-top: 1.25rem;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    flex-direction: column;
    gap: 0.4rem;
}

.site-footer__requisites {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem 1.25rem;
    font-size: 0.76rem;
    line-height: 1.5;
    color: rgba(255, 255, 255, 0.46);
}

@media (max-width: 1100px) {
    .site-footer__grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.75rem 2rem;
    }
}

@media (max-width: 600px) {
    .site-footer {
        padding: 2rem 1.15rem 1.5rem;
    }

    .site-footer__grid {
        grid-template-columns: 1fr;
        gap: 1.5rem;
    }

    .site-footer__requisites {
        flex-direction: column;
        align-items: flex-start;
        gap: 0.25rem;
    }
}
</style>
