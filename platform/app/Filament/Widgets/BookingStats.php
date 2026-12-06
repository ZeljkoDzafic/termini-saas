<?php

namespace App\Filament\Widgets;

use App\Models\Booking;
use App\Models\Client;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BookingStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $orgId = auth()->user()?->current_organization_id;

        $today = Booking::query()->where('organization_id', $orgId)->whereDate('starts_at', today())->whereIn('status', ['requested', 'confirmed'])->count();
        $upcoming = Booking::query()->where('organization_id', $orgId)->where('starts_at', '>=', now())->whereIn('status', ['requested', 'confirmed'])->count();
        $clients = Client::query()->where('organization_id', $orgId)->count();
        $revenue = (int) Booking::query()->where('organization_id', $orgId)->where('status', 'completed')->sum('price_cents_snapshot');

        return [
            Stat::make('Današnji termini', (string) $today),
            Stat::make('Predstojeći termini', (string) $upcoming),
            Stat::make('Klijenti', (string) $clients),
            Stat::make('Prihod (completed)', number_format($revenue / 100, 2).' BAM'),
        ];
    }
}
