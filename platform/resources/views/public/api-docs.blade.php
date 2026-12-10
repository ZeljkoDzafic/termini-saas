<x-layouts.public :title="__('api_access.docs_title')" :description="__('api_access.docs_intro')">
    <section class="bg-white">
        <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8 py-16 sm:py-24">
            <h1 class="text-4xl sm:text-5xl font-bold tracking-[-0.04em] text-brand-950">{{ __('api_access.docs_title') }}</h1>
            <p class="mt-5 text-lg leading-relaxed text-stone-600">{{ __('api_access.docs_intro') }}</p>
            <p class="mt-3 text-base leading-relaxed text-stone-600">{{ __('api_access.docs_auth') }}</p>
            <p class="mt-4"><a class="font-semibold text-accent-600 underline" href="{{ route('public.api-docs.contract') }}">{{ __('api_access.docs_raw') }}</a></p>

            @foreach ($groups as $tag => $operations)
                <h2 class="mt-12 text-xl font-semibold tracking-tight text-brand-950">{{ $tag }}</h2>
                <ul class="mt-4 divide-y divide-stone-100 rounded-2xl bg-[#f5f5f7] px-5">
                    @foreach ($operations as $op)
                        <li class="py-3" data-operation="{{ $op['method'] }} {{ $op['path'] }}">
                            <p class="font-mono text-sm text-brand-950"><span class="font-semibold uppercase">{{ $op['method'] }}</span> {{ $op['path'] }}
                                <span class="ml-2 rounded-full bg-white px-2 py-0.5 text-xs font-sans text-stone-500">{{ $op['secured'] ? __('api_access.docs_secured') : __('api_access.docs_open') }}</span>
                            </p>
                            @if ($op['summary'] !== '')
                                <p class="mt-1 text-sm text-stone-600">{{ $op['summary'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>
</x-layouts.public>
