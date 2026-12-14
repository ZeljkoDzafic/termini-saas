<?php

namespace App\View\Components;

use App\Http\Middleware\VideoEmbedCsp;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Privacy-friendly video: a poster and a play button. The player iframe (YouTube nocookie or
 * Wistia) is created by public/brand/video-embed.js only after a click, so no request goes to the
 * provider before it. With no (or an invalid) ID it renders a "Video coming soon" box with no
 * iframe and no script.
 *
 * Usage: <x-video-embed provider="wistia" :id="$id" :title="$title" :poster="asset(...)" :credit="$text" lang="sr" />
 */
class VideoEmbed extends Component
{
    public const YOUTUBE = 'youtube';

    public const WISTIA = 'wistia';

    public const PROVIDERS = [self::YOUTUBE, self::WISTIA];

    public ?string $videoId;

    public string $provider;

    public function __construct(
        public string $title,
        ?string $id = null,
        public ?string $poster = null,
        public ?int $posterWidth = null,
        public ?int $posterHeight = null,
        public ?string $transcript = null,
        public string $lang = 'en',
        string $provider = self::YOUTUBE,
        public ?string $credit = null,
    ) {
        $this->provider = in_array($provider, self::PROVIDERS, true) ? $provider : self::YOUTUBE;
        $this->videoId = self::isValidId($id, $this->provider) ? $id : null;
    }

    /** YouTube IDs are 11 characters [A-Za-z0-9_-]; Wistia hashed IDs are 10 lowercase alphanumerics. */
    public static function isValidId(?string $id, string $provider = self::YOUTUBE): bool
    {
        $pattern = $provider === self::WISTIA ? '/^[a-z0-9]{10}$/' : '/^[A-Za-z0-9_-]{11}$/';

        return $id !== null && preg_match($pattern, $id) === 1;
    }

    /** YouTube's hl parameter takes a two-letter language; sr-Cyrl falls back to sr. */
    public function hl(): string
    {
        return strtolower(explode('-', $this->lang)[0]);
    }

    /** Link used by the no-JavaScript fallback. */
    public function watchUrl(): string
    {
        return $this->provider === self::WISTIA
            ? 'https://fast.wistia.net/embed/iframe/'.$this->videoId
            : 'https://www.youtube.com/watch?v='.$this->videoId;
    }

    public function render(): View
    {
        if ($this->videoId !== null) {
            $used = request()->attributes->get(VideoEmbedCsp::ATTRIBUTE);
            $used = is_array($used) ? $used : [];
            $used[$this->provider] = true;
            request()->attributes->set(VideoEmbedCsp::ATTRIBUTE, $used);
        }

        return view('components.video-embed');
    }
}
