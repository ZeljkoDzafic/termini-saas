<?php

declare(strict_types=1);

namespace App\Filament\Practice\Pages;

use App\Domain\Presets\CustomPresetService;
use App\Domain\Presets\PresetApplier;
use App\Domain\Presets\PresetArr;
use App\Domain\Presets\PresetException;
use App\Domain\Presets\PresetHistory;
use App\Domain\Presets\PresetLang;
use App\Domain\Presets\PresetPlan;
use App\Domain\Presets\PresetPlanItem;
use App\Domain\Presets\PresetRegistry;
use App\Domain\Presets\PresetSection;
use App\Domain\Presets\PresetSelection;
use App\Domain\Tenancy\TenantMembershipChecker;
use App\Filament\Practice\Support\PracticeLang;
use App\Filament\Practice\Support\PracticeNavigationGroup;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\TenantContext;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

/**
 * Presetovi djelatnosti (spec 005): naknadna primjena ili dopuna setupa (usluge, resursi, pravila,
 * poruke, paketi, oznake, obrasci). Tok: izbor preseta -> izbor sekcija i podgrupa -> pregled
 * (dry-run, ništa se ne upisuje) -> primjena. Vlastiti presetovi: čuvanje trenutne konfiguracije,
 * duplikacija, izvoz i uvoz JSON-a. Samo vlasnik biznisa.
 */
class Presets extends Page
{
    protected string $view = 'filament.practice.pages.presets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = PracticeNavigationGroup::Practice;

    protected static ?string $slug = 'presetovi';

    protected static ?int $navigationSort = 8;

    public ?string $selected = null;

    /** @var list<string> */
    public array $sections = [];

    /** @var list<string> */
    public array $groups = [];

    /** @var list<array{section: string, label: string, action: string, reason: ?string}>|null */
    public ?array $preview = null;

    /** @var array{create: int, exists: int, skip: int}|null */
    public ?array $previewCounts = null;

    public string $customName = '';

    public string $importJson = '';

    public ?string $exportJson = null;

    public static function getNavigationLabel(): string
    {
        return PracticeLang::t('presets.ui.nav');
    }

    public function getTitle(): string
    {
        return PracticeLang::t('presets.ui.title');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        $org = app(TenantContext::class)->id();

        return $user instanceof User && $org !== null
            && in_array(Role::OwnerAdmin, app(TenantMembershipChecker::class)->activeRoles($user, $org), true);
    }

    public function select(string $key, PresetRegistry $registry): void
    {
        abort_unless(self::canAccess(), 403);
        $preset = $registry->resolved($key, app()->getLocale());

        if ($preset === null) {
            Notification::make()->title(PracticeLang::t('presets.ui.error_unavailable'))->danger()->send();

            return;
        }

        $this->selected = $key;
        $this->sections = PresetSection::values();
        $this->groups = array_map(static fn (array $g): string => PresetArr::str($g, 'code'), PresetArr::rows($preset['groups'] ?? []));
        $this->preview = null;
        $this->previewCounts = null;
        $this->exportJson = null;
    }

    public function clearSelection(): void
    {
        $this->selected = null;
        $this->preview = null;
        $this->previewCounts = null;
    }

    public function updatedSections(): void
    {
        $this->preview = null;
    }

    public function updatedGroups(): void
    {
        $this->preview = null;
    }

    public function previewApply(PresetApplier $applier): void
    {
        $plan = $this->plan($applier);

        if ($plan instanceof PresetPlan) {
            $this->preview = array_map(fn (PresetPlanItem $i): array => [
                'section' => $i->section->value,
                'label' => $i->label,
                'action' => $i->action,
                'reason' => $this->reason($i),
            ], $plan->items);
            $this->previewCounts = $plan->counts();
        }
    }

    public function apply(PresetApplier $applier): void
    {
        abort_unless(self::canAccess(), 403);
        $org = app(TenantContext::class)->id();

        if ($org === null || $this->selected === null) {
            return;
        }

        try {
            $plan = $applier->apply($org, $this->selected, $this->selection($org), Auth::id() !== null ? (string) Auth::id() : null);
        } catch (PresetException $e) {
            $this->fail($e);

            return;
        }

        $created = $plan->counts()['create'];
        $notification = Notification::make()
            ->title($created > 0 ? PracticeLang::t('presets.ui.applied', ['count' => $created]) : PracticeLang::t('presets.ui.nothing_new'))
            ->success();

        if ($plan->skipped() !== []) {
            $notification->body(PracticeLang::t('presets.ui.partial_notice'))->warning();
        }

        $notification->send();
        $this->preview = array_map(fn (PresetPlanItem $i): array => [
            'section' => $i->section->value,
            'label' => $i->label,
            'action' => $i->action === PresetPlanItem::CREATE ? PresetPlanItem::EXISTS : $i->action,
            'reason' => $this->reason($i),
        ], $plan->items);
        $this->previewCounts = ['create' => 0, 'exists' => $plan->counts()['create'] + $plan->counts()['exists'], 'skip' => $plan->counts()['skip']];
    }

