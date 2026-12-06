<?php

declare(strict_types=1);

namespace App\Domain\Help;

use Illuminate\Support\Str;

/**
 * Uputstva za ordinacije (spec 002 PX-22): markdown u resources/help/{jezik}. Bosanski je
 * referenca; jezik bez prevoda pada na bosanski (en ima svoj prevod).
 *
 * @phpstan-type Article array{slug: string, title: string, body: string, html: string}
 */
final class HelpCenter
{
    /**
     * @return list<Article>
     */
    public function articles(?string $locale = null): array
    {
        $dir = resource_path('help/'.($locale ?? self::helpLocale()));

        if (! is_dir($dir)) {
            $dir = resource_path('help/bs');
        }

        $articles = [];

        foreach (glob($dir.'/*.md') ?: [] as $file) {
            $raw = (string) file_get_contents($file);
            $title = trim((string) Str::of($raw)->before("\n")->after('# '));
            $body = trim((string) Str::of($raw)->after("\n"));
            $articles[] = ['slug' => basename($file, '.md'), 'title' => $title, 'body' => $body, 'html' => Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false])];
        }

        usort($articles, fn (array $a, array $b): int => strcmp($a['title'], $b['title']));

        return $articles;
    }

    /**
     * Najrelevantnija uputstva za pitanje (jednostavno bodovanje po rijecima, bez dijakritike).
     *
     * @return list<Article>
     */
    public function search(string $query, int $limit = 3): array
    {
        $terms = array_values(array_filter(preg_split('/\W+/u', self::fold($query)) ?: [], fn (string $t): bool => mb_strlen($t) >= 3));

        if ($terms === []) {
            return [];
        }

        $scored = [];

        foreach ($this->articles() as $article) {
            $haystack = self::fold($article['title'].' '.$article['title'].' '.$article['body']);
            $score = 0;

            foreach ($terms as $term) {
                $score += substr_count($haystack, mb_substr($term, 0, max(4, mb_strlen($term) - 2)));
            }

            if ($score > 0) {
                $scored[] = [$score, $article];
            }
        }

        usort($scored, fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_map(fn (array $s): array => $s[1], array_slice($scored, 0, $limit));
    }

    public static function helpLocale(): string
    {
        return app()->getLocale() === 'en' ? 'en' : 'bs';
    }

    private static function fold(string $text): string
    {
        return mb_strtolower(strtr($text, ['č' => 'c', 'ć' => 'c', 'ž' => 'z', 'š' => 's', 'đ' => 'dj', 'Č' => 'c', 'Ć' => 'c', 'Ž' => 'z', 'Š' => 's', 'Đ' => 'dj']));
    }
}
