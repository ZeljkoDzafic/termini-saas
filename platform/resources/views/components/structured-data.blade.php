{{-- Organization, WebSite and SoftwareApplication JSON-LD for the home page (schema.org). No Offer: prices come from
     config/pricing.php and are published on the pricing page, not duplicated here. No ratings, no social profiles. --}}
@php
    $brand = (string) config('app.name');
    $locales = ['sr', 'sr-Cyrl', 'bs', 'hr', 'sl', 'mk', 'en'];
    $graph = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                '@id' => url('/').'#organization',
                'name' => $brand,
                'legalName' => (string) config('legal.company.legal_name'),
                'url' => url('/'),
                'logo' => url('/icons/icon-192.png'),
            ],
            [
                '@type' => 'WebSite',
                '@id' => url('/').'#website',
                'url' => url('/'),
                'name' => $brand,
                'inLanguage' => str_replace('_', '-', app()->getLocale()),
                'publisher' => ['@id' => url('/').'#organization'],
            ],
            [
                '@type' => 'SoftwareApplication',
                'name' => $brand,
                'url' => route('public.for-practices'),
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'description' => __('ui.meta_description', ['brand' => $brand]),
                'inLanguage' => $locales,
                'publisher' => ['@id' => url('/').'#organization'],
            ],
        ],
    ];
@endphp
<script type="application/ld+json">{!! json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
