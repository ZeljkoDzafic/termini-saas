<?php

declare(strict_types=1);

namespace App\Domain\Help;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AI pomoc iz uputstava (spec 002 PX-22). Model dobija SAMO pitanje i nekoliko najblizih
 * uputstava; nema alata ni pristupa podacima ordinacije ili pacijenata (Ustav §1, §7). Ako
 * odgovor nije u uputstvima, kaze to. Bez API kljuca vraca null i stranica nudi samo pretragu.
 */
final class HelpAssistant
{
    public function __construct(private readonly HelpCenter $help) {}

    public static function enabled(): bool
    {
        $key = config('services.anthropic.key');

        return is_string($key) && $key !== '';
    }

    /**
     * @return array{answer: string, sources: list<string>}|null
     */
    public function answer(string $question): ?array
    {
        if (! self::enabled()) {
            return null;
        }

        $articles = $this->help->search($question, 3);

        if ($articles === []) {
            $articles = array_slice($this->help->articles(), 0, 3);
        }

        $context = implode("\n\n---\n\n", array_map(fn (array $a): string => '# '.$a['title']."\n".$a['body'], $articles));
        $language = HelpCenter::helpLocale() === 'en' ? 'English' : 'the language of the question (Bosnian, Serbian, Croatian, Slovenian or Macedonian)';

        $key = config('services.anthropic.key');
        $model = config('services.anthropic.help_model');

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'x-api-key' => is_string($key) ? $key : '',
                    'anthropic-version' => '2023-06-01',
                ])
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => is_string($model) && $model !== '' ? $model : 'claude-haiku-5-5',
                    'max_tokens' => 600,
                    'system' => "You are the help assistant of a dental practice management app. Answer ONLY from the help articles provided below. If the answer is not in them, say you do not know and suggest contacting support. Never give medical or clinical advice. Be brief and practical, use short steps. Answer in {$language}.\n\nHELP ARTICLES:\n".$context,
                    'messages' => [['role' => 'user', 'content' => mb_substr($question, 0, 500)]],
                ]);
        } catch (Throwable $e) {
            Log::warning('help.assistant_failed', ['exception' => $e::class]);

            return null;
        }

        $text = $response->json('content.0.text');

        if (! $response->successful() || ! is_string($text)) {
            Log::warning('help.assistant_failed', ['status' => $response->status()]);

            return null;
        }

        return ['answer' => trim($text), 'sources' => array_map(fn (array $a): string => $a['title'], $articles)];
    }
}
