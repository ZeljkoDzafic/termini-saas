<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Marketplace\SlotDiscoveryService;
use App\Domain\Scheduling\PublicBookingService;
use App\Enums\BookingMode;
use App\Http\Controllers\Controller;
use App\Models\Location;
use App\Models\Service;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * T503 (tasks.md, spec.md US-09, `docs/agents/RECIPES.md` "Recept: novi javni endpoint"):
 * javno, neautentikovano otkrivanje SLOBODNIH termina za jednu lokaciju i uslugu.
 *
 * NAMJERNO bez "tenant"/"tenant.required" middleware-a — isti obrazac kao
 * PracticeSearchController: anoniman, cross-tenant javni upit. Lokacija se razrjesava preko
 * `withoutTenantScope()` sa EKSPLICITNIM filterom `public_listed = true`, a usluga preko
 * `withoutTenantScope()` sa EKSPLICITNIM filterom po `organization_id` te lokacije + `public =
 * true` + `booking_mode != staff_only` — nista sto nije javno izlistano ne moze uci u odgovor.
 *
 * Granica curenja (acceptance T503): sav izracun dostupnosti zivi u
 * SlotDiscoveryService::publicFreeSlots() (tanak sloj nad AvailabilityEngine) i vraca ISKLJUCIVO
 * agregiranu slobodu — start/end slobodnog slota, provider/location/service ID. Nikad broj
 * termina po klijentu, nikad appointment_id postojećih rezervacija, nikad lista iz
 * organization_patient_records. Zauzeti intervali uticu na odgovor samo tako sto se NE pojave
 * kao sloboda.
 *
 * Nepostojeca, sakrivena (public_listed=false) i tudja (druga organizacija) lokacija/usluga
 * vracaju ISTU 404 poruku — javni odgovor ne smije otkriti ni da li resurs postoji.
 */
final class SlotDiscoveryController extends Controller
{
    /**
     * Najveci dozvoljeni prozor pretrage — sprjecava da jedan anonimni zahtjev natjera engine
     * da racuna dostupnost za godinu dana unaprijed (zastita resursa, dopuna throttle:public).
     */
    private const MAX_RANGE_DAYS = 31;

    public function __construct(private readonly SlotDiscoveryService $slotDiscovery) {}

    public function index(Request $request): JsonResponse
    {
        // Samo dokumentovani parametri prolaze validaciju; svaki drugi query parametar se tiho
        // ignorise (Request::validate() vraca samo navedene kljuceve) — isti obrazac kao
        // PracticeSearchController.
        /**
         * @var array{
         *     location_id: string,
         *     service_id: string,
         *     variant_id?: string|null,
         *     from?: string|null,
         *     to?: string|null,
         * } $validated
         */
        $validated = $request->validate([
            'location_id' => ['required', 'uuid'],
            'service_id' => ['required', 'uuid'],
            'variant_id' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        [$from, $to] = $this->resolveRange($validated);

        $location = $this->resolvePublicLocation($validated['location_id']);
        $service = $location !== null ? $this->resolvePublicService($location, $validated['service_id']) : null;

        if ($location === null || $service === null) {
            // Ista poruka za sve slucajeve (nema lokacije, nije javna, usluga tudja/nejavna) —
            // javni endpoint ne smije otkriti da li ne-javni resurs postoji.
            return response()->json(['message' => 'Lokacija ili usluga nije javno dostupna.'], 404);
        }

        // Usluga sa varijantama traži izbor varijante (trajanje varijante određuje slobodne termine); bez izbora
        // 422, a nepoznata/neaktivna/tuđa varijanta je ista 404 kao nedostupna usluga.
        $variantId = $validated['variant_id'] ?? null;
        $variants = PublicBookingService::publicVariants($location, $service);

        if ($variants->isNotEmpty()) {
            if ($variantId === null) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Usluga ima varijante: variant_id je obavezan.'],
                ]);
            }

            $effective = PublicBookingService::publicEffectiveService($location, $service->id, $variantId);

            if (! $effective instanceof Service) {
                return response()->json(['message' => 'Lokacija ili usluga nije javno dostupna.'], 404);
            }

            $service = $effective;
        } elseif ($variantId !== null) {
            return response()->json(['message' => 'Lokacija ili usluga nije javno dostupna.'], 404);
        }

        return response()->json([
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'variant_id' => $variantId,
            'items' => $this->slotDiscovery->publicFreeSlots($location, $service, $from, $to),
        ]);
    }

    /**
     * @param  array{from?: string|null, to?: string|null}  $validated
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveRange(array $validated): array
    {
        $utc = new DateTimeZone('UTC');

        // Podrazumijevani prozor: narednih 7 dana — dovoljno za "prvi slobodan termin" prikaz
        // na javnom profilu, bez obaveze klijenta da salje from/to.
        // isset() sam iskljucuje i nepostojeci ključ i null vrijednost — dodatna "!== null"
        // provjera bi bila mrtav kod (PHPStan level max je prijavljuje kao always-true).
        $from = isset($validated['from'])
            ? CarbonImmutable::parse($validated['from'])->setTimezone($utc)
            : CarbonImmutable::now($utc);

        $to = isset($validated['to'])
            ? CarbonImmutable::parse($validated['to'])->setTimezone($utc)
            : $from->addDays(7);

        // Rucna provjera umjesto 'after:from' pravila jer 'to' mora biti poslije IZRACUNATOG
        // from (koji moze biti i podrazumijevani "sada"), ne samo poslije poslanog stringa.
        if (! $from->lessThan($to)) {
            throw ValidationException::withMessages([
                'to' => ['Polje to mora biti poslije polja from.'],
            ]);
        }

        if ($from->addDays(self::MAX_RANGE_DAYS)->lessThan($to)) {
            throw ValidationException::withMessages([
                'to' => [sprintf('Prozor pretrage ne smije biti duzi od %d dana.', self::MAX_RANGE_DAYS)],
            ]);
        }

        return [$from, $to];
    }

    private function resolvePublicLocation(string $locationId): ?Location
    {
        // withoutTenantScope() je namjeran (isti obrazac kao PracticeSearchController /
        // PublicProfileService): anonimni javni upit, TenantContext ovdje nikad nije postavljen.
        // Filter public_listed=true je jedina kapija javne vidljivosti lokacije.
        return Location::withoutTenantScope()
            ->where('id', $locationId)
            ->where('public_listed', true)
            ->first();
    }

    private function resolvePublicService(Location $location, string $serviceId): ?Service
    {
        // Usluga mora pripadati ISTOJ organizaciji kao lokacija (eksplicitan organization_id
        // filter — nema oslanjanja na global scope), biti oznacena kao javna i ne smije biti
        // staff_only (interni tok koji javni booking kanal nikad ne vidi).
        return Service::withoutTenantScope()
            ->where('id', $serviceId)
            ->where('organization_id', $location->organization_id)
            ->where('public', true)
            ->where('booking_mode', '!=', BookingMode::StaffOnly->value)
            ->first();
    }
}
