<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

defineProps({
    idolName: String,
    isPayoutReady: Boolean,
    rating: Number,
});

const sections = [
    {
        id: 'start',
        title: '1. Старт и самозанятость (НПД, 422-ФЗ)',
        items: [
            'Для приёма оплат и вывода средств привяжите действующий ИНН плательщика НПД, номер телефона и банк СБП в разделе «Онбординг айдола».',
            'Подпишите агентскую оферту и согласие на обработку ПДн (ПЭП по 63-ФЗ — одноразовый код на электронную почту).',
            'Следите за годовым лимитом дохода самозанятого 2 400 000 ₽: годовая сводка (CSV и PDF) всегда доступна в разделе «Финансы».',
        ],
    },
    {
        id: 'payouts',
        title: '2. Выплаты по СБП и порог 2 300 ₽',
        items: [
            'Все начисления ведутся в рублях РФ (₽). Вывод производится еженедельно по понедельникам (06:00 UTC) от 2 300 ₽ через СБП.',
            'Комиссия платформы на вывод по СБП составляет 0% — банковские расходы покрывает площадка.',
            'При утрате статуса НПД или превышении лимита 2,4 млн ₽ новые платные заказы и выплаты приостанавливаются до восстановления статуса в ФНС.',
        ],
    },
    {
        id: 'rating',
        title: '3. Рейтинг (0–100) и лимиты цен',
        items: [
            'Успешные заказы и хорошие отзывы повышают рейтинг, возвраты по спорам и страйки — снижают.',
            'При рейтинге ниже 30 действуют пониженные лимиты максимальной цены услуг и контент-паков.',
            'Для защиты от мошенничества (115-ФЗ) действуют лимиты на количество паков в одной покупке (до 10 шт.) и максимальную сумму заказа/корзины (50 000 ₽).',
        ],
    },
    {
        id: 'moderation',
        title: '4. Модерация профиля, услуг и контент-паков',
        items: [
            'Новые изменения полей «О себе», аудиовизитки и аватарок проходят проверку модераторов. Предыдущая одобренная версия остаётся видимой до одобрения новой.',
            'В истории аватарок можно хранить до 10 снимков, переключаться между одобренными и удалять ненужные.',
            'Строго соблюдайте правила площадки: запрещены ссылки в публичном описании профиля, незаконный контент и обход безопасной сделки.',
        ],
    },
    {
        id: 'orders',
        title: '5. Заказы, пробный заказ, удержание 60 мин и Телемост',
        items: [
            'Каждый клиент может оформить 1 бесплатный пробный заказ (0 ₽) на айдола, чтобы познакомиться с форматом.',
            'Для созвона внутри оплаченного заказа используйте кнопку «Встреча в Телемост» — ссылка отправляется удобной карточкой прямо в чат.',
            'После подтверждения выполнения действует 60-минутное окно удержания на случай открытия спора. После его завершения средства становятся доступны к выводу.',
        ],
    },
    {
        id: 'safety',
        title: '6. Споры, страйки, блокировки и апелляции',
        items: [
            '3 активных страйка автоматически приводят к блокировке аккаунта.',
            'При блокировке на почту направляется уведомление с причиной, статусом средств и персональной ссылкой на апелляцию (срок подачи — 30 дней, разбор — до 10 рабочих дней).',
            'При отмене блокировки аккаунт восстанавливается, а запись из закрытого Реестра заблокированных удаляется.',
        ],
    },
];
</script>

