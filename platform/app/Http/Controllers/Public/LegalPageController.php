<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\DataRequestMail;
use App\Support\Legal\Cookies;
use App\Support\Legal\LegalPages;
use App\Support\Legal\Subprocessors;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** Javne pravne stranice (docs/LEGAL.md). Tekst je u lang/legal.php; tabele se generišu iz konfiguracije. */
final class LegalPageController extends Controller
{
    public function show(string $page): View
    {
        abort_unless(array_key_exists($page, LegalPages::PATHS), 404);

        return view('public.legal.show', [
            'page' => $page,
            'params' => LegalPages::params(),
            'processors' => Subprocessors::active(),
            'cookies' => Cookies::inventory(),
            'company' => (array) config('legal.company'),
            'canSend' => filled(config('legal.company.privacy_email')),
        ]);
    }

    public function submitRequest(Request $request): RedirectResponse
    {
        abort_unless(filled(config('legal.company.privacy_email')), 404);

        $data = $request->validate([
            'kind' => ['required', 'in:access,rectification,erasure,objection,other'],
            'name' => ['required', 'string', 'max:120'],
            'contact' => ['required', 'string', 'email', 'max:190'],
            'details' => ['required', 'string', 'max:2000'],
        ]);

        Mail::to((string) config('legal.company.privacy_email'))->send(new DataRequestMail($data['kind'], $data['name'], $data['contact'], $data['details']));

        return redirect()->route('legal.request')->with('legal_sent', true);
    }
}
