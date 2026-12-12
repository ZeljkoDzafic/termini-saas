<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Filament\Practice\Resources\Locations\LocationResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Zbirna stranica "Postavke biznisa" (spec 005 B03): postavke su i dalje na svojim stranicama (svaka ima vlastitu
 * autorizaciju), a ovdje su kartice sa linkovima, prikazane samo za stranice kojima korisnik smije pristupiti.
 */
class BusinessSettings extends Page
{
    protected string $view = 'filament.practice.pages.business-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?string $slug = 'postavke';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('settings_hub.title');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('settings_hub.title');
    }

    /**
     * @return list<array{key: string, url: string, icon: string, title: string, description: string}>
     */
    public function cards(): array
    {
        /** @var list<array{key: string, icon: string, url: callable(): string, allowed: callable(): bool}> $definitions */
        $definitions = [
            ['key' => 'locations', 'icon' => 'heroicon-o-map-pin', 'url' => fn (): string => LocationResource::getUrl('index'), 'allowed' => fn (): bool => LocationResource::canViewAny()],
            ['key' => 'profile', 'icon' => 'heroicon-o-globe-alt', 'url' => fn (): string => PublicProfile::getUrl(), 'allowed' => fn (): bool => PublicProfile::canAccess()],
            ['key' => 'crm', 'icon' => 'heroicon-o-heart', 'url' => fn (): string => CrmSettingsPage::getUrl(), 'allowed' => fn (): bool => CrmSettingsPage::canAccess()],
            ['key' => 'plan', 'icon' => 'heroicon-o-rectangle-stack', 'url' => fn (): string => PlanUsage::getUrl(), 'allowed' => fn (): bool => PlanUsage::canAccess()],
            ['key' => 'presets', 'icon' => 'heroicon-o-squares-2x2', 'url' => fn (): string => Presets::getUrl(), 'allowed' => fn (): bool => Presets::canAccess()],
            ['key' => 'api', 'icon' => 'heroicon-o-key', 'url' => fn (): string => ApiKeys::getUrl(), 'allowed' => fn (): bool => ApiKeys::canAccess()],
            ['key' => 'privacy', 'icon' => 'heroicon-o-shield-check', 'url' => fn (): string => DataPrivacy::getUrl(), 'allowed' => fn (): bool => DataPrivacy::canAccess()],
            ['key' => 'team', 'icon' => 'heroicon-o-users', 'url' => fn (): string => Team::getUrl(), 'allowed' => fn (): bool => Team::canAccess()],
        ];

        $cards = [];

        foreach ($definitions as $definition) {
            if (! ($definition['allowed'])()) {
                continue;
            }

            $cards[] = [
                'key' => $definition['key'],
                'url' => ($definition['url'])(),
                'icon' => $definition['icon'],
                'title' => PracticeLang::t('settings_hub.cards.'.$definition['key'].'.title'),
                'description' => PracticeLang::t('settings_hub.cards.'.$definition['key'].'.description'),
            ];
        }

        return $cards;
    }
}