<template>
    <Head title="Супергид айдола — Not Alone" />

    <AppLayout>
        <div class="guide-page">
            <div class="guide-wrap">
                <header class="guide-hero">
                    <span class="guide-badge">Только для айдолов</span>
                    <h1 class="guide-title">Супергид айдола</h1>
                    <p class="guide-sub">
                        Привет, <strong>{{ idolName }}</strong>! Здесь собраны практические правила работы на Not Alone: НПД, выплаты СБП, лимиты, модерация и безопасные сделки.
                    </p>
                    <div class="guide-status">
                        <span class="guide-pill">Рейтинг: <strong>{{ rating }}</strong> / 100</span>
                        <span class="guide-pill" :class="isPayoutReady ? 'is-ok' : 'is-warn'">
                            {{ isPayoutReady ? 'Выплаты СБП настроены' : 'Завершите онбординг НПД / СБП' }}
                        </span>
                    </div>
                    <div class="guide-actions">
                        <Link :href="route('profile.idol_onboarding')" class="guide-btn guide-btn--primary">Онбординг НПД / СБП</Link>
                        <Link :href="route('wallet.show')" class="guide-btn">Финансы и сводка</Link>
                        <Link href="/help" class="guide-btn">Справка</Link>
                    </div>
                </header>

                <nav class="guide-toc" aria-label="Содержание супергида">
                    <a v-for="s in sections" :key="s.id" :href="`#${s.id}`" class="guide-toc__link">{{ s.title }}</a>
                </nav>

                <div class="guide-sections">
                    <section v-for="s in sections" :id="s.id" :key="s.id" class="guide-card">
                        <h2 class="guide-card__title">{{ s.title }}</h2>
                        <ul class="guide-list">
                            <li v-for="(item, idx) in s.items" :key="idx">{{ item }}</li>
                        </ul>
                    </section>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.guide-page { padding: 2rem 1.25rem 4rem; color: #f4f4f5; }
.guide-wrap { max-width: 960px; margin: 0 auto; display: flex; flex-direction: column; gap: 1.5rem; }
.guide-hero {
    padding: 1.75rem; border-radius: 16px; border: 1px solid rgba(255,178,239,0.25);
    background: linear-gradient(135deg, rgba(255,178,239,0.08), rgba(56,189,248,0.05));
    display: flex; flex-direction: column; gap: 0.75rem;
}
.guide-badge { align-self: flex-start; padding: 0.25rem 0.65rem; border-radius: 999px; font-size: 0.72rem; font-weight: 600; background: rgba(255,178,239,0.2); color: #ffd6f6; }
.guide-title { margin: 0; font-size: clamp(1.6rem, 3vw, 2.2rem); font-weight: 700; }
.guide-sub { margin: 0; color: rgba(255,255,255,0.75); font-size: 0.94rem; line-height: 1.5; }
.guide-status { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.guide-pill { padding: 0.3rem 0.7rem; border-radius: 8px; font-size: 0.78rem; background: rgba(255,255,255,0.07); }
.guide-pill.is-ok { background: rgba(16,185,129,0.18); color: #a7f3d0; }
.guide-pill.is-warn { background: rgba(245,158,11,0.18); color: #fde68a; }
.guide-actions { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.25rem; }
.guide-btn { padding: 0.55rem 1rem; border-radius: 8px; border: 1px solid rgba(255,255,255,0.18); color: #fff; font-size: 0.84rem; text-decoration: none; }
.guide-btn--primary { background: #ffb2ef; color: #16091a; border-color: transparent; font-weight: 600; }
.guide-toc { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.guide-toc__link { padding: 0.45rem 0.8rem; border-radius: 8px; border: 1px solid rgba(255,255,255,0.12); background: rgba(255,255,255,0.03); color: rgba(255,255,255,0.82); font-size: 0.8rem; text-decoration: none; }
.guide-toc__link:hover { border-color: #ffb2ef; color: #fff; }
.guide-sections { display: flex; flex-direction: column; gap: 1rem; }
.guide-card { padding: 1.35rem 1.5rem; border-radius: 14px; border: 1px solid rgba(255,255,255,0.1); background: rgba(255,255,255,0.03); }
.guide-card__title { margin: 0 0 0.75rem; font-size: 1.05rem; font-weight: 600; color: #ffd6f6; }
.guide-list { margin: 0; padding-left: 1.2rem; display: flex; flex-direction: column; gap: 0.45rem; font-size: 0.9rem; line-height: 1.55; color: rgba(255,255,255,0.82); }
</style>
