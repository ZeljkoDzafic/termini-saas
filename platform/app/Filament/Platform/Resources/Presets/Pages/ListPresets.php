<?php

declare(strict_types=1);

namespace App\Filament\Platform\Resources\Presets\Pages;

use App\Domain\Presets\PresetLang;
use App\Domain\Presets\PresetRegistry;
use App\Filament\Platform\Resources\Presets\PresetResource;
use App\Models\PresetFlag;
use Filament\Resources\Pages\ListRecords;

class ListPresets extends ListRecords
{
    protected static string $resource = PresetResource::class;

    public function mount(): void
    {
        // Svaki ugradjeni preset ima red u preset_flags (podrazumijevano ukljucen).
        foreach (app(PresetRegistry::class)->builtinKeys() as $key) {
            PresetFlag::query()->firstOrCreate(['preset_key' => $key], ['enabled' => true, 'updated_at' => now()]);
        }

        parent::mount();
    }

    public function getTitle(): string
    {
        return PresetLang::t('ui.platform_nav');
    }

    public function getSubheading(): string
    {
        return PresetLang::t('ui.platform_note');
    }
}
