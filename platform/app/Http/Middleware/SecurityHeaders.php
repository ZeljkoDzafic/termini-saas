<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Osnovna sigurnosna zaglavlja za sve odgovore (production readiness, spec 002 PX-19).
 *
 * - Nijedna stranica se ne smije ugraditi u tudji sajt (clickjacking na panel osoblja ili portal
 *   pacijenta). Widget za sajt ordinacije zato NE koristi iframe nego skriptu + novi tab.
 * - CSP namjerno postavlja samo `frame-ancestors`, `base-uri` i `object-src`: Livewire/Alpine
 *   koriste inline skripte, pa bi strogi script-src trazio nonce-ove kroz cijeli Filament.
 * - HSTS samo preko HTTPS-a u produkciji (lokalni http razvoj ga ne smije zapamtiti).
 */
final class SecurityHeaders
{
    /**
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);

        if (! $response instanceof Response) {
            return $response;
        }

        $headers = $response->headers;

        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'", false);
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), payment=(), geolocation=(self)', false);

        if ($request->isSecure() && app()->environment('production')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        return $response;
    }
}
