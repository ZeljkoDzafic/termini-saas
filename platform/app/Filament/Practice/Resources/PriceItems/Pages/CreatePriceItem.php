<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\PriceItems\Pages;

use App\Domain\Billing\Exceptions\InvalidPriceItemException;
use App\Domain\Billing\PriceItemService;
use App\Filament\Practice\Resources\PriceItems\PriceItemResource;
use App\Filament\Practice\Resources\PriceItems\Schemas\PriceItemForm;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Organization;
use App\Support\Tenancy\TenantContext;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Kreiranje ISKLJUCIVO kroz PriceItemService::create() (validacija kombinacije tipa i iznosa).
 */
class CreatePriceItem extends CreateRecord
{
    protected static string $resource = PriceItemResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $organization = Organization::query()->findOrFail(app(TenantContext::class)->id());

        try {
            return app(PriceItemService::class)->create($organization, PriceItemForm::normalize($data));
        } catch (InvalidPriceItemException) {
            Notification::make()->title(PracticeLang::t('practice.billing.notifications.failed'))->danger()->send();

            throw new Halt;
        }
    }
}
