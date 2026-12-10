@php
    $data = $this->intakeData ?? [];
    $answers = $data['answers'] ?? [];
    $alerts = array_filter([
        ($answers['allergies'] ?? '') !== '' ? __('practice.intake.fields.allergies').': '.$answers['allergies'] : null,
        ($answers['pregnant'] ?? false) ? __('ui.intake_pregnant') : null,
        ...array_map(fn ($c) => __('ui.intake_condition_'.$c), $answers['conditions'] ?? []),
    ]);
@endphp
<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-3">
        <x-filament::section class="lg:col-span-1">
            <x-slot name="heading">{{ __('practice.intake.section_person') }}</x-slot>
            <dl class="space-y-3 text-sm">
                <div><dt class="text-gray-500">{{ __('practice.intake.fields.name') }}</dt><dd class="font-semibold text-gray-950 dark:text-white">{{ $data['name'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.intake.fields.dob') }}</dt><dd class="text-gray-950 dark:text-white">{{ ($data['date_of_birth'] ?? null) ? \Carbon\CarbonImmutable::parse($data['date_of_birth'])->format('d.m.Y.') : '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.intake.fields.contact') }}</dt><dd class="text-gray-950 dark:text-white">{{ $data['contact'] ?? '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.intake.fields.reason') }}</dt><dd class="text-gray-950 dark:text-white">{{ ($answers['reason'] ?? '') !== '' ? $answers['reason'] : '—' }}</dd></div>
            </dl>
        </x-filament::section>

        <x-filament::section class="lg:col-span-2">
            <x-slot name="heading">{{ ($data['form'] ?? []) !== [] ? __('intake_forms.form_heading') : __('practice.intake.section_health') }}</x-slot>
            @if (($data['form'] ?? []) !== [])
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    @foreach ($data['form'] as $row)
                        <div class="sm:col-span-2"><dt class="text-gray-500">{{ $row['label'] }}@if ($row['health']) · {{ __('intake_forms.scope_health') }}@endif</dt><dd class="whitespace-pre-line text-gray-950 dark:text-white">{{ $row['value'] }}</dd></div>
                    @endforeach
                </dl>
            @else
            @if ($alerts !== [])
                <div class="mb-4 rounded-xl bg-danger-50 px-4 py-3 text-sm text-danger-800 ring-1 ring-danger-200 dark:bg-danger-500/10 dark:text-danger-300" role="alert">
                    <p class="font-semibold">{{ __('practice.intake.alerts') }}</p>
                    <ul class="mt-1 list-inside list-disc">@foreach ($alerts as $alert)<li>{{ $alert }}</li>@endforeach</ul>
                </div>
            @endif
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">{{ __('practice.intake.fields.allergies') }}</dt><dd class="text-gray-950 dark:text-white">{{ ($answers['allergies'] ?? '') !== '' ? $answers['allergies'] : '—' }}</dd></div>
                <div><dt class="text-gray-500">{{ __('practice.intake.fields.medications') }}</dt><dd class="text-gray-950 dark:text-white">{{ ($answers['medications'] ?? '') !== '' ? $answers['medications'] : '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-gray-500">{{ __('practice.intake.fields.notes') }}</dt><dd class="whitespace-pre-line text-gray-950 dark:text-white">{{ ($answers['notes'] ?? '') !== '' ? $answers['notes'] : '—' }}</dd></div>
            </dl>
            <p class="mt-4 text-xs text-gray-500">{{ __('practice.intake.copy_hint') }}</p>
            @endif
        </x-filament::section>

        <x-filament::section class="lg:col-span-3">
            <x-slot name="heading">{{ __('intake_forms.consents_heading') }}</x-slot>
            @forelse ($this->consentRows as $row)
                <p class="text-sm text-gray-950 dark:text-white">{{ __('intake_forms.consent_row', ['scope' => $row['label'], 'version' => $row['version'], 'date' => $row['granted']]) }}@if ($row['revoked']) <span class="font-semibold text-danger-600">· {{ __('intake_forms.consent_revoked_row', ['date' => $row['revoked']]) }}</span>@endif</p>
            @empty
                <p class="text-sm text-gray-500">{{ __('intake_forms.consents_none') }}</p>
            @endforelse
        </x-filament::section>
    </div>
</x-filament-panels::page>
