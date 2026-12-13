<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Clinical\Patient\PatientIntakeService;
use App\Domain\Forms\IntakeFormService;
use App\Models\Location;
use App\Support\Tenancy\CrossTenantAccess;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @phpstan-import-type Definition from IntakeFormService
 *
 * Samoprijava novog klijenta. Otvara se SAMO potpisanim linkom iz QR koda
 * lokacije (ruta nosi `signed`); lokacija se zaključava pri mount-u, pa Livewire update ne može
 * promijeniti biznis kojem zahtjev ide.
 */
#[Layout('components.layouts.public')]
class PatientIntakeForm extends Component
{
    #[Locked]
    public string $locationId = '';

    public string $name = '';

    public string $dateOfBirth = '';

    public string $contact = '';

    /** @var array<string, mixed> */
    public array $answers = [];

    /** @var array<string, mixed> */
    public array $consents = [];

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

        $definition = $this->definition();
        $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'dateOfBirth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'contact' => ['required', 'string', 'max:120'],
            'privacy' => ['accepted'],
            ...IntakeFormService::rules($definition),
        ]);

        $key = 'patient-intake|'.(request()->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = __('ui.book_too_many');

            return;
        }

        RateLimiter::hit($key, 3600);

        $consents = ['privacy' => __('ui.intake_privacy')];
        $answers = $this->answers;

        foreach ($definition['fields'] as $field) {
            if ($field['type'] === 'consent' && ($this->consents[$field['code']] ?? false) === true) {
                $consents[$field['scope'] ?? $field['code']] = $field['label'];
            }
        }

        // Zdravstveni odgovori se prihvataju samo uz saglasnost opsega `health` (i ako je klijent ostavio vrijednosti pa povukao saglasnost).
        $healthConsented = isset($consents['health']);

        foreach ($definition['fields'] as $field) {
            if ($field['health'] && ! $healthConsented) {
                unset($answers[$field['code']]);
            }
        }

        app(PatientIntakeService::class)->submitForm(
            $this->location($this->locationId),
            trim($this->name),
            $this->dateOfBirth !== '' ? $this->dateOfBirth : null,
            trim($this->contact),
            IntakeFormService::snapshot($definition, $answers),
            array_map(static fn (mixed $t): string => is_string($t) ? $t : '', $consents),
            app()->getLocale(),
        );

        $this->reset(['name', 'dateOfBirth', 'contact', 'answers', 'consents', 'privacy']);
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
            'definition' => $this->definition(),
        ]);
    }

    /**
     * @return Definition
     */
    private function definition(): array
    {
        $location = $this->location($this->locationId);

        return DB::transaction(function () use ($location): array {
            app(SetsPostgresTenantVariable::class)->set($location->organization_id);

            return app(TenantContext::class)->runFor($location->organization_id, fn (): array => app(IntakeFormService::class)->definition(app()->getLocale()));
        });
    }

    private function location(string $id): Location
    {
        $location = preg_match('/^[0-9a-f-]{36}$/i', $id) === 1 ? CrossTenantAccess::asPlatformAdmin(static fn (): ?Location => Location::withoutTenantScope()->whereKey($id)->where('active', true)->first()) : null;

        if (! $location instanceof Location) {
            throw new NotFoundHttpException;
        }

        return $location;
    }
}
