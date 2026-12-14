<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\ContactMessageMail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

/**
 * Public contact and support page. The form is offered only when an address is configured (CONTACT_EMAIL, else the imprint address LEGAL_COMPANY_EMAIL). Spam protection:
 * a honeypot field, a signed render timestamp (too fast or stale submissions are dropped silently) and the
 * `contact` rate limiter (route middleware). Messages are queued mail to the configured address.
 */
class ContactController extends Controller
{
    private const MIN_SECONDS = 3;

    private const MAX_SECONDS = 172800;

    public function show(): View
    {
        /** @var view-string $view */
        $view = 'public.contact';

        return view($view, [
            'enabled' => $this->address() !== null,
            'stamp' => Crypt::encryptString((string) now()->timestamp),
            'sent' => session('contact_sent') === true,
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        abort_if($this->address() === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
            'consent' => ['accepted'],
            'website' => ['nullable', 'max:0'],
            'stamp' => ['required', 'string'],
        ]);

        if ($this->looksLikeBot((string) $data['stamp'])) {
            // Same answer as a real submission: a bot learns nothing.
            return redirect()->route('contact')->with('contact_sent', true);
        }

        Mail::to($this->address())->queue(new ContactMessageMail(
            $data['name'],
            $data['email'],
            $data['message'],
            app()->getLocale(),
        ));

        return redirect()->route('contact')->with('contact_sent', true);
    }

    private function address(): ?string
    {
        foreach ([config('site.contact_email'), config('legal.company.email')] as $address) {
            if (is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL)) {
                return $address;
            }
        }

        return null;
    }

    private function looksLikeBot(string $stamp): bool
    {
        try {
            $age = now()->timestamp - (int) Crypt::decryptString($stamp);
        } catch (\Throwable) {
            return true;
        }

        return $age < self::MIN_SECONDS || $age > self::MAX_SECONDS;
    }
}
