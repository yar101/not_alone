<?php

namespace Database\Seeders;

use App\Models\IdolGuideItem;
use App\Models\IdolGuideSection;
use Illuminate\Database\Seeder;

class IdolGuideSeeder extends Seeder
{
    public function run(): void
    {
        $sections = [
            // ── Для не-айдолов (клиентов) ────────────────────────────────────
            [
                'slug' => 'client-orders',
                'audience' => 'client',
                'title' => 'Заказы и оплата',
                'description' => 'Как выбрать айдола, попробовать формат бесплатно и оплатить заказ.',
                'icon' => 'fa-solid fa-bag-shopping',
                'items' => [
                    [
                        'slug' => 'client-how-to-start',
                        'title' => 'Как выбрать айдола и оформить первый заказ?',
                        'cta_label' => 'Открыть каталог',
                        'cta_url' => '/catalog',
                        'content' => <<<'HTML'
<p>Откройте <strong>Каталог</strong> — там можно фильтровать айдолов по интересам, чертам характера, языку и рейтингу. В профиле каждого айдола доступны описание, аудиовизитка, услуги и отзывы.</p>
<p>Добавьте нужную услугу в корзину и отправьте заявку. Когда айдол примет заказ, появится кнопка оплаты.</p>
HTML,
                    ],
                    [
                        'slug' => 'client-trial-order',
                        'title' => 'Что такое бесплатный пробный заказ?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>У каждого айдола, который включил пробный формат, можно оформить <strong>1 бесплатный заказ за 0 ₽</strong>. Он создаётся сразу без оплаты — отличный способ познакомиться с форматом общения до покупки.</p>
HTML,
                    ],
                    [
                        'slug' => 'client-payment-methods',
                        'title' => 'Как проходит оплата?',
                        'cta_label' => 'Мои платежи',
                        'cta_url' => '/wallet',
                        'content' => <<<'HTML'
<p>Оплата проходит напрямую в рублях (₽) через <strong>СБП</strong> (по умолчанию) или банковскую карту РФ, включая «Мир». Внутреннего кошелька для пополнения на сайте нет — вы платите ровно за конкретный заказ или подборку, а после оплаты получаете электронный чек.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'client-content-chat',
                'audience' => 'client',
                'title' => 'Контент и чат',
                'description' => 'Покупка готовых подборок, личные сообщения и созвоны.',
                'icon' => 'fa-solid fa-comments',
                'items' => [
                    [
                        'slug' => 'client-content-packs',
                        'title' => 'Как покупать контент-паки?',
                        'cta_label' => 'Открыть галерею',
                        'cta_url' => '/gallery',
                        'content' => <<<'HTML'
<p>Контент-паки можно покупать через корзину в рамках одного айдола: до <strong>{cart_max_items}</strong> паков за раз на сумму до <strong>{cart_max_total}</strong>. После оплаты материалы сразу открываются в вашей <strong>Галерее</strong>.</p>
HTML,
                    ],
                    [
                        'slug' => 'client-chat-telemost',
                        'title' => 'Как устроены чат заказа и созвоны?',
                        'cta_label' => 'Мои заказы',
                        'cta_url' => '/orders',
                        'content' => <<<'HTML'
<p>После оформления заказа открывается отдельный чат. Внутри оплаченного заказа айдол может отправить ссылку на видеовстречу через <strong>Телемост</strong> — переходите по кнопке прямо из карточки в чате.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'client-safety',
                'audience' => 'client',
                'title' => 'Споры и отзывы',
                'description' => 'Защита сделки, обратная связь и как самому стать айдолом.',
                'icon' => 'fa-solid fa-shield-halved',
                'items' => [
                    [
                        'slug' => 'client-disputes-refunds',
                        'title' => 'Как работает защита сделки и возврат средств?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Оплаченный заказ нельзя отменить в один клик — если что-то пошло не так, откройте <strong>спор</strong> в течение <strong>{hold_minutes} минут</strong> после подтверждения выполнения. Если айдол отменит заказ или спор решится в вашу пользу, деньги вернутся на ту же карту или счёт СБП с комиссией <strong>0%</strong>.</p>
HTML,
                    ],
                    [
                        'slug' => 'client-reviews-and-become-idol',
                        'title' => 'Как оставить отзыв и как стать айдолом?',
                        'cta_label' => 'Стать айдолом',
                        'cta_url' => '/idol/apply',
                        'content' => <<<'HTML'
<p>После закрытия заказа можно поставить оценку от 1 до 5, выбрать эпитеты и написать отзыв — это влияет на рейтинг айдола.</p>
<p>Хотите сами принимать заказы? Нажмите <strong>«Стать айдолом»</strong> в меню профиля, пройдите короткий квиз и отправьте заявку. После одобрения в этом FAQ откроется отдельный раздел для айдолов.</p>
HTML,
                    ],
                ],
            ],

            // ── Для айдолов ──────────────────────────────────────────────────
            [
                'slug' => 'profile',
                'audience' => 'idol',
                'title' => 'Профиль',
                'description' => 'Как оформить страницу, чтобы с вами хотелось познакомиться.',
                'icon' => 'fa-solid fa-user',
                'items' => [
                    [
                        'slug' => 'profile-about',
                        'title' => 'Как лучше заполнить «О себе», черты и интересы?',
                        'cta_label' => 'Открыть профиль',
                        'cta_url' => '{profile_url}',
                        'content' => <<<'HTML'
<p>Короткий живой текст «О себе» работает лучше сухой анкеты: напишите, чем вы увлекаетесь и о чём с вами приятно пообщаться. Внешние ссылки в описании оставлять нельзя.</p>
<p>Отметьте черты характера, интересы, языки и часовой пояс — так клиентам проще найти именно вас в каталоге.</p>
HTML,
                    ],
                    [
                        'slug' => 'profile-voice-avatars',
                        'title' => 'Зачем нужна аудиовизитка и как работает история аватарок?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Голосовое приветствие сразу создаёт тёплое впечатление — запишите пару фраз. В истории аватарок хранится до <strong>10 фото</strong>, между одобренными можно переключаться в один клик.</p>
<p>Новые правки профиля, голоса и аватаров проверяет модератор, а ваша текущая одобренная версия продолжает отображаться до проверки.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'posts',
                'audience' => 'idol',
                'title' => 'Публикации',
                'description' => 'Лента новостей в вашем профиле.',
                'icon' => 'fa-solid fa-feather-pointed',
                'items' => [
                    [
                        'slug' => 'posts-feed',
                        'title' => 'Что публиковать в ленте профиля?',
                        'cta_label' => 'Перейти в профиль',
                        'cta_url' => '{profile_url}',
                        'content' => <<<'HTML'
<p>Делитесь короткими заметками, фото или планами на вечер — подписчики могут ставить лайки и оставлять комментарии. Пара постов в неделю помогает чаще появляться в ленте и поддерживать интерес клиентов между заказами.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'services',
                'audience' => 'idol',
                'title' => 'Услуги',
                'description' => 'Как составить понятное меню и включить пробный заказ.',
                'icon' => 'fa-solid fa-briefcase',
                'items' => [
                    [
                        'slug' => 'services-list',
                        'title' => 'Как настроить услуги и цены?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Разложите услуги по категориям и пишите простыми словами, что получит клиент и сколько длится формат. Пока рейтинг ниже <strong>{rating_threshold}</strong>, максимальная цена услуг временно ограничена.</p>
HTML,
                    ],
                    [
                        'slug' => 'services-trial-mod',
                        'title' => 'Как работает пробный заказ (0 ₽) и модерация?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Включите пробный формат (<strong>0 ₽</strong>), чтобы каждый новый клиент мог один раз познакомиться с вами бесплатно. Новые услуги и их изменения сначала проверяет модератор — после одобрения они сразу становятся видны клиентам.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'content-packs',
                'audience' => 'idol',
                'title' => 'Контент-паки',
                'description' => 'Продажа готовых подборок фото и медиа.',
                'icon' => 'fa-solid fa-images',
                'items' => [
                    [
                        'slug' => 'content-pack-card',
                        'title' => 'Какие цены и лимиты действуют на контент-паки?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Добавьте аккуратную обложку, коротко опишите содержимое и выберите цену от <strong>{content_pack_min}</strong> до <strong>{content_pack_max}</strong>. За одну покупку клиент может взять до <strong>{cart_max_items}</strong> паков на сумму до <strong>{cart_max_total}</strong>. Перед публикацией пак проходит модерацию.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'orders',
                'audience' => 'idol',
                'title' => 'Заказы и чат',
                'description' => 'Этапы сделки, созвоны и удержание средств.',
                'icon' => 'fa-solid fa-comments',
                'items' => [
                    [
                        'slug' => 'order-flow-chat',
                        'title' => 'Как проходит сделка и когда можно начинать работу?',
                        'cta_label' => 'Открыть заказы',
                        'cta_url' => '/orders',
                        'content' => <<<'HTML'
<p>Путь заказа: <strong>Новый → Принят → Оплачен → Выполнен → Закрыт</strong>. Начинайте работу только после статуса <strong>«Оплачен»</strong> (кроме бесплатного пробного заказа). Подходящую услугу можно предложить клиенту карточкой прямо в чате.</p>
HTML,
                    ],
                    [
                        'slug' => 'order-telemost-hold',
                        'title' => 'Зачем нужны Телемост и {hold_minutes} минут удержания?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Для созвона внутри оплаченного заказа нажмите «Встреча в Телемост» — ссылка отправится в чат. После подтверждения выполнения средства резервируются на <strong>{hold_minutes} минут</strong> на случай спора, затем переходят на баланс к выводу.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'reviews',
                'audience' => 'idol',
                'title' => 'Отзывы',
                'description' => 'Как отзывы влияют на рейтинг и как их оспаривать.',
                'icon' => 'fa-solid fa-star',
                'items' => [
                    [
                        'slug' => 'reviews-card',
                        'title' => 'Как формируется рейтинг и можно ли оспорить отзыв?',
                        'cta_label' => null,
                        'cta_url' => null,
                        'content' => <<<'HTML'
<p>Положительные отзывы и выполненные заказы поднимают ваш рейтинг (от 0 до 100), возвраты по спорам и страйки — снижают.</p>
<p>Если отзыв кажется несправедливым, его можно оспорить — коротко опишите ситуацию, и модератор примет решение.</p>
HTML,
                    ],
                ],
            ],
            [
                'slug' => 'rules-payouts',
                'audience' => 'idol',
                'title' => 'Выплаты и правила',
                'description' => 'Самозанятость, выплаты СБП и ограничения.',
                'icon' => 'fa-solid fa-shield-halved',
                'items' => [
                    [
                        'slug' => 'payouts-sbp',
                        'title' => 'Как подключить и получать выплаты?',
                        'cta_label' => 'Подключить выплаты',
                        'cta_url' => '/profile/idol-onboarding',
                        'content' => <<<'HTML'
<p>Для вывода средств нужен статус самозанятого, привязанный ИНН, номер СБП и принятые условия выплат. Деньги отправляются раз в неделю по понедельникам от <strong>{payout_min}</strong>, комиссия за вывод — <strong>{withdrawal_fee}</strong>.</p>
<p>Следите за годовым лимитом дохода самозанятого (<strong>{npd_limit}</strong>) в разделе «Финансы».</p>
HTML,
                    ],
                    [
                        'slug' => 'rules-strikes',
                        'title' => 'Какие действуют лимиты и правила безопасности?',
                        'cta_label' => 'Финансы и сводка',
                        'cta_url' => '/wallet',
                        'content' => <<<'HTML'
<p>Максимальная сумма одного заказа — <strong>{order_max_total}</strong>. Не уводите оплату с площадки и соблюдайте правила общения — 3 активных страйка ведут к блокировке аккаунта (апелляцию можно подать в течение 30 дней по ссылке из письма).</p>
HTML,
                    ],
                ],
            ],
        ];

        $keptSectionSlugs = [];
        $keptItemSlugs = [];

        foreach ($sections as $sectionOrder => $sectionData) {
            $items = $sectionData['items'];
            unset($sectionData['items']);

            $keptSectionSlugs[] = $sectionData['slug'];

            $section = IdolGuideSection::updateOrCreate(
                ['slug' => $sectionData['slug']],
                [
                    ...$sectionData,
                    'sort_order' => $sectionOrder,
                    'is_active' => true,
                ]
            );

            foreach ($items as $itemOrder => $itemData) {
                $keptItemSlugs[] = $itemData['slug'];

                IdolGuideItem::updateOrCreate(
                    ['slug' => $itemData['slug']],
                    [
                        ...$itemData,
                        'section_id' => $section->id,
                        'sort_order' => $itemOrder,
                        'is_active' => true,
                    ]
                );
            }
        }

        // Remove obsolete items from old non-FAQ layout if re-seeding
        IdolGuideItem::whereNotIn('slug', $keptItemSlugs)->delete();
        IdolGuideSection::whereNotIn('slug', $keptSectionSlugs)->delete();
    }
}
