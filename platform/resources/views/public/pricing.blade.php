@php
    $brand = (string) config('app.name');
    $schema = $offers === [] ? null : [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => $brand,
        'applicationCategory' => 'BusinessApplication',
        'inLanguage' => str_replace('_', '-', app()->getLocale()),
        'offers' => $offers,
    ];
@endphp
<x-layouts.public :title="__('pricing.meta_title')" :description="__('pricing.meta_description')" :jsonLd="$schema">

    <section class="bg-white scroll-mt-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8 py-24 sm:py-32">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold tracking-wide text-accent-600">{{ __('ui.b2b_pricing_eyebrow') }}</p>
                <h1 class="mt-3 text-4xl sm:text-6xl font-extrabold tracking-[-0.03em] text-brand-950 text-balance">{{ __('ui.b2b_pricing_title') }}</h1>
                <p class="mx-auto mt-5 max-w-xl text-lg text-stone-500">{{ __('ui.b2b_pricing_body') }}</p>
                @unless ($anyPrice)
                    <p class="mx-auto mt-6 max-w-xl rounded-2xl bg-canvas-100 px-5 py-4 text-base text-stone-700" data-testid="pricing-pending">{{ __('pricing.pending') }}</p>
                @endunless
            </div>

            <div class="mt-12">
                <x-pricing.plans />
            </div>
        </div>
    </section>
</x-layouts.public>
