<?php

namespace App\Support;

/**
 * Helpers for provider title names such as "AR-EG: عيار ناري" or "FR: The Ark (2023) (US)".
 */
class TitleName
{
    /** Provider prefix like "FR", "AR-EG", "4K-AR" followed by a colon. */
    private const PREFIX = '/^([A-Z0-9]{2,4}(?:-[A-Z]{2,5})?)\s*:\s*/u';

    public static function prefix(?string $name): string
    {
        return preg_match(self::PREFIX, (string) $name, $m) ? $m[1] : '';
    }

    public static function strip(?string $name): string
    {
        return trim(preg_replace(self::PREFIX, '', (string) $name));
    }

    public static function hasArabic(?string $text): bool
    {
        return (bool) preg_match('/\p{Arabic}/u', (string) $text);
    }

    /**
     * Search key: lowercased, prefix removed, Arabic diacritics/tatweel removed,
     * alef/ta marbuta/alef maqsura folded, Latin accents removed.
     */
    public static function normalize(?string $text): string
    {
        $text = mb_strtolower(self::strip($text));
        $text = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $text);
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ة' => 'ه', 'ى' => 'ي',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'œ' => 'oe',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y', 'ß' => 'ss',
        ]);

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    /** First 4-digit year in parentheses, e.g. "Gunshot (2018)" -> "2018". */
    public static function year(?string $text): string
    {
        return preg_match('/\((\d{4})\)/', (string) $text, $m) ? $m[1] : '';
    }
}
