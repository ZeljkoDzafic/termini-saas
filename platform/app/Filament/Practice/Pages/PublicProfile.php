<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Directory\Media\PracticeMediaService;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\Location;
use App\Models\PracticeMedia;
use App\Models\PracticeTeamMember;
use App\Models\Provider;
use App\Models\ProviderEngagement;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/**
 * Javni profil ordinacije (samo vlasnik): opis, logo, naslovna slika, galerija, profilne slike
 * stomatologa i ostali tim (sestre, asistenti, higijenicari, tehnicari, recepcija).
 * Prikazuje se na /ordinacije/{slug} cim je lokacija javno vidljiva.
 */
class PublicProfile extends Page
{
    protected string $view = 'filament.practice.pages.public-profile';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?string $slug = 'javni-profil';

    #[Url]
    public ?string $location = null;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('practice.public_profile.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('practice.public_profile.nav');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    public function mount(): void
    {
        if ($this->location === null || ! Location::query()->whereKey($this->location)->exists()) {
            $first = Location::query()->orderBy('name')->value('id');
            $this->location = is_string($first) ? $first : null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('description')
                ->label(PracticeLang::t('practice.public_profile.edit_description'))
                ->icon('heroicon-o-pencil-square')
                ->color('gray')
                ->fillForm(fn (): array => ['description' => $this->currentLocation()?->description])
                ->schema([
                    Textarea::make('description')
                        ->label(PracticeLang::t('practice.public_profile.description'))
                        ->helperText(PracticeLang::t('practice.public_profile.description_hint'))
                        ->rows(8)
                        ->maxLength(2000),
                ])
                ->action(function (array $data): void {
                    $location = $this->guardLocation();
                    $text = is_string($data['description'] ?? null) ? trim($data['description']) : '';
                    $location->forceFill(['description' => $text !== '' ? $text : null])->save();
                    Notification::make()->title(PracticeLang::t('practice.public_profile.saved'))->success()->send();
                }),
            $this->imageAction('logo', 'heroicon-o-sparkles'),
            $this->imageAction('cover', 'heroicon-o-photo'),
            Action::make('gallery')
                ->label(PracticeLang::t('practice.public_profile.add_gallery'))
                ->icon('heroicon-o-squares-plus')
                ->schema([
                    FileUpload::make('files')
                        ->label(PracticeLang::t('practice.public_profile.photos'))
                        ->image()
                        ->multiple()
                        ->maxFiles(PracticeMediaService::MAX_GALLERY)
                        ->maxSize(intdiv(PracticeMediaService::MAX_BYTES, 1024))
                        ->acceptedFileTypes(['image/jpeg', 'image/png'])
                        ->storeFiles(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $location = $this->guardLocation();
                    $files = is_array($data['files'] ?? null) ? $data['files'] : [];

                    foreach ($files as $file) {
                        $this->storeUpload($location, 'gallery', $file);
                    }

                    Notification::make()->title(PracticeLang::t('practice.public_profile.saved'))->success()->send();
                }),
        ];
    }

    public function portraitAction(): Action
    {
        return Action::make('portrait')
            ->label(PracticeLang::t('practice.public_profile.portrait'))
            ->schema([$this->imageField()])
            ->action(function (array $data, array $arguments): void {
                $location = $this->guardLocation();
                $providerId = is_string($arguments['provider'] ?? null) ? $arguments['provider'] : '';
                abort_unless(in_array($providerId, $this->providerIds($location), true), 404);
                $this->storeUpload($location, 'portrait', $data['file'] ?? null, providerId: $providerId);
                Notification::make()->title(PracticeLang::t('practice.public_profile.saved'))->success()->send();
            });
    }

    public function memberAction(): Action
    {
        return Action::make('member')
            ->label(PracticeLang::t('practice.public_profile.add_member'))
            ->fillForm(function (array $arguments): array {
                $member = is_string($arguments['member'] ?? null) ? PracticeTeamMember::query()->where('organization_id', app(TenantContext::class)->id())->find($arguments['member']) : null;

                return $member instanceof PracticeTeamMember
                    ? ['display_name' => $member->display_name, 'role' => $member->role, 'title' => $member->title, 'short_bio' => $member->short_bio, 'public' => $member->public]
                    : ['role' => 'dental_nurse', 'public' => true];
            })
            ->schema([
                TextInput::make('display_name')->label(PracticeLang::t('practice.public_profile.member_name'))->required()->maxLength(120),
                Select::make('role')
                    ->label(PracticeLang::t('practice.public_profile.member_role'))
                    ->options(collect(PracticeTeamMember::ROLES)->mapWithKeys(fn (string $r): array => [$r => __('ui.team_role_'.$r)])->all())
                    ->required(),
                TextInput::make('title')->label(PracticeLang::t('practice.public_profile.member_title'))->maxLength(120),
                Textarea::make('short_bio')->label(PracticeLang::t('practice.public_profile.member_bio'))->rows(3)->maxLength(400),
                Toggle::make('public')->label(PracticeLang::t('practice.public_profile.member_public')),
                $this->imageField()->required(false)->label(PracticeLang::t('practice.public_profile.member_photo')),
            ])
            ->action(function (array $data, array $arguments): void {
                $location = $this->guardLocation();
                $member = is_string($arguments['member'] ?? null) ? PracticeTeamMember::query()->where('organization_id', app(TenantContext::class)->id())->find($arguments['member']) : null;
                $role = is_string($data['role'] ?? null) && in_array($data['role'], PracticeTeamMember::ROLES, true) ? $data['role'] : 'other';
                $attributes = [
                    'display_name' => is_string($data['display_name'] ?? null) ? trim($data['display_name']) : '',
                    'role' => $role,
                    'title' => is_string($data['title'] ?? null) && trim($data['title']) !== '' ? trim($data['title']) : null,
                    'short_bio' => is_string($data['short_bio'] ?? null) && trim($data['short_bio']) !== '' ? trim($data['short_bio']) : null,
                    'public' => (bool) ($data['public'] ?? true),
                ];

                if ($member instanceof PracticeTeamMember) {
                    $member->fill($attributes)->save();
                } else {
                    $member = PracticeTeamMember::create([...$attributes, 'organization_id' => $location->organization_id, 'location_id' => $location->id,
                        'sort' => PracticeMediaService::nextSort(PracticeTeamMember::query()->where('location_id', $location->id)->max('sort'))]);
                }

                if (($data['file'] ?? null) !== null) {
                    $this->storeUpload($location, 'team', $data['file'], teamMemberId: $member->id);
                }

                Notification::make()->title(PracticeLang::t('practice.public_profile.saved'))->success()->send();
            });
    }

    public function deleteMember(string $id): void
    {
        $this->guardLocation();
        $member = PracticeTeamMember::query()->where('organization_id', app(TenantContext::class)->id())->findOrFail($id);

        foreach (PracticeMedia::query()->where('team_member_id', $member->id)->get() as $media) {
            app(PracticeMediaService::class)->delete($media);
        }

        $member->delete();
        Notification::make()->title(PracticeLang::t('practice.public_profile.deleted'))->success()->send();
    }

    public function deleteMedia(string $id): void
    {
        $this->guardLocation();
        app(PracticeMediaService::class)->delete(PracticeMedia::query()->where('organization_id', app(TenantContext::class)->id())->findOrFail($id));
        Notification::make()->title(PracticeLang::t('practice.public_profile.deleted'))->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $location = $this->currentLocation();

        if (! $location instanceof Location) {
            return ['loc' => null, 'locations' => [], 'media' => collect(), 'providers' => [], 'members' => [], 'thumb' => fn () => ''];
        }

        $media = PracticeMedia::query()->where('organization_id', $location->organization_id)->orderBy('sort')->get();

        return [
            'loc' => $location,
            'locations' => Location::query()->orderBy('name')->pluck('name', 'id')->all(),
            'logo' => $media->firstWhere(fn (PracticeMedia $m): bool => $m->kind === 'logo' && $m->location_id === $location->id),
            'cover' => $media->firstWhere(fn (PracticeMedia $m): bool => $m->kind === 'cover' && $m->location_id === $location->id),
            'gallery' => $media->filter(fn (PracticeMedia $m): bool => $m->kind === 'gallery' && $m->location_id === $location->id)->values(),
            'providers' => Provider::query()->whereIn('id', $this->providerIds($location))->orderBy('display_name')->get()
                ->map(fn (Provider $p): array => ['id' => $p->id, 'name' => $p->display_name, 'portrait' => $media->firstWhere(fn (PracticeMedia $m): bool => $m->kind === 'portrait' && $m->provider_id === $p->id)])->all(),
            'members' => PracticeTeamMember::query()->where('location_id', $location->id)->orderBy('sort')->get()
                ->map(fn (PracticeTeamMember $t): array => ['model' => $t, 'photo' => $media->firstWhere(fn (PracticeMedia $m): bool => $m->kind === 'team' && $m->team_member_id === $t->id)])->all(),
            'publicUrl' => $location->public_listed && is_string($location->public_slug) ? route('public.practice-profile', ['slug' => $location->public_slug]) : null,
        ];
    }

    private function imageAction(string $kind, string $icon): Action
    {
        return Action::make($kind)
            ->label(PracticeLang::t('practice.public_profile.upload_'.$kind))
            ->icon($icon)
            ->color('gray')
            ->schema([$this->imageField()])
            ->action(function (array $data) use ($kind): void {
                $this->storeUpload($this->guardLocation(), $kind, $data['file'] ?? null);
                Notification::make()->title(PracticeLang::t('practice.public_profile.saved'))->success()->send();
            });
    }

    private function imageField(): FileUpload
    {
        return FileUpload::make('file')
            ->label(PracticeLang::t('practice.public_profile.image'))
            ->image()
            ->maxSize(intdiv(PracticeMediaService::MAX_BYTES, 1024))
            ->acceptedFileTypes(['image/jpeg', 'image/png'])
            ->storeFiles(false)
            ->required();
    }

    private function storeUpload(Location $location, string $kind, mixed $file, ?string $providerId = null, ?string $teamMemberId = null): void
    {
        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        try {
            app(PracticeMediaService::class)->store($location, $kind, $file->getRealPath(), $providerId, $teamMemberId);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    /**
     * @return list<string>
     */
    private function providerIds(Location $location): array
    {
        return array_values(array_filter(ProviderEngagement::query()->where('location_id', $location->id)->pluck('provider_id')->unique()->all(), 'is_string'));
    }

    private function currentLocation(): ?Location
    {
        return $this->location !== null ? Location::query()->find($this->location) : null;
    }

    private function guardLocation(): Location
    {
        abort_unless(self::canAccess(), 403);
        $location = $this->currentLocation();
        abort_unless($location instanceof Location, 404);

        return $location;
    }
}
