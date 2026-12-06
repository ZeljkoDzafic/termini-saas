@php
    $tone = ['receipt' => 'success', 'usage' => 'primary', 'adjustment' => 'warning', 'waste' => 'gray'];
    $fmt = fn ($v) => rtrim(rtrim((string) $v, '0'), '.');
@endphp
@if ($movements->isEmpty())
    <p class="text-sm text-gray-500">{{ __('practice.inventory.no_movements') }}</p>
@else
    <div class="overflow-x-auto">
        <table class="w-full text-sm" data-inventory-movements>
            <thead>
                <tr class="text-xs uppercase tracking-wide text-gray-500">
                    <th class="py-2 pe-3 text-start font-medium">{{ __('practice.inventory.fields.date') }}</th>
                    <th class="py-2 pe-3 text-start font-medium">{{ __('practice.inventory.fields.type') }}</th>
                    <th class="py-2 pe-3 text-end font-medium">{{ __('practice.inventory.fields.quantity') }}</th>
                    <th class="py-2 pe-3 text-end font-medium">{{ __('practice.inventory.fields.balance') }}</th>
                    <th class="py-2 pe-3 text-start font-medium">{{ __('practice.inventory.fields.lot') }}</th>
                    <th class="py-2 text-start font-medium">{{ __('practice.inventory.fields.note') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($movements as $m)
                    <tr>
                        <td class="py-2 pe-3 tabular-nums whitespace-nowrap">{{ $m->created_at->setTimezone($tz)->format('d.m.Y H:i') }}</td>
                        <td class="py-2 pe-3"><x-filament::badge :color="$tone[$m->type] ?? 'gray'" class="inline-flex">{{ __('practice.inventory.types.'.$m->type) }}</x-filament::badge></td>
                        <td @class(['py-2 pe-3 text-end tabular-nums font-semibold', 'text-success-600' => (float) $m->quantity > 0, 'text-danger-600' => (float) $m->quantity < 0])>{{ (float) $m->quantity > 0 ? '+' : '' }}{{ $fmt($m->quantity) }}</td>
                        <td class="py-2 pe-3 text-end tabular-nums">{{ $fmt($m->balance_after) }}</td>
                        <td class="py-2 pe-3 text-gray-600">{{ $m->lot_number }}@if ($m->expires_on) <span @class(['text-xs', 'text-danger-600 font-semibold' => $m->expires_on->isPast(), 'text-gray-500' => ! $m->expires_on->isPast()])>· {{ $m->expires_on->format('d.m.Y') }}</span>@endif</td>
                        <td class="py-2 text-gray-600">{{ $m->note }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
