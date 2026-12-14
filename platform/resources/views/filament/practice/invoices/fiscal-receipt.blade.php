<div class="space-y-6">
    @forelse ($receipts as $receipt)
        <div class="space-y-2 border-b border-gray-100 pb-4 last:border-0 dark:border-white/5" data-fiscal-receipt>
            <p class="text-sm font-semibold">{{ __('practice.fiscal.kind_'.$receipt->kind->value) }} · <span class="font-mono">{{ $receipt->fiscal_number }}</span></p>
            @if ($receipt->print_error)
                <p class="text-sm text-warning-600">{{ __('practice.fiscal.receipt_print_error') }}</p>
            @endif
            @if ($receipt->verification_url)
                <p class="text-sm"><a class="underline" href="{{ $receipt->verification_url }}" target="_blank" rel="noopener noreferrer">{{ __('practice.fiscal.receipt_verify') }}</a></p>
            @endif
            @if ($receipt->hasImage())
                {{-- Jedini dozvoljen izgled fiskalnog racuna je slika iz odgovora uredjaja (polje journal se ne stampa). --}}
                @if ($receipt->image_format === 'Png')
                    <img class="max-w-xs border" alt="{{ $receipt->fiscal_number }}" src="data:image/png;base64,{{ $receipt->image }}">
                @elseif ($receipt->image_format === 'Pdf')
                    <iframe class="h-96 w-full border" title="{{ $receipt->fiscal_number }}" src="data:application/pdf;base64,{{ $receipt->image }}"></iframe>
                @else
                    <iframe class="h-96 w-full border" sandbox title="{{ $receipt->fiscal_number }}" srcdoc="{{ $receipt->image }}"></iframe>
                @endif
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-500">{{ __('practice.fiscal.no_receipts') }}</p>
    @endforelse
</div>
