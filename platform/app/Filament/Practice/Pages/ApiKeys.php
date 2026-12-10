<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Integration\ApiKeyService;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\ApiKey;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * API pristup ordinacije (PX-43): izdavanje, rotacija i opoziv API kljuceva. Samo vlasnik
 * (owner_admin). Tajna kljuca se prikazuje JEDNOM, odmah poslije izdavanja/rotacije, i nikad se ne
 * moze ponovo procitati (u bazi je samo SHA-256).
 */
class ApiKeys extends Page
{
    protected string $view = 'filament.practice.pages.api-keys';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Team;

    protected static ?string $slug = 'api-pristup';

    public ?string $revealedSecret = null;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('api_access.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('api_access.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label(PracticeLang::t('api_access.create'))
                ->icon('heroicon-o-plus')
                ->schema([
                    TextInput::make('name')->label(PracticeLang::t('api_access.name'))->required()->maxLength(80),
                    CheckboxList::make('scopes')
                        ->label(PracticeLang::t('api_access.scopes'))
                        ->options(collect(ApiKeyService::SCOPES)->mapWithKeys(fn (string $s): array => [$s => $s])->all())
                        ->default(ApiKeyService::SCOPES)
                        ->required(),
                    Select::make('lifetime')
                        ->label(PracticeLang::t('api_access.lifetime'))
                        ->options([30 => '30', 90 => '90', 180 => '180', 365 => '365'])
                        ->default(ApiKeyService::DEFAULT_LIFETIME_DAYS)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $user = $this->owner();
                    $issued = app(ApiKeyService::class)->issue(
                        is_string($data['name'] ?? null) ? $data['name'] : '',
                        is_array($data['scopes'] ?? null) ? array_values(array_filter($data['scopes'], 'is_string')) : [],
                        $user,
                        is_numeric($data['lifetime'] ?? null) ? (int) $data['lifetime'] : ApiKeyService::DEFAULT_LIFETIME_DAYS,
                    );
                    $this->revealedSecret = $issued['secret'];
                }),
        ];
    }

    public function rotate(string $id): void
    {
        $user = $this->owner();
        $this->revealedSecret = app(ApiKeyService::class)->rotate($this->keyOf($id), $user)['secret'];
    }

    public function revoke(string $id): void
    {
        $user = $this->owner();
        app(ApiKeyService::class)->revoke($this->keyOf($id), $user);
        Notification::make()->title(PracticeLang::t('api_access.revoked'))->success()->send();
    }

    public function dismissSecret(): void
    {
        $this->revealedSecret = null;
    }

    private function owner(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User && self::canAccess(), 403);

        return $user;
    }

    private function keyOf(string $id): ApiKey
    {
        // Treci sloj izolacije (AGENTS.md): eksplicitan organization_id uz tenant scope i RLS.
        return ApiKey::query()->where('organization_id', app(TenantContext::class)->id())->findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'keys' => ApiKey::query()->orderByDesc('created_at')->get(),
            'docsUrl' => route('public.api-docs'),
        ];
    }
}
