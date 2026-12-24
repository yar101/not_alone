<?php

namespace Database\Seeders;

use App\Models\AvatarFrame;
use App\Models\ContentPack;
use App\Models\ContentPackPhoto;
use App\Models\ContentPackPurchase;
use App\Models\Interest;
use App\Models\LegalAcceptance;
use App\Models\PersonalityTrait;
use App\Models\User;
use App\Models\UserLanguage;
use App\Services\LegalAcceptanceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class TestUsersSeeder extends Seeder
{
    private const FEMALE_NAMES = [
        'Алина', 'Вика', 'Даша', 'Ксюша', 'Лера', 'Маша', 'Настя', 'Полина', 'Соня', 'Юля',
        'Аня', 'Вероника', 'Диана', 'Ева', 'Катя', 'Лиза', 'Мила', 'Ника', 'Оля', 'Рита',
        'Саша', 'Таня', 'Яна', 'Арина', 'Варя', 'Есения', 'Злата', 'Инга', 'Кира', 'Лана',
        'Майя', 'Нора', 'Рената', 'Света', 'Ульяна', 'Элина', 'Алиса', 'Влада', 'Галина', 'Елена',
        'Жанна', 'Зоя', 'Ирина', 'Карина', 'Люба', 'Марго', 'Нелли', 'Оксана', 'Рада', 'Стася',
    ];

    private const MALE_NAMES = [
        'Артём', 'Богдан', 'Вадим', 'Глеб', 'Денис', 'Егор', 'Женя', 'Иван', 'Кирилл', 'Лев',
        'Макс', 'Никита', 'Олег', 'Паша', 'Рома', 'Стас', 'Тимур', 'Фёдор', 'Юра', 'Ярик',
        'Алекс', 'Витя', 'Гоша', 'Дима', 'Женя_К', 'Илья', 'Костя', 'Лёша', 'Миша', 'Назар',
        'Остап', 'Петя', 'Руслан', 'Серёжа', 'Толя', 'Филипп', 'Эдик', 'Ярослав', 'Антон', 'Влад',
        'Гриша', 'Даня', 'Захар', 'Игорь', 'Клим', 'Матвей', 'Николай', 'Павел', 'Семён', 'Тимофей',
    ];

    private const ABOUT_TEMPLATES_IDOL = [
        'Люблю тёплые вечерние разговоры, кино и инди-игры. Готова выслушать, поддержать или вместе пройти сюжетную игру.',
        'Помогу скоротать вечер за настолками онлайн, обсудим сериалы, аниме или просто поболтаем без неловкости.',
        'Спокойный и дружелюбный собеседник: книги, музыка, творческие проекты и поддержка в учёбе или работе.',
        'Обожаю кооперативные игры, уютные созвоны и обсуждать путешествия. Всегда на позитиве и на связи по расписанию.',
        'Разбираю вместе с вами фильмы, рисуем параллельно или просто говорим о жизни — комфортная атмосфера 18+.',
        'Любительница кофе, подкастов и киберпанка. Поделюсь хорошим настроением и честно порекомендую что посмотреть.',
        'Провожу спокойные дружеские беседы и совместные просмотры. Ценю уважение и открытое общение.',
        null, // часть карточек специально без описания для проверки вёрстки
    ];

    private const ABOUT_TEMPLATES_CLIENT = [
        'Ищу интересного собеседника на вечер, люблю научную фантастику и стратегии.',
        'Часто работаю из дома, приятно иногда поболтать о фильмах, музыке и играх.',
        'Увлекаюсь фотографией и настольными играми. Открыт к новым знакомствам по интересам.',
        null,
        null,
    ];

    private const TIMEZONES = [
        'Europe/Kaliningrad',
        'Europe/Moscow',
        'Europe/Moscow',
        'Europe/Samara',
        'Asia/Yekaterinburg',
        'Asia/Omsk',
        'Asia/Krasnoyarsk',
        'Asia/Irkutsk',
        'Asia/Vladivostok',
    ];

    private const SBP_BANKS = [
        '100000000004', // Сбербанк
        '100000000008', // Т-Банк
        '100000000005', // ВТБ
        '100000000007', // Альфа-Банк
        '100000000015', // Райффайзенбанк
        '100000000027', // Озон Банк
        '100000000029', // Яндекс Банк
    ];

    private const EXTRA_LANGUAGES = ['en', 'ja', 'ko', 'de', 'es', 'fr'];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $password = Hash::make('123123');
        $disk = Storage::disk(config('filesystems.default'));
        $legalService = app(LegalAcceptanceService::class);

        $traitIds = PersonalityTrait::pluck('id')->all();
        $interestIds = Interest::pluck('id')->all();
        $activeFrameIds = AvatarFrame::where('is_active', true)->pluck('id')->all();

        $purchasesMade = 0;
        $firstUser = null;

        for ($i = 1; $i <= 100; $i++) {
            $isIdol = $i % 2 === 0;
            $gender = $isIdol ? 'female' : 'male';
            $email = "u{$i}@test.com";

            $baseName = $isIdol
                ? self::FEMALE_NAMES[intdiv($i - 2, 2) % count(self::FEMALE_NAMES)]
                : self::MALE_NAMES[intdiv($i - 1, 2) % count(self::MALE_NAMES)];
            // Исключаем коллизию уникального поля name при любых повторных прогонах
            $displayName = $baseName.'_'.$i;

            $age = 18 + (($i * 7) % 27); // 18..44 лет
            $birthDate = now()->subYears($age)->subDays(($i * 19) % 300)->toDateString();
            $showAge = ($i % 5) !== 0 && ($i % 3) !== 0; // ~53% показывают возраст, ~47% скрывают
            $timezone = self::TIMEZONES[$i % count(self::TIMEZONES)];

            $aboutPool = $isIdol ? self::ABOUT_TEMPLATES_IDOL : self::ABOUT_TEMPLATES_CLIENT;
            $about = $aboutPool[$i % count($aboutPool)];

            // Без генерации аватарок — в dev-карточках показываются аккуратные инициалы
            $avatarPath = null;

            // Особые тест-кейсы приватности ст. 10.1 № 152-ФЗ
            $isRevokedIdol = $i === 94; // Отозванное согласие ст. 10.1
            $isHiddenClient = in_array($i, [3, 5, 7, 11, 13, 15, 19, 23, 29, 31], true); // Скрытые клиенты
            $isPublic = $isIdol ? ! $isRevokedIdol : ! $isHiddenClient;

            $pdSpreadNotice = null;
            if ($isPublic) {
                $categories = [
                    'profile' => true,
                    'activity' => true,
                    'images' => true,
                    'voice' => true,
                ];
                $prohibitTransfer = false;
                $conditions = null;

                if ($i === 4) {
                    $prohibitTransfer = true;
                    $conditions = 'Запрещено использование материалов профиля в рекламе вне Платформы.';
                } elseif ($i === 6) {
                    $categories['voice'] = false;
                    $conditions = 'Голосовое приветствие скрыто субъектом ПДн.';
                } elseif ($i === 8) {
                    $categories['activity'] = false;
                    $conditions = 'Описание, черты и интересы скрыты субъектом ПДн.';
                } elseif ($i === 10) {
                    $categories['images'] = false;
                    $conditions = 'Изображения профиля скрыты субъектом ПДн.';
                }

                $pdSpreadNotice = [
                    'categories' => $categories,
                    'prohibit_transfer_to_third_parties' => $prohibitTransfer,
                    'conditions' => $conditions,
                    'published_at' => now()->subDays($i % 20)->toIso8601String(),
                ];
            }

            // Рейтинг (разброс 16.4 .. 94.2, включая несколько < 30 для проверки лимитов цен)
            $rating = 0.0;
            if ($isIdol) {
                $rating = match ($i) {
                    2 => 88.6,
                    4 => 24.5, // низкий рейтинг (< 30)
                    6 => 28.2, // низкий рейтинг (< 30)
                    default => round(18.0 + (($i * 37) % 77) + (($i % 10) / 10), 1),
                };
                $rating = min(96.0, max(16.0, $rating));
            }

            // Статусы самозанятости НПД (422-ФЗ) с валидным 12-значным ИНН
            $taxStatus = 'none';
            $inn = null;
            $payoutPhone = null;
            $sbpBankId = null;
            $taxVerifiedAt = null;
            $isPayoutReady = false;

            if ($isIdol) {
                if ($i === 96) {
                    $taxStatus = 'pending_binding';
                    $inn = $this->generateValidInn($i);
                } elseif ($i === 98) {
                    $taxStatus = 'npd_lost';
                    $inn = $this->generateValidInn($i);
                } else {
                    $taxStatus = 'self_employed';
                    $inn = $this->generateValidInn($i);
                    $payoutPhone = '+7900'.str_pad((string) (1000000 + $i * 137), 7, '0', STR_PAD_LEFT);
                    $sbpBankId = self::SBP_BANKS[$i % count(self::SBP_BANKS)];
                    $taxVerifiedAt = now()->subDays(10 + ($i % 60));
                    $isPayoutReady = true;
                }
            }

            // Забаненные аккаунты для проверки фильтрации /catalog
            $isBanned = in_array($i, [99, 100], true);

            $user = User::where('email', $email)->first();

            $payload = [
                'name' => $displayName,
                'is_idol' => $isIdol,
                'gender' => $gender,
                'birth_date' => $birthDate,
                'show_age' => $showAge,
                'is_profile_public' => $isPublic,
                'pd_spread_notice' => $pdSpreadNotice,
                'about' => $about,
                'avatar_path' => $avatarPath,
                'timezone' => $timezone,
                'rating' => $rating,
                'tax_status' => $taxStatus,
                'inn' => $inn,
                'payout_phone' => $payoutPhone,
                'sbp_bank_id' => $sbpBankId,
                'tax_verified_at' => $taxVerifiedAt,
                'is_payout_ready' => $isPayoutReady,
                'is_banned' => $isBanned,
                'banned_at' => $isBanned ? now()->subDays(2) : null,
                'ban_reason' => $isBanned ? 'Тестовая блокировка для проверки фильтрации каталога' : null,
                'email_verified_at' => now(),
            ];

            if ($isIdol && ! empty($activeFrameIds) && $i % 6 === 0) {
                $payload['active_frame_id'] = $activeFrameIds[$i % count($activeFrameIds)];
            }

            if (! $user) {
                // Защита от возможной коллизии по имени
                if (User::where('name', $payload['name'])->exists()) {
                    $payload['name'] = "user_{$i}";
                }
                $user = User::create(array_merge($payload, [
                    'email' => $email,
                    'password' => $password,
                    'locale' => 'ru',
                ]));
            } else {
                // Обновляем существующего тестового пользователя, сохраняя пароль и не создавая коллизий имени
                if (User::where('name', $payload['name'])->where('id', '!=', $user->id)->exists()) {
                    unset($payload['name']);
                }
                $user->forceFill($payload)->save();
            }

            if ($i === 1) {
                $firstUser = $user;
            }

            // Языки (идемпотентно)
            $langs = ['ru'];
            if ($i % 3 === 0) {
                $langs[] = self::EXTRA_LANGUAGES[$i % count(self::EXTRA_LANGUAGES)];
            }
            foreach (array_unique($langs) as $code) {
                UserLanguage::firstOrCreate([
                    'user_id' => $user->id,
                    'language_code' => $code,
                ]);
            }

            // Черты характера (идемпотентно)
            if (! empty($traitIds)) {
                $pickedTraits = $this->pickDeterministic($traitIds, $i, 3 + ($i % 3));
                $user->traits()->syncWithoutDetaching($pickedTraits);
            }

            // Интересы (идемпотентно)
            if (! empty($interestIds)) {
                $pickedInterests = $this->pickDeterministic($interestIds, $i + 17, 3 + ($i % 5));
                $user->interests()->syncWithoutDetaching($pickedInterests);
            }

            // Юридические акцепты (идемпотентно, с реальными SHA-256)
            $baseDocs = ['terms', 'rules', 'pep_agreement', 'consent_pd'];
            if ($i % 4 === 0) {
                $baseDocs[] = 'consent_marketing';
            }
            if ($isIdol) {
                $baseDocs[] = 'agent_offer';
                $baseDocs[] = 'consent_pd_idol';
                $baseDocs[] = $isRevokedIdol ? 'consent_pd_spread_revoked' : 'consent_pd_spread';
            } elseif ($isPublic) {
                $baseDocs[] = 'consent_pd_spread';
            }

            foreach ($baseDocs as $docType) {
                $hashType = $docType === 'consent_pd_spread_revoked' ? 'consent_pd_spread' : $docType;
                LegalAcceptance::firstOrCreate([
                    'user_id' => $user->id,
                    'document_type' => $docType,
                    'document_version' => LegalAcceptanceService::DOCUMENT_VERSION,
                ], [
                    'document_sha256' => $legalService->getDocumentHash($hashType),
                    'accepted_at' => now()->subDays(1 + ($i % 30)),
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'NotAlone-TestUsersSeeder',
                    'metadata' => ['seeded' => true],
                ]);
            }

            // Контент-паки для айдолов
            if ($isIdol) {
                $photoPath = "content-packs/{$user->id}-test/cover.jpg";
                if (! $disk->exists($photoPath)) {
                    $disk->put($photoPath, $this->generateImageBuffer($i, 1));
                }

                $packTitle = "Коллекция фото «{$baseName}»";
                $pack = ContentPack::firstOrCreate([
                    'user_id' => $user->id,
                    'title' => $packTitle,
                ], [
                    'description' => 'Авторский цифровой контент для личного некоммерческого просмотра (18+).',
                    'price' => 300 + (($i * 50) % 1200),
                    'status' => 'published',
                    'published_at' => now()->subDays($i % 15),
                    'cover_path' => $photoPath,
                ]);

                ContentPackPhoto::firstOrCreate([
                    'content_pack_id' => $pack->id,
                    'path' => $photoPath,
                    'sort_order' => 1,
                ]);

                if ($purchasesMade < 2) {
                    $targetBuyer = $firstUser ?? User::where('email', 'u1@test.com')->first();
                    if ($targetBuyer) {
                        ContentPackPurchase::firstOrCreate([
                            'content_pack_id' => $pack->id,
                            'user_id' => $targetBuyer->id,
                        ], [
                            'price_paid' => $pack->price,
                            'purchased_at' => now(),
                            'viewed_at' => null,
                        ]);
                        $purchasesMade++;
                    }
                }
            }
        }
    }

    /**
     * Генерация математически валидного 12-значного ИНН физлица РФ (проходит контрольную сумму ФНС).
     */
    private function generateValidInn(int $seed): string
    {
        $prefix = '77'.str_pad((string) (10000000 + $seed * 97), 8, '0', STR_PAD_LEFT);
        $digits = array_map('intval', str_split($prefix));

        $w11 = [7, 2, 4, 10, 3, 5, 9, 4, 6, 8];
        $sum11 = 0;
        for ($k = 0; $k < 10; $k++) {
            $sum11 += $digits[$k] * $w11[$k];
        }
        $d11 = ($sum11 % 11) % 10;
        $digits[] = $d11;

        $w12 = [3, 7, 2, 4, 10, 3, 5, 9, 4, 6, 8];
        $sum12 = 0;
        for ($k = 0; $k < 11; $k++) {
            $sum12 += $digits[$k] * $w12[$k];
        }
        $d12 = ($sum12 % 11) % 10;

        return $prefix.$d11.$d12;
    }

    /**
     * Детерминированная выборка без случайных дубликатов.
     *
     * @param  array<int, int>  $pool
     * @return array<int, int>
     */
    private function pickDeterministic(array $pool, int $seed, int $count): array
    {
        $total = count($pool);
        if ($total === 0) {
            return [];
        }
        $take = min($count, $total);
        $picked = [];
        for ($k = 0; $k < $take; $k++) {
            $picked[] = $pool[($seed * 5 + $k * 7) % $total];
        }

        return array_values(array_unique($picked));
    }

    private function generateImageBuffer(int $idolId, int $photoId): string
    {
        $width = 400;
        $height = 600;
        $img = imagecreatetruecolor($width, $height);

        $hue = (($idolId * 73 + $photoId * 13) % 360);
        [$r1, $g1, $b1] = $this->hsvToRgb($hue, 0.45, 0.25);
        [$r2, $g2, $b2] = $this->hsvToRgb(($hue + 60) % 360, 0.5, 0.7);

        for ($y = 0; $y < $height; $y++) {
            $t = $y / $height;
            $r = (int) ($r1 + ($r2 - $r1) * $t);
            $g = (int) ($g1 + ($g2 - $g1) * $t);
            $b = (int) ($b1 + ($b2 - $b1) * $t);
            $col = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $width - 1, $y, $col);
        }

        $label = "Idol {$idolId} / #{$photoId}";
        $white = imagecolorallocate($img, 255, 255, 255);
        imagestring($img, 5, 20, 20, $label, $white);

        ob_start();
        imagejpeg($img, null, 75);
        $buffer = ob_get_clean();
        imagedestroy($img);

        return $buffer;
    }

    private function hsvToRgb(int $h, float $s, float $v): array
    {
        $h = $h / 60;
        $i = (int) $h;
        $f = $h - $i;
        $p = $v * (1 - $s);
        $q = $v * (1 - $s * $f);
        $t = $v * (1 - $s * (1 - $f));

        [$r, $g, $b] = match ($i % 6) {
            0 => [$v, $t, $p],
            1 => [$q, $v, $p],
            2 => [$p, $v, $t],
            3 => [$p, $q, $v],
            4 => [$t, $p, $v],
            default => [$v, $p, $q],
        };

        return [(int) ($r * 255), (int) ($g * 255), (int) ($b * 255)];
    }
}
