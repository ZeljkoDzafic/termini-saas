<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\CalendarSync\CalendarFeedTokenService;
use App\Domain\CalendarSync\ProviderIcsBuilder;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\CalendarFeedToken;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * ICS feed po pruzaocu iza tajnog, opozivog tokena: /kalendar/feed/{token}.ics. Bez sesije i bez
 * potpisa (kalendarski klijenti ne znaju za nas login); autorizaciju daje token, a sadrzaj je
 * ogranicen na termine biznisa koji je token izdao i minimizovan kao i potpisani feed (bez ikakvog
 * podatka klijenta). Nepoznat, opozvan ili pokvaren token daje isti 404.
 */
final class TokenCalendarFeedController
{
    private const int DAYS_BACK = 7;

    private const int DAYS_AHEAD = 90;

    public function __construct(private readonly CalendarFeedTokenService $tokens, private readonly ProviderIcsBuilder $builder) {}

    public function __invoke(string $token): Response
    {
        $body = $this->tokens->resolve($token, function (CalendarFeedToken $feed): string {
            $appointments = array_values(Appointment::query()
                ->with(['location', 'service'])
                ->where('provider_id', $feed->provider_id)
                ->where('status', AppointmentStatus::Confirmed->value)
                ->whereRaw('lower(slot) >= ?', [CarbonImmutable::now()->subDays(self::DAYS_BACK)->toIso8601String()])
                ->whereRaw('lower(slot) < ?', [CarbonImmutable::now()->addDays(self::DAYS_AHEAD)->toIso8601String()])
                ->orderByRaw('lower(slot)')
                ->get()
                ->all());

            return $this->builder->build($appointments, $feed->label);
        });

        abort_if($body === null, 404);

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Cache-Control' => 'private, max-age=300',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
