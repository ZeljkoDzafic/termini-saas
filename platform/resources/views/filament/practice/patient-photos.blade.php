@php use App\Filament\Practice\Support\PracticeOptions; @endphp
<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" data-patient-photos>
    @foreach ($documents as $document)
        @continue (! ($document->malware_status === 'clean' || ($document->malware_status === 'pending' && ($document->metadata['sanitized'] ?? false) === true)))
        @php $url = route('filament.practice.document', ['document' => $document->id]); @endphp
        <a href="{{ $url }}" target="_blank" rel="noopener" class="group block overflow-hidden rounded-xl bg-gray-50 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
            @if (in_array($document->mime_type, ['image/jpeg', 'image/png'], true))
                <img src="{{ $url }}" alt="" loading="lazy" class="aspect-square w-full object-cover transition group-hover:opacity-90">
            @else
                <span class="flex aspect-square items-center justify-center text-xs font-semibold uppercase text-gray-500">{{ pathinfo($document->filename, PATHINFO_EXTENSION) }}</span>
            @endif
            <span class="block px-2 py-1.5 text-[11px] text-gray-500 tabular-nums">{{ $document->created_at->setTimezone(PracticeOptions::timezone())->format('d.m.Y H:i') }}@if (! empty($document->metadata['note'])) · {{ $document->metadata['note'] }}@endif</span>
        </a>
    @endforeach
</div>
