@php
    use App\Filament\Practice\Support\BillingPresenter;
    $tone = ['paid' => 'success', 'partial' => 'warning', 'due' => 'gray', 'overdue' => 'danger'];
    $next = collect($rows)->first(fn (array $r): bool => $r['status'] !== 'paid');
@endphp

<div class="space-y-3">
    @if ($next)
        <p class="text-sm font-medium text-gray-700 dark:text-gray-200">
            {{ __('practice.billing.installments.next', ['amount' => BillingPresenter::money(bcsub($next['amount'], $next['paid'], 2), $currency), 'date' => $next['due_on']->format('d.m.Y')]) }}
        </p>
    @endif
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="text-start text-xs uppercase tracking-wide text-gray-500">
                    <th class="py-2 pe-3 text-start font-medium">{{ __('practice.billing.installments.col_no') }}</th>
                    <th class="py-2 pe-3 text-start font-medium">{{ __('practice.billing.installments.col_due') }}</th>
                    <th class="py-2 pe-3 text-end font-medium">{{ __('practice.billing.installments.col_amount') }}</th>
                    <th class="py-2 pe-3 text-end font-medium">{{ __('practice.billing.installments.col_paid') }}</th>
                    <th class="py-2 text-end font-medium">{{ __('practice.billing.installments.col_status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($rows as $row)
                    <tr data-installment="{{ $row['sequence'] }}" data-status="{{ $row['status'] }}">
                        <td class="py-2 pe-3 tabular-nums">{{ $row['sequence'] }}.</td>
                        <td class="py-2 pe-3 tabular-nums">{{ $row['due_on']->format('d.m.Y') }}</td>
                        <td class="py-2 pe-3 text-end tabular-nums">{{ BillingPresenter::money($row['amount'], $currency) }}</td>
                        <td class="py-2 pe-3 text-end tabular-nums">{{ BillingPresenter::money($row['paid'], $currency) }}</td>
                        <td class="py-2 text-end">
                            <x-filament::badge :color="$tone[$row['status']]" class="inline-flex">{{ __('practice.billing.installments.st_'.$row['status']) }}</x-filament::badge>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
