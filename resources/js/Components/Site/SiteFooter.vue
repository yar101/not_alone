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
                            <img src="/images/payments/sbp.svg" alt="Система быстрых платежей (СБП)" width="56" height="28" class="payment-pill__img payment-pill__img--sbp" />
                        </span>
                        <span class="payment-pill">
                            <img src="/images/payments/mir.svg" alt="Платёжная система Мир" width="67" height="20" class="payment-pill__img payment-pill__img--mir" />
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
