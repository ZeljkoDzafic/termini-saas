@props(['keys' => ['terms', 'privacy', 'cookies', 'dpa', 'imprint', 'request'], 'class' => 'hover:text-white transition'])
@foreach($keys as $key)<a href="{{ \App\Support\Legal\LegalPages::url($key) }}" data-legal-link="{{ $key }}" class="{{ $class }}">{{ __('legal.nav.'.$key) }}</a> @endforeach
