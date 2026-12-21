<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoLinks implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        // 1. Detect protocols (http://, https://, ftp://, etc.)
        if (preg_match('/[a-z]{2,10}:\/\//i', $value)) {
            $fail('Поле :attribute не должно содержать ссылок или URL-адресов.');

            return;
        }

        // 2. Detect messengers & social links
        $socialRegex = '/\b(t\.me|telegram\.me|vk\.com|vk\.cc|instagram\.com|instagr\.am|discord\.gg|discord\.com\/invite|wa\.me|bit\.ly|x\.com|t\.co)(\/|\b|$)/ui';
        if (preg_match($socialRegex, $value)) {
            $fail('Поле :attribute не должно содержать ссылок на мессенджеры и социальные сети.');

            return;
        }

        // 3. Detect common domain extensions with word boundaries or paths
        $domainRegex = '/\b[a-z0-9\-_а-яё]+\.(ru|com|net|org|io|me|xyz|app|site|online|biz|info|top|dev|su|by|kz|ua|cc|co|tv|fm|ai|tech|store|pro|link|ly|рф|онлайн|gg)\b/ui';
        if (preg_match($domainRegex, $value)) {
            $fail('Поле :attribute не должно содержать внешних ссылок и доменов.');

            return;
        }

        // 4. Detect IPv4 addresses
        if (preg_match('/\b\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b/', $value)) {
            $fail('Поле :attribute не должно содержать IP-адресов.');

            return;
        }

        // 5. Detect social handles (@username)
        if (preg_match('/(?<!\w)@[a-z0-9_\.]{3,}/i', $value)) {
            $fail('Поле :attribute не должно содержать контактов или упоминаний аккаунтов (@username).');

            return;
        }

        // 6. Detect email addresses including simple obfuscations (e.g. name [at] domain . ru)
        $emailRegex = '/[a-z0-9._%+\-]+\s*(?:@|\[at\]|\(at\)|\sсобака\s)\s*[a-z0-9.\-]+\s*(?:\.|\s*\[dot\]\s*|\s*точка\s)\s*(ru|com|net|org|io|me|info|biz|by|kz|ua|рф)\b/ui';
        if (preg_match($emailRegex, $value)) {
            $fail('Поле :attribute не должно содержать email-адресов или личных контактов (п. 2.9 Правил).');

            return;
        }

        // 7. Detect Russian / international phone numbers (10-12 digits, formatted or plain)
        if (preg_match('/(?<!\d)(?:\+7|8|7)[\s\-().]*(?:\d[\s\-().]*){9}\d(?!\d)/u', $value)) {
            $fail('Поле :attribute не должно содержать номеров телефонов (п. 2.9 Правил).');

            return;
        }

        // 8. Detect messenger contact prefixes (e.g. tg:, telegram:, тг:, whatsapp:, ватсап:, discord:)
        if (preg_match('/(?<![\p{L}\p{N}])(tg|telegram|телега|телеграм|тг|whatsapp|ватсап|вотсап|viber|вайбер|discord|дискорд)\s*[:=]\s*[^\s]{2,}/ui', $value)) {
            $fail('Поле :attribute не должно содержать личных контактов в мессенджерах (п. 2.9 Правил).');
        }
    }
}
