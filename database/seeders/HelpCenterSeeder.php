<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Database\Seeder;

class HelpCenterSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'title' => ['ru' => 'Начало работы', 'en' => 'Getting Started'],
                'articles' => [
                    [
                        'title' => ['ru' => 'Как устроена платформа Not Alone?', 'en' => 'How does Not Alone work?'],
                        'content' => [
                            'ru' => '<p>Not Alone — веб-платформа (18+) для дружеского онлайн-общения, совместного досуга и покупки авторских контент-паков. Работает прямо в браузере и как PWA без установки из магазинов приложений.</p>',
                            'en' => '<p>Not Alone is an 18+ web platform (PWA-ready) for friendly online sessions, shared activities and digital content packs.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Зачем нужно подтверждение электронной почты кодом?', 'en' => 'Why is email OTP verification required?'],
                        'content' => [
                            'ru' => '<p>После регистрации мы отправляем 6-значный одноразовый код на вашу почту. Подтверждение защищает аккаунт и требуется для доступа к заказам, чатам и настройкам. Неподтверждённые аккаунты автоматически удаляются через 24 часа.</p>',
                            'en' => '<p>After registration we send a 6-digit OTP code to verify your account. Unverified accounts are pruned after 24 hours.</p>',
                        ],
                    ],
                ],
            ],
            [
                'title' => ['ru' => 'Оплата, возвраты и безопасность сделок', 'en' => 'Payments & Refunds'],
                'articles' => [
                    [
                        'title' => ['ru' => 'Как происходит оплата заказов и контент-паков?', 'en' => 'How do I pay for orders and content packs?'],
                        'content' => [
                            'ru' => '<p>Все расчёты ведутся напрямую в рублях РФ (₽) через Систему быстрых платежей (СБП — способ по умолчанию) и банковские карты РФ, включая «Мир». Внутренний кошелёк клиента и подписки не используются. Покупатель получает электронный чек по 54-ФЗ.</p>',
                            'en' => '<p>All payments are processed directly in Russian rubles (RUB) via SBP (default) and Russian bank cards including Mir. No subscriptions or client wallet are used.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Что такое бесплатный пробный заказ?', 'en' => 'What is a free trial order?'],
                        'content' => [
                            'ru' => '<p>У каждого айдола можно оформить 1 ознакомительный заказ за 0 ₽ (с антифрод-лимитом на количество пробных заказов в неделю), чтобы познакомиться с форматом общения до оплаты.</p>',
                            'en' => '<p>You can place 1 free trial order (0 RUB) per idol to get acquainted before paying.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Как устроены возвраты и окно споров (60 минут)?', 'en' => 'How do refunds and the 60-minute dispute window work?'],
                        'content' => [
                            'ru' => '<p>После подтверждения выполнения заказа действует 60-минутное окно на открытие спора. При отмене оплаченного заказа айдолом или удовлетворении спора возврат отправляется напрямую на исходный способ оплаты (карта или счёт СБП). Комиссия платформы за возврат составляет 0%.</p>',
                            'en' => '<p>After completion confirmation, a 60-minute dispute window applies. Refunds go directly back to the original payment method with 0% refund fee.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Какие действуют лимиты на покупку?', 'en' => 'What are the purchase limits?'],
                        'content' => [
                            'ru' => '<p>В целях соблюдения антифрод-требований (115-ФЗ) действуют ограничения на количество контент-паков в одной корзине (только от одного айдола) и на максимальную сумму заказа/корзины.</p>',
                            'en' => '<p>Anti-fraud limits apply to the number of content packs per checkout and maximum order/cart total.</p>',
                        ],
                    ],
                ],
            ],
            [
                'title' => ['ru' => 'Для айдолов (422-ФЗ, СБП, модерация)', 'en' => 'For Idols'],
                'articles' => [
                    [
                        'title' => ['ru' => 'Кто может получать выплаты с платформы?', 'en' => 'Who can receive payouts?'],
                        'content' => [
                            'ru' => '<p>Вывод средств доступен исключительно самозанятым гражданам РФ (плательщикам НПД по 422-ФЗ) с подтверждённым ИНН, привязанным телефоном/банком СБП и подписанной ПЭП агентской офертой. Комиссия платформы на вывод по СБП — 0%, минимальный порог еженедельной выплаты — 2 300 ₽.</p>',
                            'en' => '<p>Payouts are available to registered Russian self-employed (NPD, 422-FZ) idols via SBP starting from 2,300 RUB with 0% withdrawal fee.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Где посмотреть годовую сводку выплат для контроля лимита НПД?', 'en' => 'Where can I get my annual payout summary?'],
                        'content' => [
                            'ru' => '<p>В разделе «Финансы» доступна годовая сводка начислений и выплат с выгрузкой в CSV и PDF. Кроме того, до 1 марта каждого года платформа направляет уведомление со сводкой за прошлый календарный год.</p>',
                            'en' => '<p>In the Finances section you can download your annual payout summary as CSV or PDF.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Как проходит модерация профиля, услуг и контент-паков?', 'en' => 'How does moderation work?'],
                        'content' => [
                            'ru' => '<p>Изменения полей «О себе», аудиовизитки и аватарок, а также услуги и контент-паки проходят проверку модераторов. При редактировании ранее одобренных данных текущая версия остаётся видимой в профиле до одобрения новой.</p>',
                            'en' => '<p>Changes to bio, voice intro, avatars, services and content packs are reviewed by moderators. Approved values remain visible until updates are approved.</p>',
                        ],
                    ],
                ],
            ],
            [
                'title' => ['ru' => 'Конфиденциальность и правила', 'en' => 'Privacy & Rules'],
                'articles' => [
                    [
                        'title' => ['ru' => 'Как защищаются персональные данные (152-ФЗ)?', 'en' => 'How is personal data protected?'],
                        'content' => [
                            'ru' => '<p>Обработка и хранение персональных данных осуществляются на серверах в Российской Федерации в соответствии с Федеральным законом № 152-ФЗ. Актуальные документы опубликованы в разделах «Политика обработки ПДн», «Оферта» и «Правила площадки».</p>',
                            'en' => '<p>Personal data is stored and processed in Russia in compliance with Federal Law No. 152-FZ.</p>',
                        ],
                    ],
                    [
                        'title' => ['ru' => 'Как обжаловать блокировку аккаунта?', 'en' => 'How do I appeal a ban?'],
                        'content' => [
                            'ru' => '<p>При блокировке на электронную почту приходит уведомление с причиной, датой, статусом средств и персональной ссылкой для подачи апелляции в течение 30 календарных дней. Срок рассмотрения апелляции — до 10 рабочих дней.</p>',
                            'en' => '<p>Ban notifications include a personal appeal link valid for 30 calendar days.</p>',
                        ],
                    ],
                ],
            ],
        ];

        // Replace outdated seed records safely so copy matches AGENTS.md
        HelpArticle::query()->delete();
        HelpCategory::query()->delete();

        foreach ($categories as $catIndex => $catData) {
            $category = HelpCategory::create([
                'title' => $catData['title'],
                'sort_order' => $catIndex,
            ]);

            foreach ($catData['articles'] as $artIndex => $artData) {
                HelpArticle::create([
                    'category_id' => $category->id,
                    'title' => $artData['title'],
                    'content' => $artData['content'],
                    'sort_order' => $artIndex,
                ]);
            }
        }
    }
}
