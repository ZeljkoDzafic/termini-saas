<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Models\Location;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Samoprijava novog pacijenta (spec 002 PX-16). Otvara se SAMO potpisanim linkom iz QR koda
 * lokacije (ruta nosi `signed`); lokacija se zakljucava pri mount-u, pa Livewire update ne moze
 * promijeniti ordinaciju kojoj zahtjev ide.
 */
#[Layout('components.layouts.public')]
class PatientIntakeForm extends Component
{
    #[Locked]
    public string $locationId = '';

    public string $name = '';

    public string $dateOfBirth = '';

    public string $contact = '';

    public string $reason = '';

    public string $allergies = '';

    public string $medications = '';

    /** @var list<string> */
    public array $conditions = [];

    public bool $pregnant = false;

    public string $notes = '';

    public bool $privacy = false;

    public string $website = '';

    public bool $done = false;

    public ?string $error = null;

    public function mount(string $location): void
    {
        $this->locationId = $this->location($location)->id;
    }

    public function submit(): void
    {
        $this->error = null;

        if ($this->website !== '') {
            $this->done = true;

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'dateOfBirth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'contact' => ['required', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:500'],
            'allergies' => ['nullable', 'string', 'max:500'],
            'medications' => ['nullable', 'string', 'max:500'],
            'conditions' => ['array'],
            'conditions.*' => ['in:'.implode(',', PatientIntakeService::CONDITIONS)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'privacy' => ['accepted'],
        ]);

        $key = 'patient-intake|'.(request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = __('ui.book_too_many');

            return;
        }

        RateLimiter::hit($key, 3600);

        app(PatientIntakeService::class)->submit($this->location($this->locationId), trim($this->name), $this->dateOfBirth, trim($this->contact), [
            'reason' => trim($this->reason),
            'allergies' => trim($this->allergies),
            'medications' => trim($this->medications),
            'conditions' => array_values(array_intersect($this->conditions, PatientIntakeService::CONDITIONS)),
            'pregnant' => $this->pregnant,
            'notes' => trim($this->notes),
        ]);

        $this->reset(['name', 'dateOfBirth', 'contact', 'reason', 'allergies', 'medications', 'conditions', 'pregnant', 'notes', 'privacy']);
        $this->done = true;
    }

    public function again(): void
    {
        $this->done = false;
    }

    public function render(): View
    {
        return view('livewire.public.patient-intake', [
            'location' => $this->location($this->locationId),
            'conditionOptions' => PatientIntakeService::CONDITIONS,
        ]);
    }

    private function location(string $id): Location
    {
        $location = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? Location::withoutTenantScope()->whereKey($id)->where('active', true)->first() : null;

        if (! $location instanceof Location) {
            throw new NotFoundHttpException;
        }

        return $location;
    }
}
