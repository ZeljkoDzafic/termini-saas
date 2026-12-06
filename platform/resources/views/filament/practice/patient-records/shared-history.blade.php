@php
    $t = fn (string $key): string => \App\Filament\Practice\Support\PracticeLang::t('practice.shared_history.'.$key);
    $finding = fn (string $code): string => \App\Domain\Clinical\Odontogram\OdontogramFinding::tryFrom($code)?->label() ?? $code;
@endphp

<div class="space-y-6">
    @forelse ($sources as $source)
        <section class="rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10">
            <header class="flex flex-wrap items-baseline justify-between gap-2 border-b border-gray-950/5 px-5 py-3 dark:border-white/10">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ $source['organization'] }}</h3>
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $source['granted_until'] ? $t('until').' '.$source['granted_until'] : $t('until_revoked') }}
                </span>
            </header>

            <div class="grid gap-5 px-5 py-4 sm:grid-cols-2">
                @if (in_array('allergies', $source['scopes'], true))
                    <div>
                        <h4 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $t('allergies') }}</h4>
                        <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-gray-300">
                            @forelse ($source['allergies'] as $a)
                                <li>
                                    @if ($a['critical'])<span class="me-1 rounded-full bg-danger-50 px-2 py-0.5 text-xs font-semibold text-danger-700 dark:bg-danger-500/10 dark:text-danger-400">{{ $t('critical') }}</span>@endif
                                    {{ $a['text'] }}@if ($a['reaction']) <span class="text-gray-500">· {{ $a['reaction'] }}</span>@endif
                                </li>
                            @empty
                                <li class="text-gray-500">{{ $t('none') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endif

                @if (in_array('medications', $source['scopes'], true))
                    <div>
                        <h4 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $t('medications') }}</h4>
                        <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-gray-300">
                            @forelse ($source['medications'] as $m)
                                <li>{{ $m['text'] }}@if ($m['dosage']) <span class="text-gray-500">· {{ $m['dosage'] }}</span>@endif</li>
                            @empty
                                <li class="text-gray-500">{{ $t('none') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endif

                @if (in_array('dental_history', $source['scopes'], true))
                    <div class="sm:col-span-2">
                        <h4 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $t('dental_history') }}</h4>
                        <ul class="mt-2 divide-y divide-gray-950/5 text-sm text-gray-700 dark:divide-white/10 dark:text-gray-300">
                            @forelse ($source['dental_history'] as $h)
                                <li class="flex justify-between gap-4 py-1.5"><span>{{ $t('tooth') }} {{ $h['tooth'] }} · {{ $finding($h['code']) }}</span><span class="shrink-0 tabular-nums text-gray-500">{{ $h['date'] }}</span></li>
                            @empty
                                <li class="py-1.5 text-gray-500">{{ $t('none') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endif

                @if (in_array('documents', $source['scopes'], true))
                    <div class="sm:col-span-2">
                        <h4 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $t('documents') }}</h4>
                        <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-gray-300">
                            @forelse ($source['documents'] as $d)
                                <li class="flex justify-between gap-4"><span class="truncate">{{ $d['name'] }}</span><span class="shrink-0 tabular-nums text-gray-500">{{ $d['date'] }}</span></li>
                            @empty
                                <li class="text-gray-500">{{ $t('none') }}</li>
                            @endforelse
                        </ul>
                    </div>
                @endif
            </div>
        </section>
    @empty
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $t('empty') }}</p>
    @endforelse

    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $t('audit_note') }}</p>
</div>
