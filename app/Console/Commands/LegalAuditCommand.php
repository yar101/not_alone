<?php

namespace App\Console\Commands;

use App\Services\LegalAcceptanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

class LegalAuditCommand extends Command
{
    protected $signature = 'legal:audit {--strict : Возвращать ненулевой код при наличии незаполненных TODO_LEGAL маркеров}';

    protected $description = 'Автоматический аудит юридических документов (TODO_LEGAL, CDN/трекеры, тарифы, внутренние ссылки, SHA-256)';

    public function handle(LegalAcceptanceService $legalService): int
    {
        $errors = [];
        $warnings = [];

        // 1. Проверка наличия всех файлов и уникальности SHA-256
        $hashes = [];
        foreach (LegalAcceptanceService::DOCUMENTS as $type => $meta) {
            $path = base_path('docs/legal/public/'.$meta['file']);
            if (! File::exists($path)) {
                $errors[] = "Отсутствует файл юридического документа: docs/legal/public/{$meta['file']} ({$type})";

                continue;
            }

            $hash = $legalService->getDocumentHash($type);
            if (isset($hashes[$hash])) {
                $errors[] = "Дублирующийся SHA-256 у документов {$hashes[$hash]} и {$type}";
            } else {
                $hashes[$hash] = $type;
            }
        }

        // 2. Поиск незаполненных [[TODO_LEGAL: ...]]
        $todoMatches = [];
        $scanDirs = ['docs/legal/public', 'resources', 'app', 'config'];
        foreach ($scanDirs as $dir) {
            $fullDir = base_path($dir);
            if (! File::isDirectory($fullDir)) {
                continue;
            }
            foreach (File::allFiles($fullDir) as $file) {
                $content = $file->getContents();
                if (preg_match_all('/\[\[TODO_LEGAL:\s*[^]]+\]\]/u', $content, $m)) {
                    $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                    foreach ($m[0] as $token) {
                        // Пропускаем служебный пример в шапке-предупреждении
                        if ($token === '[[TODO_LEGAL: ...]]') {
                            continue;
                        }
                        $todoMatches[] = "{$rel}: {$token}";
                    }
                }
            }
        }

        if ($todoMatches !== []) {
            $uniqueTokens = count(array_unique(array_map(fn (string $row) => explode(': ', $row, 2)[1] ?? $row, $todoMatches)));
            $msg = 'Найдено незаполненных [[TODO_LEGAL: ...]]: '.count($todoMatches)." (уникальных ключей: {$uniqueTokens})";
            if ($this->option('strict')) {
                $errors[] = $msg;
            } else {
                $warnings[] = $msg;
            }
        }

        // 3. Проверка отсутствия зарубежных CDN и трекеров в resources/
        $cdnPattern = '/jsdelivr|unpkg|googleapis|gstatic|googletagmanager|google-analytics|cloudflare/i';
        $resourcesDir = base_path('resources');
        if (File::isDirectory($resourcesDir)) {
            foreach (File::allFiles($resourcesDir) as $file) {
                if (preg_match($cdnPattern, $file->getContents(), $m)) {
                    $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                    $errors[] = "Обнаружено упоминание зарубежного CDN/трекера ({$m[0]}) в {$rel}";
                }
            }
        }

        // 4. Сверка ключевых чисел тарифов с PlatformSettingSeeder.php
        $tariffsPath = base_path('docs/legal/public/03_tariffs_and_payouts.md');
        $seederPath = base_path('database/seeders/PlatformSettingSeeder.php');
        if (File::exists($tariffsPath) && File::exists($seederPath)) {
            $tariffsText = File::get($tariffsPath);
            $expectedFragments = [
                'platform_fee_percent' => '8,0%',
                'order_customer_service_fee_percent' => '0,0%',
                'payout_min_threshold' => '2 300,00 ₽',
                'payout_manual_min_amount' => '100,00 ₽',
                'payout_requisites_hold_hours' => '24 часа',
                'payout_first_freeze_hours' => '72 часа',
                'tax_id_cooldown_days' => '365 дней',
                'order_dispute_window_minutes' => '60 минут',
                'order_auto_complete_delay' => '72 часа',
                'content_pack_price_max' => '10 000,00 ₽',
            ];
            foreach ($expectedFragments as $key => $needle) {
                if (! str_contains($tariffsText, $needle)) {
                    $errors[] = "В 03_tariffs_and_payouts.md не найдено значение '{$needle}' (ключ {$key})";
                }
            }
        }

        // 5. Проверка внутренних юридических ссылок в docs/legal/public/*.md
        $knownRoutes = [];
        $publicUris = [];
        foreach (Route::getRoutes() as $route) {
            $uri = '/'.ltrim($route->uri(), '/');
            $knownRoutes[$uri] = true;
            if (! in_array('auth', $route->gatherMiddleware(), true)) {
                $publicUris[$uri] = true;
            }
        }
        $allowedConsents = ['pd', 'pd-idol', 'pd-spread', 'marketing'];

        $linkPattern = '/\]\((\/(?:terms|agent-offer|tariffs|pep-agreement|privacy|rules|contacts|settings|payment-info|search|catalog|consents\/[a-z-]+))\)/u';
        foreach (File::glob(base_path('docs/legal/public/*.md')) as $docPath) {
            $docText = File::get($docPath);
            $rel = basename($docPath);
            if (preg_match_all($linkPattern, $docText, $matches)) {
                foreach (array_unique($matches[1]) as $href) {
                    if (str_starts_with($href, '/consents/')) {
                        $slug = substr($href, strlen('/consents/'));
                        if (! in_array($slug, $allowedConsents, true)) {
                            $errors[] = "Неизвестная ссылка на согласие {$href} в {$rel}";
                        }
                    } elseif (! isset($knownRoutes[$href])) {
                        $errors[] = "Битая внутренняя ссылка {$href} в {$rel}";
                    }
                }
            }
        }

        // 6. Проверка банковского комплаенса (СБП/Мир SVG, /payment-info, публичный /catalog, /sitemap.xml, отсутствие «анонимный чат» и pika.webp)
        foreach (['public/images/payments/sbp.svg', 'public/images/payments/mir.svg'] as $svgRel) {
            if (! File::exists(base_path($svgRel))) {
                $errors[] = "Отсутствует локальный логотип платёжной системы: {$svgRel}";
            }
        }
        foreach (['/payment-info', '/sitemap.xml', '/catalog', '/robots.txt'] as $reqPublicUri) {
            if (! isset($publicUris[$reqPublicUri])) {
                $errors[] = "Маршрут {$reqPublicUri} отсутствует или закрыт авторизацией (требование банковского комплаенса)";
            }
        }
        if (File::exists(base_path('public/pika.webp'))) {
            $errors[] = 'Обнаружен сторонний защищённый персонаж public/pika.webp (риск нарушения авторских прав)';
        }
        $welcomePath = base_path('resources/js/Pages/Welcome.vue');
        if (File::exists($welcomePath) && str_contains(File::get($welcomePath), 'pika.webp')) {
            $errors[] = 'В Welcome.vue осталась ссылка на pika.webp';
        }
        $footerPath = base_path('resources/js/Components/Site/SiteFooter.vue');
        if (File::exists($footerPath)) {
            $footerContent = File::get($footerPath);
            if (! str_contains($footerContent, '/payment-info') || ! str_contains($footerContent, '3-D Secure') || ! str_contains($footerContent, 'Mir Accept')) {
                $errors[] = 'В SiteFooter.vue отсутствует ссылка /payment-info или указание безопасности платежей (3-D Secure / Mir Accept)';
            }
        }
        $pagesDir = base_path('resources/js/Pages');
        if (File::isDirectory($pagesDir)) {
            foreach (File::allFiles($pagesDir) as $file) {
                if (preg_match('/анонимн\p{L}*\s+чат/iu', $file->getContents())) {
                    $rel = ltrim(str_replace(base_path(), '', $file->getPathname()), '/');
                    $errors[] = "Обнаружена стоп-фраза для банковского комплаенса («анонимный чат») в {$rel}";
                }
            }
        }

        // 7. Проверка защиты ПДн, чистоты UI от старого «кошелька», SSR-безопасности и SecurityHeaders
        $userReflection = new \ReflectionClass(\App\Models\User::class);
        $hiddenProp = $userReflection->getDefaultProperties()['hidden'] ?? [];
        foreach (['birth_date', 'inn', 'payout_phone', 'sbp_bank_id'] as $sensitiveCol) {
            if (! in_array($sensitiveCol, $hiddenProp, true)) {
                $errors[] = "Поле {$sensitiveCol} отсутствует в User::\$hidden (риск утечки ПДн)";
            }
        }
        if (! class_exists(\App\Http\Middleware\SecurityHeaders::class)) {
            $errors[] = 'Отсутствует middleware App\\Http\\Middleware\\SecurityHeaders';
        }
        $walletVuePath = base_path('resources/js/Pages/Wallet/Index.vue');
        if (File::exists($walletVuePath)) {
            $walletContent = File::get($walletVuePath);
            if (str_contains($walletContent, '<span>Пополнить</span>') || str_contains($walletContent, "id: 'deposit'")) {
                $errors[] = 'В Wallet/Index.vue остались артефакты клиентского пополнения/кошелька';
            }
        }
        $ruLangPath = base_path('lang/ru.json');
        if (File::exists($ruLangPath) && str_contains(File::get($ruLangPath), '"Баланс кошелька"')) {
            $errors[] = 'В lang/ru.json осталась строка «Баланс кошелька»';
        }

        // 6. Проверка архивного манифеста и целостности SHA-256 архивных редакций
        $manifestPath = base_path('docs/legal/archive/manifest.json');
        if (! File::exists($manifestPath)) {
            $errors[] = 'Отсутствует манифест архива редакций docs/legal/archive/manifest.json';
        } else {
            $manifest = json_decode(File::get($manifestPath), true);
            if (! is_array($manifest) || ! isset($manifest['documents'])) {
                $errors[] = 'Некорректный JSON в docs/legal/archive/manifest.json';
            } else {
                foreach ($manifest['documents'] as $docType => $meta) {
                    foreach (($meta['archive'] ?? []) as $entry) {
                        $relFile = (string) ($entry['file'] ?? '');
                        $fullPath = base_path('docs/legal/archive/'.ltrim($relFile, '/'));
                        if ($relFile === '' || ! File::exists($fullPath)) {
                            $errors[] = "Отсутствует архивный файл {$docType} ({$relFile})";

                            continue;
                        }
                        if (! empty($entry['sha256']) && hash_file('sha256', $fullPath) !== $entry['sha256']) {
                            $errors[] = "Несовпадение SHA-256 для архивной редакции {$docType} {$entry['version']}";
                        }
                    }
                }
            }
        }

        // Вывод результата
        $this->line('Проверено документов: '.count($hashes));
        foreach ($warnings as $warning) {
            $this->warn('[WARN] '.$warning);
        }
        foreach ($errors as $error) {
            $this->error('[FAIL] '.$error);
        }

        if ($errors !== []) {
            $this->error('Аудит юридических документов завершён с ошибками ('.count($errors).').');

            return self::FAILURE;
        }

        $this->info('Аудит юридических документов пройден успешно.');

        return self::SUCCESS;
    }
}
