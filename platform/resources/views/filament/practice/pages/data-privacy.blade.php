@php
    use App\Filament\Practice\Support\PracticeLang;
    $pending = $this->pending();
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-4">
        @if ($this->isOwner())
            <section style="background:var(--dh-surface);border-radius:var(--dh-radius-lg);box-shadow:0 0 0 1px var(--dh-separator),var(--dh-shadow-card)" class="px-5 py-4">
                <h2 class="text-base font-semibold">{{ PracticeLang::t('privacy.panel_export_title') }}</h2>
                <p style="color: var(--dh-label-2)" class="mt-1 max-w-3xl text-sm">{{ PracticeLang::t('privacy.panel_export_hint') }}</p>
            </section>
        @endif

        <section style="background:var(--dh-surface);border-radius:var(--dh-radius-lg);box-shadow:0 0 0 1px var(--dh-separator),var(--dh-shadow-card)" class="px-5 py-4">
            <h2 class="text-base font-semibold">{{ PracticeLang::t('privacy.portal_delete_title') }}</h2>
            @if ($pending?->status === 'scheduled')
                <p style="color: var(--dh-label-2)" class="mt-1 max-w-3xl text-sm">{{ PracticeLang::t('privacy.portal_delete_scheduled', ['date' => (string) $pending->scheduled_for?->timezone(config('app.display_timezone', 'UTC'))->format('d.m.Y.')]) }}</p>
            @else
                <p style="color: var(--dh-label-2)" class="mt-1 max-w-3xl text-sm">{{ PracticeLang::t('privacy.portal_delete_intro', ['days' => \App\Domain\Privacy\AccountDeletionService::graceDays()]) }}</p>
            @endif
        </section>
    </div>
</x-filament-panels::page>
