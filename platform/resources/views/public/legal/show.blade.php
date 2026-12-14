@php
    $doc = trans('legal.pages.'.$page);
    $t = fn (string $text) => str_replace(
        array_map(fn ($k) => ':'.$k, array_keys($params)),
        array_values($params),
        $text,
    );
    $th = 'bg-stone-100 px-3 py-2 text-left font-semibold';
    $td = 'border-b border-stone-200 px-3 py-2 align-top';
@endphp
<x-legal.document :page="$page" :title="$doc['title']" :description="$t($doc['lead'])">
    <h1 class="mb-4 text-3xl sm:text-4xl font-extrabold tracking-[-0.03em] text-brand-950">{{ $doc['title'] }}</h1>
    <p class="mb-8 text-lg text-stone-600">{{ $t($doc['lead']) }}</p>

    <div class="space-y-8 text-stone-700 leading-relaxed text-[0.95rem]">
    @foreach($doc['sections'] as $section)
        <section>
            <h2 class="mb-2 text-lg font-semibold tracking-tight text-brand-950">{{ $t($section['h']) }}</h2>
            @foreach(($section['p'] ?? []) as $paragraph)<p class="mb-3">{{ $t($paragraph) }}</p>@endforeach
            @if(! empty($section['ul']))
                <ul class="list-disc space-y-1 pl-5">@foreach($section['ul'] as $item)<li>{{ $t($item) }}</li>@endforeach</ul>
            @endif

            @switch($section['block'] ?? null)
                @case('inventory')
                    <div class="my-4 overflow-x-auto"><table class="w-full text-sm" data-legal-block="inventory">
                        <thead><tr>@foreach(trans('legal.inventory.head') as $h)<th scope="col" class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                        <tbody>@foreach(trans('legal.inventory.rows') as $row)<tr>@foreach($row as $cell)<td class="{{ $td }}">{{ $t($cell) }}</td>@endforeach</tr>@endforeach</tbody>
                    </table></div>
                    @break
                @case('processors')
                    <div class="my-4 overflow-x-auto"><table class="w-full text-sm" data-legal-block="processors">
                        <thead><tr>@foreach(trans('legal.processors.head') as $h)<th scope="col" class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                        <tbody>
                            @forelse($processors as $row)
                                <tr data-processor="{{ $row['key'] }}">
                                    <td class="{{ $td }}">{{ $t(trans('legal.sub.'.$row['key'].'.name')) }}</td>
                                    <td class="{{ $td }}">{{ $t(trans('legal.sub.'.$row['key'].'.purpose')) }}</td>
                                    <td class="{{ $td }}">{{ $t(trans('legal.sub.'.$row['key'].'.data')) }}</td>
                                    <td class="{{ $td }}">{{ $t(trans('legal.sub.'.$row['key'].'.location')) }}</td>
                                    <td class="{{ $td }}">{{ trans('legal.processors.type_'.$row['type']) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="{{ $td }}">{{ __('legal.processors.none') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    <p class="text-xs text-stone-500">{{ $t(__('legal.processors.note')) }}</p>
                    @break
                @case('cookies')
                    <div class="my-4 overflow-x-auto"><table class="w-full text-sm" data-legal-block="cookies">
                        <thead><tr>@foreach(trans('legal.cookies.head') as $h)<th scope="col" class="{{ $th }}">{{ $h }}</th>@endforeach</tr></thead>
                        <tbody>@foreach($cookies as $c)<tr data-cookie="{{ $c['key'] }}"><td class="{{ $td }}">{{ $c['name'] }}</td><td class="{{ $td }}">{{ __('legal.cookies.'.$c['key'].'.purpose') }}</td><td class="{{ $td }}">{{ $c['lifetime'] }}</td><td class="{{ $td }}">{{ __('legal.cookies.'.$c['key'].'.type') }}</td></tr>@endforeach</tbody>
                    </table></div>
                    @break
                @case('company')
                    <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-[14rem_1fr]" data-legal-block="company">
                        @foreach(['legal_name', 'name', 'address', 'country', 'tax_id', 'email', 'phone', 'privacy_email'] as $field)
                            <dt class="font-semibold">{{ __('legal.company.'.$field) }}</dt>
                            <dd>{{ ($company[$field] ?? null) ?: '[POPUNITI]' }}</dd>
                        @endforeach
                    </dl>
                    @break
                @case('request_form')
                    @if(session('legal_sent'))<p class="font-semibold text-emerald-800" role="status">{{ __('legal.request.sent') }}</p>@endif
                    @if($canSend)
                        <form method="POST" action="{{ route('legal.request.submit') }}" data-legal-block="request-form" class="mt-4 space-y-4">
                            @csrf
                            @php $input = 'mt-1 block w-full max-w-lg rounded-lg border border-stone-300 px-3 py-2'; @endphp
                            <div><label for="kind" class="font-semibold">{{ __('legal.request.kind') }}</label>
                                <select id="kind" name="kind" required class="{{ $input }}">@foreach(['access', 'rectification', 'erasure', 'objection', 'other'] as $k)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ __('legal.request.kinds.'.$k) }}</option>@endforeach</select></div>
                            <div><label for="name" class="font-semibold">{{ __('legal.request.name') }}</label>
                                <input id="name" name="name" type="text" required maxlength="120" value="{{ old('name') }}" autocomplete="name" class="{{ $input }}"></div>
                            <div><label for="contact" class="font-semibold">{{ __('legal.request.contact') }}</label>
                                <input id="contact" name="contact" type="email" required maxlength="190" value="{{ old('contact') }}" autocomplete="email" class="{{ $input }}"></div>
                            <div><label for="details" class="font-semibold">{{ __('legal.request.details') }}</label>
                                <textarea id="details" name="details" rows="5" required maxlength="2000" class="{{ $input }}">{{ old('details') }}</textarea></div>
                            @foreach(['kind', 'name', 'contact', 'details'] as $f)@error($f)<p class="text-sm text-red-700">{{ $message }}</p>@enderror @endforeach
                            <button type="submit" class="nt-cta nt-cta--indigo">{{ __('legal.request.submit') }}</button>
                        </form>
                    @else
                        <p>{{ $t(__('legal.request.no_email')) }}</p>
                    @endif
                    @break
            @endswitch
        </section>
    @endforeach
    </div>
</x-legal.document>
