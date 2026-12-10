{{-- Brisanje naloga: transakciona poruka bez licnih podataka. Link je potpisan i vremenski ogranicen. --}}
@if ($stage === 'confirm')
    <p>{{ __('privacy.mail_confirm_intro') }}</p>
    <p><a href="{{ $url }}" style="display:inline-block;background:#1d1d4a;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:600">{{ __('privacy.mail_confirm_cta') }}</a></p>
    <p style="color:#78716c;font-size:13px">{{ __('privacy.mail_confirm_expiry', ['minutes' => $minutes]) }}</p>
@elseif ($stage === 'scheduled')
    <p>{{ __('privacy.mail_scheduled_intro', ['date' => $date]) }}</p>
    <p><a href="{{ $url }}" style="display:inline-block;background:#1d1d4a;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:600">{{ __('privacy.mail_cancel_cta') }}</a></p>
@else
    <p>{{ __('privacy.mail_completed_body') }}</p>
@endif
<p style="color:#78716c;font-size:13px">{{ __('privacy.mail_not_you') }}</p>
