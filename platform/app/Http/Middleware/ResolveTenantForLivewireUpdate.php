<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Tenant kontekst za Livewire `/livewire/update` zahtjeve iz Practice panela (akcija u tabeli,
 * paginacija, filter, lijeno ucitan widget, validacija forme).
 *
 * ZASTO NE persistent middleware: Livewire persistent middleware izvrsava kroz pipeline sa
 * PRAZNOM destinacijom (Livewire\Mechanisms\PersistentMiddleware -> Utils::applyMiddleware), a
 * komponentu pokrece TEK POSLIJE. ResolveTenant otvara transakciju (RLS varijabla je
 * transakciono-lokalna) i u `finally` brise TenantContext — u persistent rezimu bi to sve bilo
 * zatvoreno prije nego sto komponenta procita ijedan red. Rezultat je bio da je SVAKA
 * interakcija u panelu pucala sa MissingTenantContextException (nalaz spec 002).
 *
 * Ovaj middleware stoji na samoj update ruti (AppServiceProvider::registerLivewireUpdateRoute),
 * pa ResolveTenant stvarno OBUHVATA izvrsavanje komponente: ista provjera clanstva, ista
 * transakcija, ista RLS varijabla, isto ciscenje u `finally` kao za obican HTTP zahtjev panela.
 *
 * Primjenjuje se samo kad originalna ruta stranice (snapshot memo.path + memo.method, isto pravilo
 * koje Livewire koristi za persistent middleware) i sama ima ResolveTenant. Tako login i reset
 * lozinke panela (gost, bez tenanta) rade, a svaka zasticena stranica panela dobija kontekst.
 * Putanju salje klijent, ali to ne otvara rupu: ako je lazna i ResolveTenant se preskoci,
 * tenant-scoped model baca MissingTenantContextException (fail-closed); ako lazno tvrdi zasticenu
 * stranicu, ResolveTenant trazi aktivno clanstvo kao i inace.
 */
final class ResolveTenantForLivewireUpdate
{
    public function __construct(
        private readonly ResolveTenant $resolveTenant,
        private readonly RequireTenant $requireTenant,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->originatesFromTenantRoute($request)) {
            return $next($request);
        }

        return $this->resolveTenant->handle(
            $request,
            fn (Request $inner): Response => $this->requireTenant->handle($inner, $next),
        );
    }

    private function originatesFromTenantRoute(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components)) {
            return false;
        }

        foreach ($components as $component) {
            $snapshot = is_array($component) ? ($component['snapshot'] ?? null) : null;
            $decoded = is_string($snapshot) ? json_decode($snapshot, true) : null;
            $memo = is_array($decoded) && is_array($decoded['memo'] ?? null) ? $decoded['memo'] : [];
            $path = $memo['path'] ?? null;
            $method = $memo['method'] ?? 'GET';

            if (is_string($path) && is_string($method) && $this->routeUsesResolveTenant($path, $method)) {
                return true;
            }
        }

        return false;
    }

    private function routeUsesResolveTenant(string $path, string $method): bool
    {
        try {
            $route = Route::getRoutes()->match(Request::create('/'.ltrim($path, '/'), $method));
        } catch (NotFoundHttpException|MethodNotAllowedHttpException) {
            return false;
        }

        return in_array(ResolveTenant::class, Route::gatherRouteMiddleware($route), true);
    }
}
