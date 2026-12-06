<?php

namespace App\Filament\Pages;

use App\Models\Organization;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

class OrganizationSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Postavke biznisa';

    protected static ?string $title = 'Postavke biznisa';

    protected string $view = 'filament.pages.organization-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(): void
    {
        $org = $this->org();
        $this->form->fill([
            'name' => $org->name,
            'slug' => $org->slug,
            'timezone' => $org->timezone,
            'booking_min_notice_minutes' => $org->booking_min_notice_minutes,
            'booking_max_advance_days' => $org->booking_max_advance_days,
            'cancel_min_notice_minutes' => $org->cancel_min_notice_minutes,
            'status' => $org->status,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                TextInput::make('name')->label('Naziv biznisa')->required()->maxLength(120),
                TextInput::make('slug')->label('Slug (javni link)')->required()->maxLength(120)->helperText('Javni URL: /b/{slug}'),
                TextInput::make('timezone')->label('Timezone')->required()->default('Europe/Sarajevo'),
                TextInput::make('booking_min_notice_minutes')->label('Min. najava prije termina (min)')->numeric()->minValue(0)->default(0),
                TextInput::make('booking_max_advance_days')->label('Max. unaprijed (dana)')->numeric()->minValue(1)->default(365),
                TextInput::make('cancel_min_notice_minutes')->label('Min. najava za otkazivanje (min)')->numeric()->minValue(0)->default(0),
                Select::make('status')->options(['active' => 'Aktivan', 'draft' => 'Draft', 'suspended' => 'Suspendovan'])->required(),
            ]);
    }

    public function save(): void
    {
        $org = $this->org();
        $data = $this->form->getState();

        $org->update($data);

        Notification::make()->title('Postavke sačuvane.')->success()->send();
    }

    private function org(): Organization
    {
        $orgId = auth()->user()?->current_organization_id;
        abort_unless($orgId, 403);

        return Organization::query()->findOrFail($orgId);
    }
}
