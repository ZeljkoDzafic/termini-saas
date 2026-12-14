<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\OrganizationMembership;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Support\Authorization\Role;
use App\Support\Tenancy\CrossTenantAccess;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/**
 * Podsjetnik vlasnicima biznisa za otvorene RUCNE naloge kojima rok placanja istice u narednih `reminder_days_before` dana ili je istekao.
 * Najvise jedan podsjetnik dnevno po nalogu. Poruka nosi samo iznos, poziv na broj i rok (bez podataka klijenata).
 */
final class RemindSubscriptionPayments extends Command
{
    protected $signature = 'subscription-payments:remind';

    protected $description = 'Salje podsjetnik za rucne naloge za placanje pretplate kojima rok istice ili je istekao.';

    public function handle(): int
    {
        $daysConfig = config('subscription_billing.manual.reminder_days_before');
        $days = is_numeric($daysConfig) && (int) $daysConfig >= 0 ? (int) $daysConfig : 2;
        $today = CarbonImmutable::now()->startOfDay();

        $sent = CrossTenantAccess::asPlatformAdmin(function () use ($days, $today): int {
            $count = 0;
            $due = SubscriptionPayment::withoutTenantScope()
                ->where('driver', 'manual')
                ->where('status', SubscriptionPayment::PENDING)
                ->whereDate('due_on', '<=', $today->addDays($days)->toDateString())
                ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<', $today))
                ->get();

            foreach ($due as $payment) {
                $emails = OrganizationMembership::query()
                    ->where('organization_id', $payment->organization_id)
                    ->where('role', Role::OwnerAdmin->value)
                    ->pluck('user_id')
                    ->all();
                $recipients = User::query()->whereIn('id', $emails)->pluck('email')->filter()->unique()->map(static fn (mixed $email): string => is_string($email) ? $email : '')->filter()->values()->all();

                if ($recipients === []) {
                    continue;
                }

                $amount = $payment->amount_minor === null ? '' : number_format($payment->amount_minor / 100, 2, ',', '.').' '.trim((string) $payment->currency);
                $text = __('subbilling.reminder_body', [
                    'amount' => $amount,
                    'reference' => $payment->reference_number,
                    'due' => $payment->due_on?->format('d.m.Y.') ?? '',
                ]);

                foreach ($recipients as $email) {
                    Mail::raw($text, static fn (Message $message) => $message->to($email)->subject(__('subbilling.reminder_subject')));
                }

                $payment->forceFill(['last_reminded_at' => CarbonImmutable::now()])->save();
                $count++;
            }

            return $count;
        });

        $this->info(sprintf('Poslato podsjetnika: %d.', is_int($sent) ? $sent : 0));

        return self::SUCCESS;
    }
}
