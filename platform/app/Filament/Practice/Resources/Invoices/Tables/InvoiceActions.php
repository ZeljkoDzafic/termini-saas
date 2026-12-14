<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\Invoices\Tables;

use App\Domain\Billing\CollectPaymentService;
use App\Domain\Billing\Exceptions\IndeterminatePriceItemException;
use App\Domain\Billing\Exceptions\InvalidInvoiceTransitionException;
use App\Domain\Billing\Fiscalization\Ofs\FiscalOutboxService;
use App\Domain\Billing\Installments\InstallmentPlanService;
use App\Domain\Billing\InvoiceHasPaymentsException;
use App\Domain\Billing\InvoiceService;
use App\Domain\Billing\Packages\PackageException;
use App\Domain\Billing\Packages\PackageService;
use App\Domain\Billing\PaymentExceedsBalanceException;
use App\Domain\Billing\Plans\FeatureNotInPlanException;
use App\Domain\Billing\Vouchers\VoucherException;
use App\Domain\Billing\Vouchers\VoucherService;
use App\Enums\AppointmentStatus;
use App\Enums\ClientPackageStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Filament\Practice\Resources\Invoices\InvoiceResource;
use App\Filament\Practice\Resources\Invoices\Schemas\InvoiceForm;
use App\Filament\Practice\Support\BillingPresenter;
use App\Filament\Practice\Support\FiscalInvoiceState;
use App\Filament\Practice\Support\PracticeLang;
use App\Models\Appointment;
use App\Models\ClientPackage;
use App\Models\FiscalOutbox;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\PatientIdentity;
use App\Models\User;
use App\Models\Voucher;
use App\Support\Fiscal\FiscalKind;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use RuntimeException;

/**
 * Akcije naplate, dijeljene izmedju liste racuna, pregleda racuna i liste termina. Svaka ide kroz
 * domenski servis (InvoiceService, CollectPaymentService), nikad `$record->update()`.
 */
