<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a `frame-src` with only the player hosts the page actually rendered: youtube-nocookie.com for
 * YouTube, fast.wistia.net for Wistia (the component records each provider it used as a request
 * attribute). Wistia needs no other directive on the embedding page: its scripts, media and
 * telemetry (fast.wistia.com, embed-cloudfront.wistia.com, distillery/pipedream.wistia.com) load
 * inside the iframe, whose own document is not governed by this page's policy. Pages without a
 * video get no Content-Security-Policy from this middleware. An existing policy is extended, never
 * replaced, and only when it has no frame-src of its own.
 */
class VideoEmbedCsp
{
    public const ATTRIBUTE = 'video_embed_used';

    public const HOSTS = [
        'youtube' => 'https://www.youtube-nocookie.com',
        'wistia' => 'https://fast.wistia.net',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $used = $request->attributes->get(self::ATTRIBUTE);
        if (! is_array($used)) {
            return $response;
        }

        $hosts = array_values(array_intersect_key(self::HOSTS, array_filter($used)));
        if ($hosts === []) {
            return $response;
        }
        $frameSrc = 'frame-src '.implode(' ', $hosts);

        $existing = $response->headers->get('Content-Security-Policy');
        if ($existing === null || trim($existing) === '') {
            $response->headers->set('Content-Security-Policy', $frameSrc);
        } elseif (! str_contains($existing, 'frame-src')) {
            $response->headers->set('Content-Security-Policy', rtrim($existing, "; \t").'; '.$frameSrc);
        }

        return $response;
    }
}
