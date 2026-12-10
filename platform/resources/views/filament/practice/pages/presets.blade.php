@php
    use App\Filament\Practice\Support\PracticeLang;
    $card = 'background:var(--dh-surface);border-radius:var(--dh-radius-lg);box-shadow:0 0 0 1px var(--dh-separator),var(--dh-shadow-card);padding:1.125rem 1.25rem';
    $muted = 'font-size:.8125rem;color:var(--dh-label-3)';
    $input = 'width:100%;border-radius:.625rem;border:1px solid var(--dh-separator);padding:.5rem .75rem;font-size:.875rem;background:var(--dh-surface);color:var(--dh-label)';
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-5">
        <p style="{{ $muted }}">{{ PracticeLang::t('presets.ui.intro') }}</p>

        @if ($preset === null)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($catalog as $item)
                    <div style="{{ $card }}" wire:key="preset-{{ $item['key'] }}">
                        <div class="flex items-start justify-between gap-2">
                            <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;color:var(--dh-label)">{{ $item['name'] }}</h3>
                            @if (isset($applied[$item['key']]))
                                <span style="{{ $muted }}">{{ PracticeLang::t('presets.ui.applied_before') }}</span>
                            @endif
                        </div>
                        <p class="mt-1" style="{{ $muted }}">{{ \Illuminate\Support\Str::limit($item['description'], 160) }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-filament::button size="sm" wire:click="select('{{ $item['key'] }}')">{{ PracticeLang::t('presets.ui.preview') }}</x-filament::button>
                            @if ($item['custom'])
                                <x-filament::button size="sm" color="gray" wire:click="deleteCustom('{{ $item['key'] }}')" wire:confirm="{{ PracticeLang::t('presets.ui.custom_delete') }}?">{{ PracticeLang::t('presets.ui.custom_delete') }}</x-filament::button>
                            @else
                                <x-filament::button size="sm" color="gray" wire:click="duplicate('{{ $item['key'] }}')">{{ PracticeLang::t('presets.ui.custom_duplicate') }}</x-filament::button>
                            @endif
                            <x-filament::button size="sm" color="gray" wire:click="export('{{ $item['key'] }}')">{{ PracticeLang::t('presets.ui.custom_export') }}</x-filament::button>
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($exportJson !== null)
                <div style="{{ $card }}">
                    <h3 style="font-weight:600;color:var(--dh-label)">{{ PracticeLang::t('presets.ui.export_title') }}</h3>
                    <textarea readonly rows="10" style="{{ $input }};font-family:monospace;font-size:.75rem" onclick="this.select()">{{ $exportJson }}</textarea>
                </div>
            @endif

            <div style="{{ $card }}">
                <h3 style="font-family:var(--dh-font-display);font-weight:600;font-size:1.0625rem;color:var(--dh-label)">{{ PracticeLang::t('presets.ui.custom_heading') }}</h3>
                <label class="mt-3 block" style="{{ $muted }}">{{ PracticeLang::t('presets.ui.custom_name') }}
                    <input type="text" wire:model="customName" maxlength="80" style="{{ $input }}">
                </label>
                @error('customName') <p class="mt-1 text-sm" style="color:#d92d20">{{ $message }}</p> @enderror
                <div class="mt-3"><x-filament::button size="sm" wire:click="saveCurrent">{{ PracticeLang::t('presets.ui.custom_save') }}</x-filament::button></div>
                <label class="mt-4 block" style="{{ $muted }}">{{ PracticeLang::t('presets.ui.custom_import_label') }}
                    <textarea wire:model="importJson" rows="5" style="{{ $input }};font-family:monospace;font-size:.75rem"></textarea>
                </label>
                <div class="mt-3"><x-filament::button size="sm" color="gray" wire:click="import">{{ PracticeLang::t('presets.ui.custom_import') }}</x-filament::button></div>
            </div>
        @else
            <div style="{{ $card }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 style="font-family:var(--dh-font-display);font-weight:650;font-size:1.25rem;color:var(--dh-label)">{{ $preset['name'] }}</h3>
                    <x-filament::button size="sm" color="gray" wire:click="clearSelection">{{ PracticeLang::t('presets.ui.back') }}</x-filament::button>
                </div>
                <p class="mt-1" style="{{ $muted }}">{{ $preset['description'] }}</p>
                <p class="mt-2" style="{{ $muted }}">
                    {{ PracticeLang::t('presets.ui.recommended_plan', ['plan' => $planLabel]) }}
                    · {{ PracticeLang::t('presets.ui.terminology_'.$preset['terminology']['client']) }}
                    · {{ PracticeLang::t('presets.ui.services_count', ['count' => count($preset['services'])]) }}
                </p>
                <p class="mt-1" style="{{ $muted }}">{{ PracticeLang::t('presets.ui.prices_note') }}</p>
                @if ($requiresNote)
                    <p class="mt-1" style="{{ $muted }}">{{ PracticeLang::t('presets.ui.requires_note') }}</p>
                @endif
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div style="{{ $card }}">
                    <h4 style="font-weight:600;color:var(--dh-label)">{{ PracticeLang::t('presets.ui.sections_heading') }}</h4>
                    @foreach ($sectionOptions as $section)
                        <label class="mt-2 flex items-center gap-2 text-sm" style="color:var(--dh-label)">
                            <input type="checkbox" wire:model.live="sections" value="{{ $section }}"> {{ PracticeLang::t('presets.sections.'.$section) }}
                        </label>
                    @endforeach
                </div>
                @if (count($preset['groups']) > 1)
                    <div style="{{ $card }}">
                        <h4 style="font-weight:600;color:var(--dh-label)">{{ PracticeLang::t('presets.ui.groups_heading') }}</h4>
                        @foreach ($preset['groups'] as $group)
                            <label class="mt-2 flex items-center gap-2 text-sm" style="color:var(--dh-label)">
                                <input type="checkbox" wire:model.live="groups" value="{{ $group['code'] }}"> {{ $group['name'] }}
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap gap-2">
                <x-filament::button color="gray" wire:click="previewApply">{{ PracticeLang::t('presets.ui.preview') }}</x-filament::button>
                <x-filament::button wire:click="apply" wire:loading.attr="disabled">{{ PracticeLang::t('presets.ui.apply') }}</x-filament::button>
            </div>

            @if ($preview !== null)
                <div style="{{ $card }}">
                    <p style="font-weight:600;color:var(--dh-label)">{{ PracticeLang::t('presets.ui.preview_counts', ['create' => $previewCounts['create'], 'exists' => $previewCounts['exists'], 'skip' => $previewCounts['skip']]) }}</p>
                    <p style="{{ $muted }}">{{ PracticeLang::t('presets.ui.preview_hint') }}</p>
                    <ul class="mt-3 divide-y text-sm" style="border-color:var(--dh-separator)">
                        @foreach ($preview as $row)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-1.5">
                                <span style="color:var(--dh-label)"><span style="{{ $muted }}">{{ PracticeLang::t('presets.sections.'.$row['section']) }}</span> · {{ $row['label'] }}</span>
                                <span style="{{ $muted }}">{{ PracticeLang::t('presets.ui.action_'.$row['action']) }}@if ($row['reason'] !== null) — {{ $row['reason'] }}@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($vouchers !== '')
                <p style="{{ $muted }}">{{ PracticeLang::t('presets.ui.vouchers_hint', ['amounts' => $vouchers]) }}</p>
            @endif

            @if (count($preset['checklist']) > 0)
                <div style="{{ $card }}">
                    <h4 style="font-weight:600;color:var(--dh-label)">{{ PracticeLang::t('presets.ui.checklist_heading') }}</h4>
                    <ol class="mt-2 list-decimal pl-5 text-sm" style="color:var(--dh-label)">
                        @foreach ($preset['checklist'] as $item)
                            <li>{{ $item['text'] }}</li>
                        @endforeach
                    </ol>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
