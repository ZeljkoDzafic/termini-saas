@php $rows = $this->getRows(); @endphp
<x-filament-widgets::widget>
    <x-filament::section :heading="__('pricing.admin.title')" :description="__('pricing.admin.note')">
        <table class="w-full text-sm" data-testid="pricing-overview">
            <thead><tr>
                <th class="text-start">{{ __('pricing.admin.plan') }}</th>
                <th class="text-start">{{ __('pricing.admin.price') }}</th>
                <th class="text-start">{{ __('pricing.admin.organizations') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr data-plan="{{ $row['plan_code'] }}">
                    <td>{{ $row['name'] }}</td>
                    <td>
                        @if (collect($row['prices'])->filter()->isEmpty())
                            {{ __('pricing.on_request') }}
                        @else
                            {{ collect($row['prices'])->filter()->implode(' · ') }}
                        @endif
                    </td>
                    <td>{{ $row['organizations'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-filament::section>
</x-filament-widgets::widget>