    public function saveCurrent(CustomPresetService $custom): void
    {
        abort_unless(self::canAccess(), 403);

        if (trim($this->customName) === '') {
            $this->addError('customName', PracticeLang::t('presets.ui.custom_name'));

            return;
        }

        try {
            $custom->captureFromOrganization($this->customName, Auth::id() !== null ? (string) Auth::id() : null, app()->getLocale());
        } catch (PresetException $e) {
            $this->fail($e);

            return;
        }

        $this->customName = '';
        Notification::make()->title(PracticeLang::t('presets.ui.custom_saved'))->success()->send();
    }

    public function duplicate(string $key, CustomPresetService $custom): void
    {
        abort_unless(self::canAccess(), 403);
        $resolved = app(PresetRegistry::class)->resolved($key, app()->getLocale());
        $name = trim($this->customName) !== '' ? $this->customName : ($resolved !== null ? PresetArr::str($resolved, 'name', $key) : $key);

        try {
            $custom->duplicate($key, $name, Auth::id() !== null ? (string) Auth::id() : null, app()->getLocale());
        } catch (PresetException $e) {
            $this->fail($e);

            return;
        }

        $this->customName = '';
        Notification::make()->title(PracticeLang::t('presets.ui.custom_saved'))->success()->send();
    }

    public function export(string $key, CustomPresetService $custom): void
    {
        abort_unless(self::canAccess(), 403);

        try {
            $this->exportJson = $custom->export($key, app()->getLocale());
        } catch (PresetException $e) {
            $this->fail($e);
        }
    }

    public function import(CustomPresetService $custom): void
    {
        abort_unless(self::canAccess(), 403);

        try {
            $custom->import($this->importJson, trim($this->customName) !== '' ? $this->customName : null, Auth::id() !== null ? (string) Auth::id() : null);
        } catch (PresetException $e) {
            $this->fail($e);

            return;
        }

        $this->importJson = '';
        $this->customName = '';
        Notification::make()->title(PracticeLang::t('presets.ui.custom_saved'))->success()->send();
    }

    public function deleteCustom(string $key, CustomPresetService $custom): void
    {
        abort_unless(self::canAccess(), 403);
        $custom->delete($key);

        if ($this->selected === $key) {
            $this->clearSelection();
        }

        Notification::make()->title(PracticeLang::t('presets.ui.custom_deleted'))->success()->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $registry = app(PresetRegistry::class);
        $locale = app()->getLocale();
        $preset = $this->selected !== null ? $registry->resolved($this->selected, $locale) : null;
        $history = app(PresetHistory::class);
        $applied = [];

        foreach ($history->applications() as $application) {
            $applied[$application->preset_key] = true;
        }

        $vouchers = $preset !== null ? implode(', ', array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', is_array($preset['vouchers'] ?? null) ? $preset['vouchers'] : [])) : '';

        return [
            'catalog' => $registry->catalog($locale),
            'preset' => $preset,
            'applied' => $applied,
            'sectionOptions' => PresetSection::values(),
            'vouchers' => $vouchers,
            'requiresNote' => $preset !== null && array_values(array_diff(PresetArr::strings($preset, 'requires'), array_values(array_filter((array) config('business_presets.supported_capabilities'), 'is_string')))) !== [],
            'planLabel' => $preset !== null ? PracticeLang::t('practice.plans.names.'.PresetArr::str($preset, 'recommended_plan', 'free')) : '',
        ];
    }

    private function plan(PresetApplier $applier): ?PresetPlan
    {
        abort_unless(self::canAccess(), 403);
        $org = app(TenantContext::class)->id();

        if ($org === null || $this->selected === null) {
            return null;
        }

        try {
            return $applier->plan($org, $this->selected, $this->selection($org));
        } catch (PresetException $e) {
            $this->fail($e);

            return null;
        }
    }

    private function selection(string $org): PresetSelection
    {
        return PresetSelection::of($this->sections, $this->groups, null, app()->getLocale());
    }

    private function fail(PresetException $e): void
    {
        $body = $e->reason === PresetException::INVALID
            ? PracticeLang::t('presets.ui.error_invalid', ['errors' => implode('; ', array_slice($e->errors, 0, 3))])
            : PracticeLang::t('presets.ui.error_unavailable');

        Notification::make()->title($body)->danger()->send();
    }

    private function reason(PresetPlanItem $item): ?string
    {
        if ($item->reason === null) {
            return $item->detail === 'indirect_fallback' ? PresetLang::t('reasons.indirect_fallback') : null;
        }

        $feature = match ($item->reason) {
            'plan_feature' => PresetLang::t('features.'.$item->detail),
            'requires_core' => PresetLang::t('capabilities.'.$item->detail),
            default => (string) $item->detail,
        };

        return PresetLang::t('reasons.'.$item->reason, ['feature' => $feature]);
    }
}
