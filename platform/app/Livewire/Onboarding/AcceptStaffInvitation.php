<?php

declare(strict_types=1);

namespace App\Livewire\Onboarding;

use App\Domain\Onboarding\SignupException;
use App\Domain\Onboarding\StaffInvitationService;
use App\Models\Organization;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Support\Authorization\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Prihvatanje pozivnice u tim ordinacije. Novi korisnik postavlja lozinku; postojeci se prijavljuje
 * istim emailom i prihvata jednim klikom.
 */
#[Layout('components.layouts.public')]
class AcceptStaffInvitation extends Component
{
    #[Locked]
    public string $organization = '';

    #[Locked]
    public string $token = '';

    public string $display_name = '';

    public string $password = '';

    public ?string $error = null;

    public function mount(string $organization, string $token): void
    {
        $this->organization = $organization;
        $this->token = $token;
    }

    public function accept(StaffInvitationService $invitations): mixed
    {
        $invitation = $invitations->findOpen($this->organization, $this->token);
        abort_unless($invitation instanceof StaffInvitation, 404);
        $signedIn = Auth::user() instanceof User ? Auth::user() : null;

        if ($signedIn === null && ! User::query()->where('email', $invitation->email)->exists()) {
            $this->validate(['password' => ['required', 'string', 'min:10', 'max:200']]);
        }

        if ($invitation->role === Role::Dentist->value && $invitation->display_name === null) {
            $this->validate(['display_name' => ['required', 'string', 'min:3', 'max:120']]);
        }

        try {
            $user = $invitations->accept($this->organization, $this->token, $signedIn, $this->password !== '' ? $this->password : null, $this->display_name !== '' ? $this->display_name : null);
        } catch (SignupException $e) {
            $this->error = __('signup.invite_error_'.$e->reason);

            return null;
        }

        Auth::guard('web')->login($user);
        session()->regenerate();
        session()->put('active_organization_id', $this->organization);

        return redirect('/practice');
    }

    public function render(StaffInvitationService $invitations): View
    {
        $invitation = $invitations->findOpen($this->organization, $this->token);
        $user = Auth::user();

        $view = view('livewire.onboarding.accept-staff-invitation', [
            'invitation' => $invitation,
            'practice' => $invitation instanceof StaffInvitation ? Organization::query()->find($invitation->organization_id)?->public_name : null,
            'existingAccount' => $invitation instanceof StaffInvitation && User::query()->where('email', $invitation->email)->exists(),
            'signedInAs' => $user instanceof User ? $user->email : null,
        ]);
        $titled = $view->title(__('signup.invite_title'));

        return $titled instanceof View ? $titled : $view;
    }
}
