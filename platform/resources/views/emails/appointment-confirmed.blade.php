{{-- Spec 002 PX-13: email potvrda termina. Inline stilovi (email klijenti ne citaju CSS fajlove);
     bez usluge i bez klinickog sadrzaja (pravilo 7). --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="margin:0;padding:0;background:#f7f5f2;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1d1d4a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f5f2;padding:32px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:20px;padding:36px 32px;">
            <tr><td>
                <p style="margin:0;font-size:13px;font-weight:600;color:#16a34a;">✓ {{ __('ui.email_confirmed_badge') }}</p>
                <h1 style="margin:10px 0 0;font-size:24px;line-height:1.25;letter-spacing:-0.02em;">{{ $time }}</h1>
                <p style="margin:8px 0 0;font-size:16px;color:#44403c;">{{ $practice }}</p>
                @if ($address !== '')
                    <p style="margin:4px 0 0;font-size:14px;color:#78716c;">{{ $address }}</p>
                @endif

                @if (! empty($meetingUrl))
                    <p style="margin:24px 0 8px;font-size:15px;color:#44403c;">{{ __('growth.meeting.email_intro') }}</p>
                    <a href="{{ $meetingUrl }}" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;padding:13px 22px;border-radius:12px;">{{ __('growth.meeting.join') }}</a>
                @endif

                @if ($respondUrl)
                    <p style="margin:28px 0 12px;font-size:15px;color:#44403c;">{{ __('ui.email_confirmed_respond') }}</p>
                    <a href="{{ $respondUrl }}" style="display:inline-block;background:#1d1d4a;color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;padding:13px 22px;border-radius:12px;">{{ __('ui.email_confirmed_respond_cta') }}</a>
                @endif

                <p style="margin:28px 0 0;font-size:14px;color:#78716c;">
                    <a href="{{ $portalUrl }}" style="color:#1d4ed8;">{{ __('ui.book_portal_link') }}</a>
                </p>
                <p style="margin:24px 0 0;padding-top:20px;border-top:1px solid #e7e5e4;font-size:12px;color:#a8a29e;">{{ __('ui.email_emergency_footer') }}</p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
