<div class="space-y-4 text-center">
    @if ($svg)
        <div class="mx-auto w-64 rounded-2xl bg-white p-3 ring-1 ring-gray-950/5 [&_svg]:h-auto [&_svg]:w-full" id="dh-link-qr">{!! $svg !!}</div>
        <p class="break-all text-xs text-gray-500">{{ $url }}</p>
    @endif
</div>
