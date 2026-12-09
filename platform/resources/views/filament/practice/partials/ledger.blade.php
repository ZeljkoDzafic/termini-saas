@php
    use App\Filament\Practice\Support\PracticeLang;
@endphp

<div class="flex flex-col gap-2 text-sm">
    @forelse ($rows as $row)
        <div class="flex items-center justify-between gap-3 rounded-lg px-3 py-2" style="background:var(--dh-fill)">
            <div>
                <p style="font-weight:600;color:var(--dh-label)">{{ $row['label'] }}</p>
                <p style="font-size:.75rem;color:var(--dh-label-3)">{{ $row['when'] }}@if ($row['note']) · {{ $row['note'] }}@endif</p>
            </div>
            <div class="text-right" style="font-variant-numeric:tabular-nums">
                <p style="font-weight:600;color:var(--dh-label)">{{ $row['change'] }}</p>
                <p style="font-size:.75rem;color:var(--dh-label-3)">{{ PracticeLang::t('practice.ledger.balance') }}: {{ $row['balance'] }}</p>
            </div>
        </div>
    @empty
        <p style="color:var(--dh-label-3)">{{ PracticeLang::t('practice.ledger.empty') }}</p>
    @endforelse
</div>