final class InvoiceActions
{
    /**
     * Plan otplate na rate: dogovor sa pacijentom o iznosima i rokovima. Uplate se i dalje
     * evidentiraju kroz "Evidentiraj uplatu"; raspored samo pokazuje koje su rate pokrivene.
     */
    public static function installmentPlan(): Action
    {
        return Action::make('installmentPlan')
            ->label(PracticeLang::t('practice.billing.installments.action'))
            ->icon('heroicon-o-calendar-days')
            ->color('gray')
            ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true))
            ->authorize('update')
            ->fillForm(fn (Invoice $record): array => [
                'count' => max(InstallmentPlanService::MIN_COUNT, $record->installments()->count()),
                'first_due' => CarbonImmutable::today()->addMonthNoOverflow()->toDateString(),
                'interval' => 1,
            ])
            ->schema([
                TextInput::make('count')
                    ->label(PracticeLang::t('practice.billing.installments.count'))
                    ->integer()
                    ->minValue(InstallmentPlanService::MIN_COUNT)
                    ->maxValue(InstallmentPlanService::MAX_COUNT)
                    ->required(),
                DatePicker::make('first_due')
                    ->label(PracticeLang::t('practice.billing.installments.first_due'))
                    ->native(false)
                    ->displayFormat('d.m.Y')
                    ->required(),
                Select::make('interval')
                    ->label(PracticeLang::t('practice.billing.installments.interval'))
                    ->options(collect([1, 2, 3, 6])->mapWithKeys(fn (int $n): array => [$n => PracticeLang::t('practice.billing.installments.interval_months', ['n' => $n])])->all())
                    ->required(),
            ])
            ->action(function (Invoice $record, array $data): void {
                try {
                    app(InstallmentPlanService::class)->plan(
                        $record,
                        is_numeric($data['count'] ?? null) ? (int) $data['count'] : 0,
                        CarbonImmutable::parse(is_string($data['first_due'] ?? null) ? $data['first_due'] : 'tomorrow'),
                        is_numeric($data['interval'] ?? null) ? (int) $data['interval'] : 1,
                    );
                } catch (InvalidArgumentException) {
                    self::fail(PracticeLang::t('practice.billing.installments.failed'));
                }

                Notification::make()->title(PracticeLang::t('practice.billing.installments.saved'))->success()->send();
            });
    }

    public static function clearInstallmentPlan(): Action
    {
        return Action::make('clearInstallmentPlan')
            ->label(PracticeLang::t('practice.billing.installments.clear'))
            ->icon('heroicon-o-x-mark')
            ->color('gray')
            ->requiresConfirmation()
            ->visible(fn (Invoice $record): bool => $record->installments()->exists())
            ->authorize('update')
            ->action(function (Invoice $record): void {
                app(InstallmentPlanService::class)->clear($record);
                Notification::make()->title(PracticeLang::t('practice.billing.installments.cleared'))->success()->send();
            });
    }

    public static function recordPayment(): Action
    {
        return Action::make('recordPayment')
            ->label(PracticeLang::t('practice.billing.actions.record_payment'))
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)
                && bccomp(CollectPaymentService::balance($record), '0', 2) > 0)
            ->authorize('update')
            ->fillForm(fn (Invoice $record): array => [
                'amount' => CollectPaymentService::balance($record),
                'method' => PaymentMethod::Cash->value,
            ])
            ->schema([
                TextInput::make('amount')
                    ->label(PracticeLang::t('practice.billing.fields.amount'))
                    ->numeric()
                    ->minValue(0.01)
                    ->step('0.01')
                    ->required(),
                Select::make('method')
                    ->label(PracticeLang::t('practice.billing.fields.method'))
                    ->options(BillingPresenter::methodOptions())
                    ->required(),
            ])
            ->action(function (Invoice $record, array $data): void {
                $amount = is_numeric($data['amount'] ?? null) ? number_format((float) $data['amount'], 2, '.', '') : '0';
                $method = is_string($data['method'] ?? null) ? $data['method'] : PaymentMethod::Cash->value;

                try {
                    $result = app(CollectPaymentService::class)->collect($record, $method, $amount);
                } catch (PaymentExceedsBalanceException $e) {
                    self::fail(PracticeLang::t('practice.billing.errors.amount_too_high', ['balance' => BillingPresenter::money($e->balance, $record->currency)]));
                } catch (InvalidArgumentException|InvalidInvoiceTransitionException) {
                    self::fail(PracticeLang::t('practice.billing.notifications.failed'));
                }

                if ($result['paid_in_full'] && ! $result['fiscalized']) {
                    $waiting = FiscalInvoiceState::for($record->refresh()) !== null;

                    Notification::make()->title(PracticeLang::t('practice.billing.notifications.payment_recorded'))
                        ->body(PracticeLang::t($waiting ? 'practice.fiscal.waiting_notice' : 'practice.billing.notifications.fiscal_failed'))->warning()->persistent()->send();

                    return;
                }

                Notification::make()
                    ->title(PracticeLang::t($result['paid_in_full'] ? 'practice.billing.notifications.invoice_paid' : 'practice.billing.notifications.payment_recorded'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Iskoristenje poklon bona na racunu (T-09): kod sa bona, iznos nije obavezan (koliko stane).
     */
    public static function redeemVoucher(): Action
    {
        return Action::make('redeemVoucher')
            ->label(PracticeLang::t('practice.vouchers.actions.redeem'))
            ->icon('heroicon-o-gift')
            ->color('gray')
            ->visible(fn (Invoice $record): bool => self::payable($record))
            ->authorize('update')
            ->schema([
                TextInput::make('code')
                    ->label(PracticeLang::t('practice.vouchers.fields.code'))
                    ->helperText(PracticeLang::t('practice.vouchers.hints.code'))
                    ->required()
                    ->maxLength(40),
                TextInput::make('amount')
                    ->label(PracticeLang::t('practice.vouchers.fields.use_amount'))
                    ->numeric()
                    ->minValue(0.01)
                    ->step('0.01'),
            ])
            ->action(function (Invoice $record, array $data): void {
                $vouchers = app(VoucherService::class);
                $voucher = is_string($data['code'] ?? null) ? $vouchers->findByCode($data['code']) : null;

                try {
                    if (! $voucher instanceof Voucher) {
                        throw VoucherException::because(VoucherException::NOT_FOUND);
                    }

                    $amount = is_numeric($data['amount'] ?? null) ? number_format((float) $data['amount'], 2, '.', '') : null;
                    $result = $vouchers->redeem($voucher, $record, $amount);
                } catch (FeatureNotInPlanException $e) {
                    self::fail($e->getMessage());
                } catch (VoucherException $e) {
                    Notification::make()->title(PracticeLang::t('practice.vouchers.notifications.failed'))->body(PracticeLang::t('practice.vouchers.errors.'.$e->reason))->danger()->send();

                    throw new Halt;
                } catch (PaymentExceedsBalanceException|InvalidInvoiceTransitionException|InvalidArgumentException) {
                    self::fail(PracticeLang::t('practice.billing.notifications.failed'));
                }

                self::notifyRedeemed(PracticeLang::t('practice.vouchers.notifications.redeemed'), $result['paid_in_full'], $result['fiscalized']);
            });
    }

    /**
     * Iskoristenje jednog termina iz paketa klijenta na racunu (T-09).
     */
    public static function redeemPackage(): Action
    {
        return Action::make('redeemPackage')
            ->label(PracticeLang::t('practice.packages.actions.redeem'))
            ->icon('heroicon-o-ticket')
            ->color('gray')
            ->visible(fn (Invoice $record): bool => self::payable($record) && self::clientPackages($record) !== [])
            ->authorize('update')
            ->schema(fn (Invoice $record): array => [
                Select::make('client_package_id')
                    ->label(PracticeLang::t('practice.packages.fields.package'))
                    ->options(self::clientPackages($record))
                    ->required(),
            ])
            ->action(function (Invoice $record, array $data): void {
                $package = is_string($data['client_package_id'] ?? null) ? ClientPackage::query()->find($data['client_package_id']) : null;

                try {
                    if (! $package instanceof ClientPackage) {
                        throw PackageException::because(PackageException::NOT_ACTIVE);
                    }

                    $result = app(PackageService::class)->redeem($package, $record);
                } catch (FeatureNotInPlanException $e) {
                    self::fail($e->getMessage());
                } catch (PackageException $e) {
                    Notification::make()->title(PracticeLang::t('practice.packages.notifications.failed'))->body(PracticeLang::t('practice.packages.errors.'.$e->reason))->danger()->send();

                    throw new Halt;
                } catch (PaymentExceedsBalanceException|InvalidInvoiceTransitionException|InvalidArgumentException) {
                    self::fail(PracticeLang::t('practice.billing.notifications.failed'));
                }

                self::notifyRedeemed(PracticeLang::t('practice.packages.notifications.redeemed'), $result['paid_in_full'], $result['fiscalized']);
            });
    }

    private static function payable(Invoice $invoice): bool
    {
        return in_array($invoice->status, [InvoiceStatus::Issued, InvoiceStatus::Overdue], true)
            && bccomp(CollectPaymentService::balance($invoice), '0', 2) > 0;
    }

    /**
     * Aktivni paketi klijenta sa racuna (neistekli, sa preostalim terminima), kao opcije za izbor.
     *
     * @return array<string, string>
     */
    private static function clientPackages(Invoice $invoice): array
    {
        return ClientPackage::query()
            ->where('patient_identity_id', $invoice->patient_identity_id)
            ->where('status', ClientPackageStatus::Active->value)
            ->where('sessions_remaining', '>', 0)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('created_at')
            ->get()
            ->mapWithKeys(fn (ClientPackage $p): array => [(string) $p->id => $p->name.' ('.$p->sessions_remaining.'/'.$p->sessions_total.')'])
            ->all();
    }

    private static function notifyRedeemed(string $title, bool $paidInFull, bool $fiscalized): void
    {
        if ($paidInFull && ! $fiscalized) {
            Notification::make()->title($title)->body(PracticeLang::t('practice.billing.notifications.fiscal_failed'))->warning()->persistent()->send();

            return;
        }

        Notification::make()->title($title)->success()->send();
    }

    /**
     * Ponovni pokusaj fiskalizacije za racun koji je vec u cijelosti placen.
     */
    public static function retryFiscalization(): Action
    {
        return Action::make('retryFiscalization')
            ->label(PracticeLang::t('practice.billing.actions.retry_fiscalization'))
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (Invoice $record): bool => CollectPaymentService::awaitsFiscalization($record))
            ->authorize('update')
            ->requiresConfirmation()
            ->action(function (Invoice $record): void {
                try {
                    $fiscalized = app(CollectPaymentService::class)->retryFiscalization($record);
                } catch (InvalidInvoiceTransitionException) {
                    self::fail(PracticeLang::t('practice.billing.notifications.failed'));
                }

                if (! $fiscalized) {
                    $waiting = FiscalInvoiceState::for($record->refresh()) !== null;

                    self::fail(PracticeLang::t($waiting ? 'practice.fiscal.waiting_notice' : 'practice.billing.notifications.fiscal_retry_failed'));
                }

                Notification::make()->title(PracticeLang::t('practice.billing.notifications.invoice_paid'))->success()->send();
            });
    }

    /**
     * Rucni "pokusaj ponovo" za fiskalni zahtjev koji je odbijen ili ceka, kad je faktura vec placena
     * (mod optional/probni rad). Za mod required vazi retryFiscalization().
     */
    public static function fiscalNudge(): Action
    {
        return Action::make('fiscalNudge')
            ->label(PracticeLang::t('practice.fiscal.retry_now'))
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Paid
                && (FiscalInvoiceState::for($record)['state'] ?? FiscalInvoiceState::FISCALIZED) !== FiscalInvoiceState::FISCALIZED
                && (FiscalInvoiceState::for($record)['state'] ?? '') !== FiscalInvoiceState::TRAINING)
            ->authorize('update')
            ->action(function (Invoice $record): void {
                $outbox = app(FiscalOutboxService::class);
                $setting = $outbox->settingFor($record);

                if ($setting === null) {
                    self::fail(PracticeLang::t('practice.billing.notifications.fiscal_retry_failed'));
                }

                $outbox->dispatch($outbox->enqueueSale($record, $setting));
                Notification::make()->title(PracticeLang::t('practice.fiscal.retry_started'))->success()->send();
            });
    }

    /** Fiskalna refundacija (poziva se na broj FISKALNOG racuna). */
    public static function fiscalRefund(): Action
    {
        return Action::make('fiscalRefund')
            ->label(PracticeLang::t('practice.fiscal.refund'))
            ->icon('heroicon-o-receipt-refund')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription(PracticeLang::t('practice.fiscal.refund_confirm'))
            ->visible(fn (Invoice $record): bool => $record->fiscal_receipt_number !== null
                && ! FiscalOutbox::query()->where('invoice_id', $record->id)->where('kind', FiscalKind::Refund->value)->exists())
            ->authorize('update')
            ->action(fn (Invoice $record) => self::enqueueFollowUp($record, 'refund'));
    }

    /** Kopija fiskalnog racuna (nije novi promet). */
    public static function fiscalCopy(): Action
    {
        return Action::make('fiscalCopy')
            ->label(PracticeLang::t('practice.fiscal.copy'))
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->visible(fn (Invoice $record): bool => $record->fiscal_receipt_number !== null)
            ->authorize('update')
            ->action(fn (Invoice $record) => self::enqueueFollowUp($record, 'copy'));
    }

    /** Prikaz fiskalnog racuna: iskljucivo slika iz odgovora uredjaja. */
    public static function fiscalReceipt(): Action
    {
        return Action::make('fiscalReceipt')
            ->label(PracticeLang::t('practice.fiscal.show_receipt'))
            ->icon('heroicon-o-receipt-percent')
            ->color('gray')
            ->visible(fn (Invoice $record): bool => $record->fiscalReceipts()->exists())
            ->authorize('view')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(PracticeLang::t('practice.fiscal.close'))
            ->modalContent(fn (Invoice $record) => view('filament.practice.invoices.fiscal-receipt', ['receipts' => $record->fiscalReceipts()->get()]));
    }

    private static function enqueueFollowUp(Invoice $invoice, string $type): void
    {
        $outbox = app(FiscalOutboxService::class);
        $setting = $outbox->settingFor($invoice);

        if ($setting === null) {
            self::fail(PracticeLang::t('practice.billing.notifications.fiscal_retry_failed'));
        }

        try {
            $entry = $type === 'refund' ? $outbox->enqueueRefund($invoice, $setting) : $outbox->enqueueCopy($invoice, $setting);
        } catch (RuntimeException) {
            self::fail(PracticeLang::t('practice.fiscal.no_receipts'));
        }

        $outbox->dispatch($entry);
        Notification::make()->title(PracticeLang::t('practice.fiscal.queued'))->success()->send();
    }

    public static function void(): Action
    {
        return Action::make('void')
            ->label(PracticeLang::t('practice.billing.actions.void'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::Draft, InvoiceStatus::Issued], true)
                && bccomp(CollectPaymentService::paidAmount($record), '0', 2) === 0)
            ->authorize('update')
            ->requiresConfirmation()
            ->action(function (Invoice $record): void {
                try {
                    app(CollectPaymentService::class)->void($record);
                } catch (InvoiceHasPaymentsException) {
                    self::fail(PracticeLang::t('practice.billing.errors.void_has_payments'));
                } catch (InvalidInvoiceTransitionException) {
                    self::fail(PracticeLang::t('practice.billing.notifications.failed'));
                }

                Notification::make()->title(PracticeLang::t('practice.billing.notifications.invoice_voided'))->success()->send();
            });
    }

    /**
     * "Napravi racun" iz zavrsenog termina: stavke su unaprijed izabrane po usluzi termina.
     */
    public static function createFromAppointment(): Action
    {
        return Action::make('createInvoice')
            ->label(PracticeLang::t('practice.billing.actions.create_invoice'))
            ->icon('heroicon-o-document-currency-euro')
            ->color('gray')
            ->visible(fn (Appointment $record): bool => self::canInvoice($record))
            ->fillForm(fn (Appointment $record): array => [
                // Varijanta sa cijenom nosi osnovni iznos termina (InvoiceService::issue), pa se stavka usluge ne predlaze.
                'price_item_ids' => self::variantIsPriced($record) ? [] : BillingPresenter::defaultPriceItemsForService($record->service_id),
            ])
            ->schema([InvoiceForm::itemsField()])
            ->action(function (Appointment $record, array $data, Action $action): void {
                $patient = $record->patient_identity_id !== null ? PatientIdentity::query()->find($record->patient_identity_id) : null;

                if (! $patient instanceof PatientIdentity) {
                    self::fail(PracticeLang::t('practice.billing.notifications.failed'));
                }

                $invoice = self::issue($patient, $record, $data['price_item_ids'] ?? []);

                Notification::make()->title(PracticeLang::t('practice.billing.notifications.invoice_issued'))->success()->send();
                $action->redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
            });
    }

    /**
     * @param  mixed  $priceItemIds  iz forme (CheckboxList)
     */
    public static function issue(PatientIdentity $patient, ?Appointment $appointment, mixed $priceItemIds): Invoice
    {
        $ids = is_array($priceItemIds) ? array_values(array_filter($priceItemIds, 'is_string')) : [];

        $organization = Organization::query()->findOrFail(BillingPresenter::organizationId());

        if ($ids === [] && bccomp(InvoiceService::variantAmount($organization, $appointment), '0', 2) <= 0) {
            self::fail(PracticeLang::t('practice.billing.errors.no_items'));
        }

        try {
            return app(InvoiceService::class)->issue($organization, $patient, $appointment, $ids);
        } catch (IndeterminatePriceItemException) {
            self::fail(PracticeLang::t('practice.billing.errors.no_items'));
        }
    }

    private static function variantIsPriced(Appointment $appointment): bool
    {
        $organization = Organization::query()->find($appointment->organization_id);

        return $organization instanceof Organization && bccomp(InvoiceService::variantAmount($organization, $appointment), '0', 2) > 0;
    }

    private static function canInvoice(Appointment $appointment): bool
    {
        $user = Auth::user();

        return $appointment->status === AppointmentStatus::Completed
            && $appointment->patient_identity_id !== null
            && $user instanceof User
            && $user->can('create', Invoice::class)
            && ! Invoice::query()->where('appointment_id', $appointment->id)->where('status', '!=', InvoiceStatus::Void->value)->exists();
    }

    private static function fail(string $message): never
    {
        Notification::make()->title(PracticeLang::t('practice.billing.notifications.failed'))->body($message)->danger()->send();

        throw new Halt;
    }
}
