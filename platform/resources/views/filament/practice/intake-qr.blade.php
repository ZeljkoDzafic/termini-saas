<div class="space-y-4 text-center">
    @if ($svg)
        <div class="mx-auto w-64 rounded-2xl bg-white p-3 ring-1 ring-gray-950/5 [&_svg]:h-auto [&_svg]:w-full" id="dh-intake-qr">{!! $svg !!}</div>
        <p class="break-all text-xs text-gray-500">{{ $url }}</p>
        <div class="flex justify-center gap-2">
            <x-filament::button tag="a" :href="$url" target="_blank" color="gray" icon="heroicon-o-arrow-top-right-on-square">{{ __('practice.intake.qr_open') }}</x-filament::button>
            <x-filament::button color="gray" icon="heroicon-o-printer" x-on:click="const w = window.open(''); w.document.write('<html><body style=&quot;text-align:center;font-family:sans-serif;padding:40px&quot;><h2>{{ e(__('ui.intake_title')) }}</h2>' + document.getElementById('dh-intake-qr').innerHTML + '</body></html>'); w.document.close(); w.print();">{{ __('practice.intake.qr_print') }}</x-filament::button>
        </div>
    @endif
</div>
