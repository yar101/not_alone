<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

class ServiceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => ['ru' => 'Непринуждённая беседа',  'en' => 'Casual Chat'],
                'accent_color' => '#dc8add',
                'description' => ['ru' => 'Лёгкий разговор без повода: обсудить день, поделиться мыслями и отдохнуть в приятной компании.', 'en' => 'A relaxed conversation with no strict agenda: unwind, share your day and enjoy good company.'],
                'name_suggestions' => ['ru' => ['Пообщаться в чате', 'Голосовой разговор', 'Видеозвонок на любые темы'], 'en' => ['Chill chat session', 'Casual voice call', 'Just talk about anything']],
            ],
            [
                'name' => ['ru' => 'Беседа по интересам',    'en' => 'Interest-Based Chat'],
                'accent_color' => '#a0a0ff',
                'description' => ['ru' => 'Живое общение вокруг ваших увлечений: аниме, игры, книги, музыка и всё, что по-настоящему цепляет.', 'en' => 'Dive into your passions together — anime, games, books, music and whatever sparks your curiosity.'],
                'name_suggestions' => ['ru' => ['Поговорить об аниме', 'Обсудить любимые игры', 'Разговор о хобби по видеосвязи'], 'en' => ['Anime deep dive', 'Gaming chat & recommendations', 'Let\'s talk about our hobbies']],
            ],
            [
                'name' => ['ru' => 'Поддержка',              'en' => 'Emotional Support'],
                'accent_color' => '#fef85a',
                'description' => ['ru' => 'Тёплый и бережный разговор с тем, кто внимательно выслушает, поддержит и поможет перевести дух.', 'en' => 'A warm, judgment-free talk with someone who truly listens and helps you catch your breath.'],
                'name_suggestions' => ['ru' => ['Поговорить и получить поддержку', 'Голосовой разговор по душам', 'Видеозвонок с поддержкой'], 'en' => ['I\'m here to listen', 'Heart-to-heart call', 'You\'re not alone — let\'s talk']],
            ],
            [
                'name' => ['ru' => 'Совместный просмотр',    'en' => 'Watch Together'],
                'accent_color' => '#9726bc',
                'description' => ['ru' => 'Смотрите фильмы, сериалы, аниме или ролики одновременно и делитесь живыми эмоциями в процессе.', 'en' => 'Watch movies, shows, anime or videos together and share live reactions as you go.'],
                'name_suggestions' => ['ru' => ['Посмотреть фильм вместе', 'Совместный просмотр аниме', 'Watch party'], 'en' => ['Movie night together', 'Anime watch-along', 'Watch party & live reactions']],
            ],
            [
                'name' => ['ru' => 'Выговориться',           'en' => 'Vent Out'],
                'accent_color' => '#ed333b',
                'description' => ['ru' => 'Безопасное пространство, где можно честно рассказать о наболевшем и получить спокойный, уважительный отклик.', 'en' => 'A safe space to get things off your chest and receive a calm, respectful response.'],
                'name_suggestions' => ['ru' => ['Выговориться в чате', 'Голосовой разговор по душам', 'Поделиться переживаниями'], 'en' => ['Vent session — I\'ll listen', 'Let it all out (voice call)', 'Safe space to share']],
            ],
            [
                'name' => ['ru' => 'Рисуем вместе',          'en' => 'Draw Together'],
                'accent_color' => '#97d939',
                'description' => ['ru' => 'Творческая сессия вдвоём: скетчи, иллюстрации, разбор идей и взаимное вдохновение в реальном времени.', 'en' => 'A live creative session: sketching, illustrating, exchanging ideas and inspiring each other.'],
                'name_suggestions' => ['ru' => ['Порисовать вместе', 'Совместная арт-сессия', 'Нарисовать скетч вместе'], 'en' => ['Draw & doodle together', 'Collab art session', 'Sketch something together']],
            ],
            [
                'name' => ['ru' => 'Караоке',                'en' => 'Karaoke'],
                'accent_color' => '#22e1bc',
                'description' => ['ru' => 'Пойте любимые треки сольно или дуэтом — атмосфера уютного онлайн-караоке без лишнего стеснения.', 'en' => 'Sing your favourite songs solo or as a duet in a cozy, pressure-free online karaoke vibe.'],
                'name_suggestions' => ['ru' => ['Спеть песни вместе', 'Караоке по видеосвязи', 'Дуэт любимой песни'], 'en' => ['Virtual karaoke night', 'Sing your fave songs with me', 'Duet session']],
            ],
            [
                'name' => ['ru' => 'Совместная учёба',       'en' => 'Study Together'],
                'accent_color' => '#9268d0',
                'description' => ['ru' => 'Помощь с концентрацией, разбор сложных тем и мотивация учиться регулярно в формате «рядом онлайн».', 'en' => 'Body-doubling focus sessions, explaining tricky topics and staying motivated to study together.'],
                'name_suggestions' => ['ru' => ['Совместная учебная сессия', 'Помощь с домашним заданием', 'Разобрать тему вместе'], 'en' => ['Study buddy session', 'Homework help & motivation', 'Explain a topic together']],
            ],
            [
                'name' => ['ru' => 'Узнать судьбу',          'en' => 'Fortune Reading'],
                'accent_color' => '#740afa',
                'description' => ['ru' => 'Развлекательные расклады Таро и символические прогнозы для настроения и нового взгляда на ситуацию.', 'en' => 'Entertaining tarot spreads and symbolic readings for fun and a fresh perspective.'],
                'name_suggestions' => ['ru' => ['Расклад Таро на ситуацию', 'Ответ на личный вопрос', 'Предсказание на ближайшее будущее'], 'en' => ['Tarot reading for your situation', 'One question — one answer', 'What does the near future hold?']],
            ],
            [
                'name' => ['ru' => 'Обмен контактами',       'en' => 'Exchange Contacts'],
                'accent_color' => '#18ca04',
                'description' => ['ru' => 'Отдельный формат для взаимного добавления в соцсетях и мессенджерах после оплаты заказа.', 'en' => 'A dedicated format for connecting on social media or messengers after a paid order.'],
                'name_suggestions' => ['ru' => ['Добавить друг друга в соцсетях', 'Обменяться контактами в мессенджере', 'Обменяться контактами'], 'en' => ['Connect on socials', 'Share messenger contact', 'Stay in touch — let\'s connect']],
            ],
            [
                'name' => ['ru' => 'Языковая практика',      'en' => 'Language Practice'],
                'accent_color' => '#ffffff',
                'description' => ['ru' => 'Живой диалог на иностранном языке с мягкой обратной связью — лучший способ снять языковой барьер.', 'en' => 'Natural conversation in a foreign language with gentle feedback to build real confidence.'],
                'name_suggestions' => ['ru' => ['Практика разговорного английского', 'Разговорная практика японского', 'Живой разговор на иностранном языке'], 'en' => ['Spoken English practice', 'Japanese conversation practice', 'Live conversation in a foreign language']],
            ],
            [
                'name' => ['ru' => 'День со мной',           'en' => 'Spend a Day with Me'],
                'accent_color' => '#da1b90',
                'description' => ['ru' => 'Гибкий формат длительного общения: игры, разговоры и совместный досуг по вашему сценарию.', 'en' => 'A flexible extended hangout: games, chatting and spending time together your way.'],
                'name_suggestions' => ['ru' => ['Поиграть вместе онлайн', 'Провести вечер в разговоре', 'Просто пообщаться'], 'en' => ['Play games online together', 'Spend an evening chatting', 'Just hang out']],
            ],
            [
                'name' => ['ru' => 'Фитнес',                 'en' => 'Fitness'],
                'accent_color' => '#f97316',
                'description' => ['ru' => 'Совместные онлайн-тренировки, поддержка дисциплины и заряд мотивации, чтобы не пропускать занятия.', 'en' => 'Online workout sessions, accountability and motivation to keep your fitness streak alive.'],
                'name_suggestions' => ['ru' => ['Совместная тренировка', 'Онлайн-тренировка по видеосвязи', 'Фитнес-мотивация и советы'], 'en' => ['Workout session together', 'Online video workout', 'Fitness motivation & tips']],
            ],
        ];

        foreach ($categories as $i => $cat) {
            $category = ServiceCategory::where('name->ru', $cat['name']['ru'])->first();
            if ($category) {
                $category->setTranslation('name', 'ru', $cat['name']['ru']);
                $category->setTranslation('name', 'en', $cat['name']['en']);
                $category->setTranslation('description', 'ru', $cat['description']['ru']);
                $category->setTranslation('description', 'en', $cat['description']['en']);
                $category->accent_color = $cat['accent_color'];
                $category->image_path = $cat['image_path'] ?? null;
                $category->name_suggestions = $cat['name_suggestions'];
                $category->sort_order = $i;
                $category->is_active = true;
                $category->save();
            } else {
                ServiceCategory::create([
                    'name' => $cat['name'],
                    'accent_color' => $cat['accent_color'],
                    'image_path' => $cat['image_path'] ?? null,
                    'description' => $cat['description'],
                    'name_suggestions' => $cat['name_suggestions'],
                    'sort_order' => $i,
                    'is_active' => true,
                ]);
            }
        }
    }
}
