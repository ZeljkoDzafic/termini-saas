<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\View\Components\VideoEmbed;
use Illuminate\Contracts\View\View;

/** Public "How it works" page: steps with screenshots for clients and for businesses, product video, FAQ. */
final class HowItWorksController extends Controller
{
    private const array AUDIENCES = ['client', 'business'];

    public function __invoke(): View
    {
        $locale = app()->getLocale();
        $audiences = [];

        foreach (self::AUDIENCES as $audience) {
            /** @var array<int, array{title: string, text: string, alt: string}> $copy */
            $copy = trans("how_it_works.{$audience}.steps");
            /** @var array<int, array{name: string, width: int, height: int, widths?: list<int>, phone?: bool}|null> $images */
            $images = config("how_it_works.images.{$audience}", []);

            $steps = [];
            foreach ($copy as $i => $step) {
                $image = $images[$i] ?? null;
                $steps[] = $step + ['image' => $image === null ? null : $this->image($image)];
            }

            $audiences[$audience] = [
                'title' => trans("how_it_works.{$audience}.title"),
                'lead' => trans("how_it_works.{$audience}.lead"),
                'steps' => $steps,
            ];
        }

        $faq = [];
        foreach ([1, 2, 3, 4] as $n) {
            $faq[] = ['q' => __("ui.b2b_faq_{$n}_q"), 'a' => __("ui.b2b_faq_{$n}_a")];
        }
        foreach (trans('how_it_works.faq') as $item) {
            $faq[] = $item;
        }

        return view('public.how-it-works', ['audiences' => $audiences, 'locale' => $locale, 'video' => $this->video($locale), 'faq' => $faq]);
    }

    /**
     * @param  array{name: string, width: int, height: int, widths?: list<int>, phone?: bool}  $image
     * @return array{src: string, srcset: string, width: int, height: int, phone: bool}
     */
    private function image(array $image): array
    {
        $widths = $image['widths'] ?? [1280, 640];
        rsort($widths);

        return [
            'src' => asset("brand/how-it-works/{$image['name']}-{$widths[0]}.webp"),
            'srcset' => implode(', ', array_map(fn (int $w): string => asset("brand/how-it-works/{$image['name']}-{$w}.webp")." {$w}w", $widths)),
            'width' => $image['width'],
            'height' => $image['height'],
            'phone' => (bool) ($image['phone'] ?? false),
        ];
    }

    /**
     * The product video for the current locale. The site locale is mapped to a video language (bs, hr and
     * sr-Cyrl use sr); an unknown locale uses the fallback language. No valid ID means "video soon".
     *
     * @return array{provider: string, id: ?string, lang: string, poster: ?string, poster_width: int, poster_height: int, transcript: ?string, music: string}
     */
    private function video(string $locale): array
    {
        /** @var array<string, mixed> $config */
        $config = config('how_it_works.video');
        $provider = is_string($config['provider'] ?? null) ? $config['provider'] : VideoEmbed::WISTIA;
        $lang = $config['locale_map'][$locale] ?? $config['fallback'] ?? 'en';
        $id = $config['ids'][$lang] ?? null;
        $id = is_string($id) && VideoEmbed::isValidId($id, $provider) ? $id : null;
        $transcript = $config['transcript'] ?? null;

        return [
            'provider' => $provider,
            'id' => $id,
            'lang' => $lang,
            'poster' => $id === null ? null : asset("brand/video/{$config['product']}-{$lang}-poster.jpg"),
            'poster_width' => (int) ($config['poster']['width'] ?? 960),
            'poster_height' => (int) ($config['poster']['height'] ?? 540),
            'transcript' => is_string($transcript) && $transcript !== '' ? $transcript : null,
            'music' => (string) ($config['music'] ?? ''),
        ];
    }
}
