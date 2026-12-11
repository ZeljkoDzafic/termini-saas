<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Privacy\AccountDeletionBlockedException;
use App\Domain\Privacy\AccountDeletionInvalidLinkException;
use App\Domain\Privacy\AccountDeletionService;
use App\Models\AccountDeletionRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Javna stranica zahtjeva za brisanje naloga. NIKAD ne otkriva postoji li adresa: `request` uvijek
 * vraca isti odgovor. Link iz poruke (potpisan, vremenski ogranicen) na GET samo prikazuje stranicu
 * (skeneri linkova ne smiju izvrsiti nista); stanje mijenja tek POST, i to jednokratno.
 */
final class AccountDeletionController
{
    public function form(): View
    {
        return view('public.account-deletion', ['sent' => session()->has('account_deletion_sent')]);
    }

    public function request(Request $request, AccountDeletionService $service): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'max:254']]);

        $service->requestByEmail($request->string('email')->toString());

        // Isti odgovor za postojecu i nepostojecu adresu, bez obzira na ishod.
        return redirect()->route('account-deletion.form')->with('account_deletion_sent', true);
    }

    public function showConfirm(AccountDeletionRequest $deletionRequest): View
    {
        if ($deletionRequest->status !== AccountDeletionRequest::AWAITING) {
            return view('public.account-deletion-result', ['state' => 'invalid']);
        }

        return view('public.account-deletion-confirm', [
            'kind' => $deletionRequest->kind,
            'days' => AccountDeletionService::graceDays(),
        ]);
    }

    public function confirm(AccountDeletionRequest $deletionRequest, AccountDeletionService $service): View
    {
        try {
            $scheduled = $service->confirm($deletionRequest->id);
        } catch (AccountDeletionInvalidLinkException) {
            return view('public.account-deletion-result', ['state' => 'invalid']);
        } catch (AccountDeletionBlockedException $blocked) {
            return view('public.account-deletion-result', ['state' => 'blocked', 'reason' => $blocked->reason]);
        }

        return view('public.account-deletion-result', [
            'state' => 'scheduled',
            'date' => $scheduled->scheduled_for?->timezone(config()->string('app.display_timezone', 'UTC'))->format('d.m.Y.'),
        ]);
    }

    public function showCancel(AccountDeletionRequest $deletionRequest): View
    {
        if ($deletionRequest->status !== AccountDeletionRequest::SCHEDULED) {
            return view('public.account-deletion-result', ['state' => 'invalid']);
        }

        return view('public.account-deletion-cancel');
    }

    public function cancel(AccountDeletionRequest $deletionRequest, AccountDeletionService $service): View
    {
        return view('public.account-deletion-result', [
            'state' => $service->cancel($deletionRequest->id) ? 'cancelled' : 'invalid',
        ]);
    }
}
