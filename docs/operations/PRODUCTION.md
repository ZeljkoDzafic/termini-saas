# Production checklist — TerminiHub

## 1. Infra
- [ ] Postgres 17 managed (backups + PITR)
- [ ] Redis managed (queue/cache/session optional)
- [ ] S3-compatible storage for uploads
- [ ] Domain + TLS (app + api)
- [ ] Queue worker + scheduler running (Supervisor/Coolify/Docker)

## 2. App config
- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] Strong `APP_KEY`, rotated secrets
- [ ] `SESSION_SECURE_COOKIE=true`, HTTPS only
- [ ] Mail provider (Postmark/SES/SMTP) configured
- [ ] SMS/WhatsApp/Viber/Telegram credentials only via env/secrets

## 3. Security & compliance
- [ ] Policies/roles reviewed for tenant isolation on every resource
- [ ] Rate limits on public booking endpoints
- [ ] CAPTCHA/honeypot on public booking if abused
- [ ] GDPR/privacy policy, DPA with messaging providers
- [ ] Opt-in evidence for WhatsApp/Viber/Telegram
- [ ] Audit log retention + access control

## 4. Product readiness
- [ ] Booking rules per organization (min notice/cancel window) exposed in UI
- [ ] Email/SMS reminder templates finalized (BS/HR/SR/EN)
- [ ] No-show/cancel/report flows tested
- [ ] Timezones verified
- [ ] Admin onboarding (org/location/services/staff/schedule)

## 5. Quality gates
- [ ] `vendor/bin/pint --test`
- [ ] `php artisan test`
- [ ] `npm run build`
- [ ] Migration on clean Postgres
- [ ] Backup restore drill

## 6. Go-live
- [ ] Seed/tenant creation runbook
- [ ] Monitoring (Sentry/logs/uptime)
- [ ] Error alerts for queue failures/webhook failures
- [ ] Support contact + incident owner
