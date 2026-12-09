<div class="space-y-3">
    @forelse ($messages as $message)
        <div class="flex {{ $message->direction === 'out' ? 'justify-end' : 'justify-start' }}">
            <div class="max-w-[80%] rounded-xl px-4 py-2 text-sm {{ $message->direction === 'out' ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-900 dark:bg-white/10 dark:text-white' }}">
                <p class="text-xs opacity-70">{{ $message->direction === 'out' ? __('growth.messaging.from_you') : __('growth.messaging.from_client') }} · {{ $message->created_at->format('d.m.Y. H:i') }}</p>
                <p class="mt-1 whitespace-pre-line">{{ $message->body() }}</p>
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-500">—</p>
    @endforelse
</div>
