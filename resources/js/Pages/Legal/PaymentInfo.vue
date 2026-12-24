<script setup>
import { Head, Link } from "@inertiajs/vue3";
import PublicLayout from "@/Layouts/PublicLayout.vue";

defineOptions({
    layout: (h, page) => h(PublicLayout, { activePage: "legal" }, () => page),
});
</script>

<template>
    <Head>
        <title>Оплата, оказание услуг и возврат</title>
        <meta
            name="description"
            content="Способы оплаты в рублях (₽) через СБП и карты «Мир», безопасность платежей (TLS, 3-D Secure / Mir Accept, PCI DSS), чеки 54-ФЗ/422-ФЗ и правила возврата средств на платформе Not Alone (18+)."
        />
    </Head>

    <main class="payinfo-page">
        <article class="payinfo-card">
            <div class="payinfo-meta">
                <span class="payinfo-badge">18+</span>
                <span>Только в рублях РФ (₽)</span>
            </div>

            <h1 class="payinfo-title">Оплата, оказание услуг и возврат средств</h1>

            <div class="payinfo-logos">
                <span class="payment-pill">
                    <img src="/images/payments/sbp.svg" alt="Система быстрых платежей (СБП)" class="payment-pill__img payment-pill__img--sbp" />
                </span>
                <span class="payment-pill">
                    <img src="/images/payments/mir.svg" alt="Платёжная система Мир" class="payment-pill__img payment-pill__img--mir" />
                </span>
            </div>

            <section class="payinfo-section">
                <h2>1. Способы оплаты</h2>
                <ul>
                    <li><strong>Система быстрых платежей (СБП)</strong> — основной (приоритетный) способ оплаты.</li>
                    <li><strong>Банковские карты РФ</strong>, включая карты национальной платёжной системы <strong>«Мир»</strong>.</li>
                    <li>Все цены и расчёты ведутся исключительно в <strong>рублях Российской Федерации (₽)</strong>. Комиссия платёжного шлюза для Клиента составляет <strong>0%</strong>.</li>
                    <li>Внутренние виртуальные валюты и клиентские кошельки не используются — оплата производится напрямую за конкретную сделку.</li>
                </ul>
            </section>

            <section class="payinfo-section">
                <h2>2. Безопасность платежей</h2>
                <p>
                    Передача данных осуществляется по защищённому протоколу <strong>TLS/HTTPS</strong>.
                    Обработка платежей выполняется на стороне лицензированного платёжного оператора,
                    сертифицированного по стандарту <strong>PCI DSS</strong>, с поддержкой технологий
                    <strong>3-D Secure / Mir Accept</strong>. Реквизиты банковских карт на серверах
                    Платформы не запрашиваются и не хранятся.
                </p>
            </section>

            <section class="payinfo-section">
                <h2>3. Порядок и сроки оказания услуг</h2>
                <ul>
                    <li><strong>Онлайн-услуги:</strong> выполняются после оплаты Заказа в согласованное сторонами время в рамках чата Заказа. При отсутствии ручного подтверждения Заказ автоматически переходит в статус «Завершён» через <strong>72 часа с момента оплаты</strong>, после чего действует <strong>60-минутное окно спора</strong>.</li>
                    <li><strong>Цифровые контент-паки:</strong> доступ для личного некоммерческого просмотра открывается в Личном кабинете сразу после подтверждения оплаты платёжным оператором.</li>
                    <li><strong>Пробные услуги (0 ₽):</strong> доступны не более 1 раза на пару «Клиент — Исполнитель» и не более 3 раз за скользящие 7 дней на всей Платформе.</li>
                </ul>
            </section>

            <section class="payinfo-section">
                <h2>4. Фискальные чеки (54-ФЗ и 422-ФЗ)</h2>
                <p>
                    По каждой оплате покупателю направляется электронный кассовый чек <strong>54-ФЗ</strong>
                    на указанную при регистрации электронную почту (а также формируется чек самозанятого
                    исполнителя по <strong>422-ФЗ</strong> при закрытии сделки).
                </p>
            </section>

            <section class="payinfo-section">
                <h2>5. Возврат денежных средств</h2>
                <ul>
                    <li>При отмене оплаченного Заказа исполнителем либо удовлетворении спора до закрытия сделки возвращается <strong>100% фактически уплаченной суммы</strong> (комиссия возврата — <strong>0%</strong>).</li>
                    <li><strong>Возврат переведённых средств производится строго на ту же банковскую карту или счёт СБП</strong>, с которых производилась оплата.</li>
                    <li>Срок подачи распоряжения на возврат — не позднее <strong>3 рабочих дней</strong> (для требований потребителей по Закону РФ № 2300-1 — не позднее <strong>10 календарных дней</strong>). Фактический срок зачисления зависит от банка-эмитента и НСПК.</li>
                    <li>По цифровым контент-пакам возврат после открытия доступа возможен при технической вине Платформы, явном несоответствии содержимого описанию или нарушении закона/авторских прав.</li>
                </ul>
            </section>

            <div class="payinfo-links">
                <Link href="/catalog" class="payinfo-link">Перейти в каталог</Link>
                <Link href="/tariffs" class="payinfo-link">Тарифы и выплаты</Link>
                <Link href="/terms" class="payinfo-link">Публичная оферта</Link>
                <Link href="/contacts" class="payinfo-link">Контакты и реквизиты</Link>
            </div>
        </article>
    </main>
