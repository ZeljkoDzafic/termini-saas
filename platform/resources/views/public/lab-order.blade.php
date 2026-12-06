<x-layouts.public :title="__('ui.lab_title').' '.$order->code()">
    <div class="bg-[#f5f5f7] min-h-[70vh]">
        <div class="mx-auto max-w-2xl px-4 py-10">
            <div class="rounded-3xl bg-white p-8 shadow-sm ring-1 ring-black/[.04]">
                <p class="text-sm font-semibold text-brand-700">{{ $practice }} → {{ $order->lab_name }}</p>
                <h1 class="mt-1 text-2xl font-bold tracking-tight text-brand-950">{{ __('ui.lab_title') }} {{ $order->code() }}</h1>
                @if (session('lab_saved'))
                    <p class="mt-4 rounded-xl bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-emerald-200" role="status">✓ {{ __('ui.lab_saved') }}</p>
                @endif
                <dl class="mt-6 grid gap-4 sm:grid-cols-2 text-sm">
                    <div><dt class="text-stone-500">{{ __('ui.lab_patient') }}</dt><dd class="font-semibold text-stone-900">{{ $initials ?: '—' }}</dd></div>
                    <div><dt class="text-stone-500">{{ __('ui.lab_work') }}</dt><dd class="font-semibold text-stone-900">{{ __('practice.lab.types.'.$order->work_type) }}</dd></div>
                    <div><dt class="text-stone-500">{{ __('ui.lab_teeth') }}</dt><dd class="font-semibold text-stone-900">{{ $order->teeth ?: '—' }}</dd></div>
                    <div><dt class="text-stone-500">{{ __('ui.lab_shade') }}</dt><dd class="font-semibold text-stone-900">{{ $order->shade ?: '—' }}</dd></div>
                    <div><dt class="text-stone-500">{{ __('ui.lab_due') }}</dt><dd class="font-semibold text-stone-900">{{ $order->due_date?->format('d.m.Y.') ?? '—' }}</dd></div>
                    <div><dt class="text-stone-500">{{ __('ui.lab_status') }}</dt><dd class="font-semibold text-stone-900">{{ __('practice.lab.status.'.$order->status) }}</dd></div>
                </dl>
                @if ($order->instructions)
                    <div class="mt-5 whitespace-pre-line rounded-2xl bg-stone-50 p-4 text-sm text-stone-800 ring-1 ring-black/[.04]">{{ $order->instructions }}</div>
                @endif

                @if (! in_array($order->status, ['delivered', 'cancelled'], true))
                    <form method="POST" action="{{ $action }}" class="mt-6 space-y-4 border-t border-stone-200 pt-6">
                        @csrf
                        <div class="flex flex-wrap gap-2">
                            @foreach (\App\Domain\Clinical\Lab\LabOrderService::LAB_STATUSES as $st)
                                <label class="cursor-pointer rounded-full px-4 py-2 text-sm font-semibold ring-1 ring-black/10 has-[:checked]:bg-brand-950 has-[:checked]:text-white">
                                    <input type="radio" name="status" value="{{ $st }}" class="sr-only" @checked($order->status === $st || ($order->status === 'sent' && $st === 'accepted'))>{{ __('practice.lab.status.'.$st) }}
                                </label>
                            @endforeach
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="lab-price" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.lab_price') }} ({{ $order->currency === 'BAM' ? 'KM' : $order->currency }})</label>
                                <input id="lab-price" name="lab_price" type="number" step="0.01" min="0" value="{{ $order->lab_price }}" class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5">
                            </div>
                            <div>
                                <label for="lab-due" class="mb-1 block text-sm font-medium text-stone-800">{{ __('ui.lab_due') }}</label>
                                <input id="lab-due" name="due_date" type="date" value="{{ $order->due_date?->toDateString() }}" class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5">
                            </div>
                        </div>
                        <textarea name="lab_note" rows="2" placeholder="{{ __('ui.lab_note') }}" class="w-full rounded-xl border border-stone-300 px-3.5 py-2.5">{{ $order->lab_note }}</textarea>
                        @error('status') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-6 py-3.5 font-semibold text-white">{{ __('ui.lab_save') }}</button>
                    </form>
                @endif
            </div>
            <p class="mt-4 text-center text-xs text-stone-400">{{ __('ui.lab_privacy') }}</p>
        </div>
    </div>
</x-layouts.public>
