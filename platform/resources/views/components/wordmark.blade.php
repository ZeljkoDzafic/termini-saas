@props(['class' => 'h-8', 'dark' => false])

{{-- Wordmark: znak + "NađiTermin" u display fontu (HTML tekst, pa prati temu i jezik). --}}
<span {{ $attributes->class(['inline-flex items-center gap-2.5']) }}>
    <x-brand-mark class="h-9 w-9 shrink-0 {{ $dark ? 'text-brand-500' : 'text-brand-600' }}" />
    <span class="nt-wordmark text-[1.2rem] sm:text-[1.35rem]">{{ config('app.name') }}</span>
</span>
