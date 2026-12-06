<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Onboarding\SignupException;
use App\Domain\Onboarding\SignupService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Potvrda registracije iz emaila. GET samo prikazuje dugme, a nalog nastaje na POST: skeneri
 * linkova u mail klijentima otvaraju GET i ne smiju ni potrositi token ni napraviti nalog.
 */
final class SignupVerifyController
{
    public function show(string $token): View
    {
        return view('public.signup-verify', ['token' => $token, 'error' => null]);
    }

    public function store(Request $request, string $token, SignupService $signups): RedirectResponse|View
    {
        try {
            $result = $signups->complete($token);
        } catch (SignupException $e) {
            return view('public.signup-verify', ['token' => null, 'error' => $e->reason]);
        }

        Auth::guard('web')->login($result['user']);
        $request->session()->regenerate();

        if ($result['organization_id'] !== null) {
            $request->session()->put('active_organization_id', $result['organization_id']);

            return redirect('/practice');
        }

        return redirect()->route('patient.portal');
    }
}
