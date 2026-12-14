@php
    $brand = (string) config('app.name');
    $privacyLink = '<a class="hiw-link" href="'.e(route('legal.privatnost')).'">'.e(__('contact.privacy_link')).'</a>';
@endphp
<x-layouts.public :title="__('contact.meta_title')" :description="__('contact.meta_description')">
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('brand/how-it-works.css') }}">
    </x-slot:head>

    <div class="hiw">
        <section class="hiw-intro">
            <p class="hiw-eyebrow">{{ __('contact.eyebrow') }}</p>
            <h1>{{ __('contact.title') }}</h1>
            <p class="hiw-lead">{{ __('contact.lead') }}</p>
        </section>

        <div class="contact-grid">
            <section aria-labelledby="form-h">
                <h2 id="form-h" class="hiw-form-title">{{ __('contact.form_title') }}</h2>
                @if($sent)
                    <div class="contact-ok" role="status"><strong>{{ __('contact.sent_title') }}</strong> {{ __('contact.sent_text') }}</div>
                @elseif(! $enabled)
                    <p class="hiw-fine">{{ __('contact.unavailable') }}</p>
                @else
                    <p class="contact-warn">{{ __('contact.data_warning') }}</p>
                    <form method="post" action="{{ route('contact.send') }}" class="contact-form" novalidate>
                        @csrf
                        <input type="hidden" name="stamp" value="{{ $stamp }}">
                        <div class="contact-trap" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
                        @foreach([['name', 'text', 'name'], ['email', 'email', 'email']] as [$field, $type, $auto])
                            <div class="contact-field">
                                <label for="c-{{ $field }}">{{ __('contact.'.$field) }}</label>
                                <input id="c-{{ $field }}" name="{{ $field }}" type="{{ $type }}" autocomplete="{{ $auto }}" maxlength="{{ $field === 'name' ? 100 : 190 }}" value="{{ old($field) }}" required @error($field) aria-invalid="true" aria-describedby="e-{{ $field }}" @enderror>
                                @error($field)<p class="contact-error" id="e-{{ $field }}">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                        <div class="contact-field">
                            <label for="c-message">{{ __('contact.message') }}</label>
                            <textarea id="c-message" name="message" rows="7" maxlength="3000" required @error('message') aria-invalid="true" aria-describedby="e-message" @enderror>{{ old('message') }}</textarea>
                            @error('message')<p class="contact-error" id="e-message">{{ $message }}</p>@enderror
                        </div>
                        <div class="contact-field contact-check">
                            <input id="c-consent" type="checkbox" name="consent" value="1" @checked(old('consent')) required>
                            <label for="c-consent">{!! str_replace(':link', $privacyLink, e(__('contact.consent'))) !!}</label>
                            @error('consent')<p class="contact-error">{{ $message }}</p>@enderror
                        </div>
                        <div><button type="submit" class="hiw-btn hiw-btn-primary">{{ __('contact.send') }}</button></div>
                    </form>
                @endif
            </section>
            <aside aria-labelledby="help-h">
                <h2 id="help-h" class="hiw-form-title">{{ __('contact.help_title') }}</h2>
                <ul class="contact-links">
                    <li><a class="hiw-link" href="{{ route('how-it-works') }}#faq-h">{{ __('contact.help_faq') }}</a></li>
                    <li><a class="hiw-link" href="{{ route('how-it-works') }}">{{ __('contact.help_how') }}</a></li>
                    <li><a class="hiw-link" href="{{ route('legal.privatnost') }}">{{ __('contact.help_privacy') }}</a></li>
                    <li><a class="hiw-link" href="{{ route('legal.impressum') }}">{{ __('contact.help_imprint') }}</a></li>
                </ul>
            </aside>
        </div>
    </div>
</x-layouts.public>