</template>

<style scoped>
.payinfo-page {
    flex: 1;
    width: 100%;
    padding: 5.5rem 1.25rem 3.5rem;
}

.payinfo-card {
    max-width: 880px;
    margin: 0 auto;
    padding: 2rem;
    border-radius: 16px;
    background: rgba(10, 7, 20, 0.78);
    border: 1px solid rgba(255, 255, 255, 0.08);
    backdrop-filter: blur(24px);
    box-shadow: 0 12px 36px rgba(0, 0, 0, 0.35);
}

.payinfo-meta {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1rem;
    font-size: 0.82rem;
    color: rgba(255, 255, 255, 0.6);
}

.payinfo-badge {
    padding: 0.15rem 0.5rem;
    border-radius: 6px;
    background: rgba(255, 92, 168, 0.18);
    border: 1px solid rgba(255, 92, 168, 0.4);
    color: #ffb2ef;
    font-weight: 700;
}

.payinfo-title {
    margin: 0 0 1.25rem;
    font-size: 1.7rem;
    color: #fff;
}

.payinfo-logos {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.85rem;
    margin-bottom: 1.5rem;
}

.payment-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #ffffff;
    border-radius: 10px;
    padding: 8px 14px;
    height: 46px;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.28);
}

.payment-pill__img {
    display: block;
    width: auto;
}

.payment-pill__img--sbp {
    height: 32px;
}

.payment-pill__img--mir {
    height: 22px;
}

.payinfo-section {
    margin-bottom: 1.5rem;
}

.payinfo-section h2 {
    margin: 0 0 0.6rem;
    font-size: 1.15rem;
    color: #ffb2ef;
}

.payinfo-section p,
.payinfo-section li {
    font-size: 0.94rem;
    line-height: 1.65;
    color: rgba(255, 255, 255, 0.82);
}

.payinfo-section ul {
    margin: 0;
    padding-left: 1.35rem;
}

.payinfo-links {
    margin-top: 2rem;
    padding-top: 1rem;
    border-top: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    flex-wrap: wrap;
    gap: 0.85rem 1.25rem;
}

.payinfo-link {
    font-size: 0.88rem;
    color: #ffb2ef;
    text-decoration: underline;
    text-underline-offset: 2px;
}

@media (max-width: 640px) {
    .payinfo-card {
        padding: 1.25rem;
    }
}
</style>
