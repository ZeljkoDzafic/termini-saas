<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Provider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * Operativni ulaz za ICS feed (docs/product/MOBILE-STRATEGY.md Faza 1) dok Filament UI za ovo
 * ne postoji: osoblje generise potpisan URL i preda ga zubaru, koji ga doda u Google/Apple/
 * Outlook kao kalendarsku pretplatu ("From URL" / "Subscribe to calendar").
 *
 * URL je STABILAN (bez isteka — pretplata mora zivjeti mjesecima) i vezan potpisom za provider
 * ID. Opoziv pojedinacnog URL-a ne postoji: jedini opoziv je rotacija APP_KEY (koja obara SVE
 * potpisane URL-ove i trazi ponovnu enkripciju *_enc kolona) — zato URL tretirati kao tajnu i
 * dijeliti direktno sa zubarom, nikad javno.
 */
final class GenerateCalendarFeedLink extends Command
{
    protected $signature = 'calendar:feed-link {provider_id : UUID reda iz providers}';

    protected $description = 'Generise potpisan ICS feed URL za providera (Google/Apple/Outlook pretplata)';

    public function handle(): int
    {
        // Obavezan pozicioni argument bez default vrijednosti — console kernel garantuje string.
        $provider = Provider::query()->find($this->argument('provider_id'));

        if ($provider === null) {
            $this->error('Nepostojeci provider_id.');

            return self::FAILURE;
        }

        $url = URL::signedRoute('calendar.provider', ['provider' => $provider->id]);

        $this->info('ICS feed za: '.$provider->display_name);
        $this->line($url);
        $this->newLine();
        $this->comment('Dodaje se u kalendar kao pretplata na URL. URL tretirati kao tajnu — opoziv je moguc samo rotacijom APP_KEY.');

        return self::SUCCESS;
    }
}
