<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Genre names. The provider's series genres are TMDB names in several languages ("Drame", "Komödie", "драма");
 * canonical() folds them to English so each genre page collects all of them.
 */
class Genres
{
    private const SYNONYMS = [
        'Drama' => ['drame', 'dram', 'dramma', 'drama', 'драма', 'דרמה', 'دراما'],
        'Comedy' => ['comédie', 'comedie', 'komödie', 'komedi', 'commedia', 'comedia', 'комедия', 'קומדיה', 'كوميديا'],
        'Crime' => ['krimi', 'suç', 'crimine', 'crimen', 'криминал', 'جريمة'],
        'Mystery' => ['mystère', 'mystere', 'gizem', 'mistero', 'misterio', 'детектив'],
        'Documentary' => ['documentaire', 'belgesel', 'dokumentarfilm', 'documentario', 'documental', 'документальный', 'وثائقي'],
        'Family' => ['familial', 'aile', 'famiglia', 'familie', 'семейный', 'عائلي'],
        'Animation' => ['animazione', 'animasyon', 'animación', 'мультфильм', 'رسوم متحركة'],
        'Kids' => ['enfants', 'çocuklar', 'kinder', 'bambini', 'أطفال'],
        'Sci-Fi & Fantasy' => ['science-fiction & fantastique', 'bilim kurgu & fantazi', 'sci-fi & fantasy'],
        'Action & Adventure' => ['aksiyon & macera', 'action & aventure', 'action & abenteuer', 'action & adventure'],
        'War & Politics' => ['guerre & politique', 'savaş & politik', 'krieg & politik'],
        'Reality' => ['téléréalité', 'gerçeklik', 'reality'],
        'Romance' => ['romantique', 'romantik', 'romantico', 'رومانسي'],
        'Thriller' => ['suspense', 'gerilim', 'триллер', 'إثارة'],
        'History' => ['histoire', 'tarih', 'storia', 'historie', 'تاريخي'],
        'Western' => ['vahşi batı'],
        'Soap' => ['feuilleton', 'pembe dizi'],
        'Talk' => ['talk-show', 'talk show'],
        'News' => ['actualités', 'haber', 'nachrichten'],
    ];

    /** @var array<string, string>|null lowercased synonym -> English */
    private static ?array $map = null;

    /**
     * "Crime / Drame, Mystère" -> ["Crime", "Drama", "Mystery"]
     *
     * @return list<string>
     */
    public static function split(?string $text): array
    {
        $names = [];
        foreach (preg_split('#\s*[/,|،]\s*#u', (string) $text, -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            $name = self::canonical($raw);
            if ($name !== '' && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    public static function canonical(string $name): string
    {
        $name = trim($name);
        self::$map ??= collect(self::SYNONYMS)
            ->flatMap(fn ($synonyms, $english) => array_fill_keys(array_map('mb_strtolower', $synonyms), $english))
            ->all();

        return self::$map[mb_strtolower($name)] ?? $name;
    }

    /** "Sci-Fi & Fantasy" -> "sci-fi-and-fantasy" (non-Latin names get a stable hash) */
    public static function slug(string $name): string
    {
        $slug = Str::slug(str_replace('&', ' and ', $name));

        return $slug !== '' ? $slug : 'g-'.substr(md5($name), 0, 8);
    }
}
