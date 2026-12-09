<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PriceItems\Pages;

use App\Domain\Billing\PriceItemService;
use App\Enums\PriceType;
use App\Filament\Practice\Resources\PriceItems\PriceItemResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Organization;
use App\Models\PriceItem;
use App\Support\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPriceItems extends ListRecords
{
    /**
     * Kljucevi u lang/<jezik>/practice.php `starter.items` — nazivi na jeziku osoblja koje ucitava.
     *
     * @var list<string>
     */
    public const array STARTER_ITEMS = [
        'consultation', 'haircut_women', 'haircut_men', 'beard', 'coloring', 'blowdry',
        'manicure', 'pedicure', 'gel_nails', 'facial', 'brows_lashes', 'waxing',
        'massage_30', 'massage_60', 'physio', 'personal_training',
    ];

    protected static string $resource = PriceItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('loadStarter')
                ->label(PracticeLang::t('practice.starter.load'))
                ->icon('heroicon-o-sparkles')
                ->color('gray')
                ->authorize('create', PriceItem::class)
                ->requiresConfirmation()
                ->modalDescription(PracticeLang::t('practice.starter.load_hint'))
                ->action(function (): void {
                    Notification::make()
                        ->title(PracticeLang::t('practice.starter.loaded', ['count' => self::loadStarter()]))
                        ->success()
                        ->send();
                }),
            CreateAction::make(),
        ];
    }

    /**
     * Spec 002 PX-11: standardne usluge kao stavke "nakon pregleda" (bez izmisljene cijene).
     * Ordinacija upisuje svoje cijene; postojeci nazivi se preskacu, pa je akcija idempotentna.
     */
    public static function loadStarter(): int
    {
        $organization = Organization::query()->findOrFail(app(TenantContext::class)->id());
        $existing = PriceItem::query()->pluck('name')->map(fn (mixed $n): string => is_string($n) ? mb_strtolower($n) : '')->all();
        $service = app(PriceItemService::class);
        $created = 0;

        foreach (self::STARTER_ITEMS as $key) {
            $name = PracticeLang::t('practice.starter.items.'.$key);

            if (in_array(mb_strtolower($name), $existing, true)) {
                continue;
            }

            $service->create($organization, ['name' => $name, 'price_type' => PriceType::EstimateAfterExam->value, 'currency' => 'BAM']);
            $created++;
        }

        return $created;
    }
}
