{{-- Spec 006: e-mail uz rezervaciju stola. Inline stilovi (e-mail klijenti ne citaju CSS fajlove); bez napomene gosta i bez kontakta. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="margin:0;padding:0;background:#f7f5f2;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1d1d4a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f5f2;padding:32px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:20px;padding:36px 32px;">
            <tr><td>
                <p style="margin:0;font-size:13px;font-weight:600;color:#16a34a;">{{ __('tables.mail.badge_'.$kind) }}</p>
                <h1 style="margin:10px 0 0;font-size:24px;line-height:1.25;letter-spacing:-0.02em;">{{ $time }}</h1>
                <p style="margin:8px 0 0;font-size:16px;color:#44403c;">{{ $practice }}</p>
                @if ($address !== '')
                    <p style="margin:4px 0 0;font-size:14px;color:#78716c;">{{ $address }}</p>
                @endif
                @if ($party > 0)
                    <p style="margin:12px 0 0;font-size:15px;color:#44403c;">{{ __('tables.mail.party', ['count' => $party]) }}</p>
                @endif

                @if ($manageUrl)
                    <p style="margin:28px 0 12px;font-size:15px;color:#44403c;">{{ __('tables.mail.manage_intro_'.$kind) }}</p>
                    <a href="{{ $manageUrl }}" style="display:inline-block;background:#1d1d4a;color:#ffffff;text-decoration:none;font-weight:600;font-size:15px;padding:13px 22px;border-radius:12px;">{{ __('tables.mail.manage_cta_'.$kind) }}</a>
                @endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
