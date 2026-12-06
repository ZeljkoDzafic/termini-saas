<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Domain\Directory\Languages\Transliterator;
use App\Domain\Directory\Search\Coordinates;
use App\Domain\Emergency\EmergencyResponse;
use App\Domain\Emergency\EmergencyRouter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Javna, neautentikovana Livewire stranica za hitnu pomoć (Ustav §8 — telefon prije bilo kakvog
 * booking koraka, bez izuzetka). Ista logika kao
 * App\Http\Controllers\Public\EmergencyNearbyController (JSON API): grad je ravnopravna
 * alternativa GPS-u, a bez ijednog od to dvoje se odmah prikazuje telefon bez upita nad bazom.
 * Gradsko razrješavanje u koordinate je namjerno duplirano ovdje (isti upit) umjesto dijeljeno sa
 * kontrolerom — mala je i stabilna, izdvajanje u zaseban servis nije opravdano za ovaj obim.
 */
final class EmergencyNearby extends Component
{
    public string $city = '';

    public ?float $lat = null;

    public ?float $lng = null;

    public function useMyLocation(float $lat, float $lng): void
    {
        $this->lat = $lat;
        $this->lng = $lng;
        $this->city = '';
    }

    public function updatedCity(): void
    {
        if (trim($this->city) !== '') {
            $this->lat = null;
            $this->lng = null;
        }
    }

    #[Layout('components.layouts.public', ['title' => 'Hitna stomatološka pomoć'])]
    public function render(EmergencyRouter $router, Transliterator $transliterator): View
    {
        $origin = $this->resolveOrigin($transliterator);

        $response = $origin !== null
            ? $router->route($origin, redFlag: false)
            : new EmergencyResponse(
                emergencyNotice: EmergencyRouter::EMERGENCY_NOTICE,
                emergencyPhonePublic: $router->emergencyPhonePublic(),
                locations: [],
                radiusExpandedToKm: null,
            );

        return view('livewire.public.emergency-nearby', [
            'response' => $response,
            'searched' => $origin !== null,
        ]);
    }

    private function resolveOrigin(Transliterator $transliterator): ?Coordinates
    {
        if ($this->lat !== null && $this->lng !== null) {
            return new Coordinates($this->lat, $this->lng);
        }

        $city = trim($this->city);

        if ($city === '') {
            return null;
        }

        $normalized = $transliterator->isCyrillic($city) ? $transliterator->toLatin($city) : $city;

        /** @var object{latitude: string, longitude: string}|null $row */
        $row = DB::selectOne(
            <<<'SQL'
                SELECT latitude, longitude
                FROM locations
                WHERE city ILIKE ? AND geocode_status = 'geocoded' AND public_listed = true
                ORDER BY id ASC
                LIMIT 1
                SQL,
            [$normalized],
        );

        return $row !== null ? new Coordinates((float) $row->latitude, (float) $row->longitude) : null;
    }
}
