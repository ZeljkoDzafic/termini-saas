<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetUiLocale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ručna promjena jezika interfejsa (FR-011).
 *
 * `SetUiLocale` je i ranije čitao `session('ui_locale')` kao drugi izvor po redu — samo što
 * nijedna stranica nije imala način da tu vrijednost postavi, pa je gost bio zaključan na ono
 * što mu je browser slao u `Accept-Language`. Posjetilac iz dijaspore sa engleskim sistemom nije
 * imao nikakav način da pređe na srpski.
 *
 * POST, ne GET: promjena jezika mijenja stanje sesije. Sa GET linkom bi svaki crawler koji prođe
 * kroz prekidač mijenjao jezik, a i prefetch u browseru bi to radio bez namjere korisnika.
 */
final class LocaleController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        /** @var array{locale: string} $data */
        $data = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', SetUiLocale::selectable())],
        ]);

        $request->session()->put('ui_locale', $data['locale']);

        // Prijavljenom korisniku `users.locale` ima prednost nad sesijom (vidi SetUiLocale), pa
        // bi bez ovoga prekidač njemu izgledao pokvareno: klikne jezik, stranica se osvježi, a
        // jezik ostane isti. Izbor se zato pamti na nalogu i vrijedi na svakom uređaju.
        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['locale' => $data['locale']])->save();
        }

        $pitch = PitchPageController::localizedBack((string) url()->previous(), $data['locale']);

        return $pitch !== null ? redirect()->to($pitch) : back();
    }
}
