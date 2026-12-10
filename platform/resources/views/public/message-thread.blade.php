@php
    $replyUrl = URL::temporarySignedRoute('thread.reply', now()->addDays(30), ['organization' => $organization->id, 'thread' => $thread->id]);
@endphp

<x-layouts.public :title="__('growth.messaging.public_title')">
    <section class="bg-canvas-100 min-h-[70vh] flex items-start justify-center px-4 py-16 sm:py-24">
        <div class="w-full max-w-lg">
            <div class="rounded-[1.75rem] bg-white p-6 shadow-[0_0_0_1px_rgba(0,0,0,.05),0_24px_60px_-24px_rgba(29,29,74,.25)] sm:p-8">
                <p class="text-sm font-semibold text-accent-600">{{ __('growth.messaging.public_title') }}</p>
                <p class="mt-2 font-semibold text-brand-950">{{ $organization->public_name ?? $organization->legal_name }}</p>
                <p class="text-sm text-stone-500">{{ __('growth.messaging.public_intro') }}</p>

                <div class="mt-6 space-y-3">
                    @foreach ($messages as $message)
                        <div class="flex {{ $message->direction === 'in' ? 'justify-end' : 'justify-start' }}">
                            <div class="max-w-[85%] rounded-2xl px-4 py-3 text-sm {{ $message->direction === 'in' ? 'bg-brand-950 text-white' : 'bg-stone-100 text-stone-800' }}">
                                <p class="whitespace-pre-line">{{ $message->body() }}</p>
                                <p class="mt-1 text-[11px] opacity-60 tabular-nums">{{ $message->created_at->format('d.m.Y. H:i') }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($state === 'sent')
                    <div class="mt-4 rounded-2xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{{ __('growth.messaging.public_sent') }}</div>
                @endif

                @if ($thread->isOpen())
                    <form method="post" action="{{ $replyUrl }}" class="mt-5 space-y-3">
                        @csrf
                        <textarea name="body" rows="3" required maxlength="2000" placeholder="{{ __('growth.messaging.public_placeholder') }}" class="w-full rounded-2xl border border-stone-200 px-4 py-3 text-sm focus:border-brand-950 focus:outline-none"></textarea>
                        <button type="submit" class="w-full rounded-2xl bg-brand-950 px-5 py-3 text-base font-semibold text-white transition hover:bg-brand-800 active:scale-[.98]">{{ __('growth.messaging.public_send') }}</button>
                    </form>
                @else
                    <p class="mt-5 text-sm text-stone-500">{{ __('growth.messaging.public_closed') }}</p>
                @endif
            </div>
        </div>
    </section>
</x-layouts.public>
