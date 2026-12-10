<p>{{ __('signup.invite_mail_intro', ['practice' => $practice, 'role' => $role]) }}</p>
<p><a href="{{ $url }}" style="display:inline-block;background:#1d1d4a;color:#fff;padding:12px 20px;border-radius:10px;text-decoration:none;font-weight:600">{{ __('signup.invite_mail_cta') }}</a></p>
<p style="color:#78716c;font-size:13px">{{ __('signup.invite_mail_expiry', ['days' => \App\Domain\Onboarding\StaffInvitationService::TTL_DAYS]) }}</p>
