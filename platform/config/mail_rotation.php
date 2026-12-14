<?php

/*
 | Mail rotation (MAIL_MAILER=rotating). Portable: this file + app/Support/MailRotation/*.
 |
 | Free-tier limits below are the figures the owner gave and are CONFIGURATION, not facts: providers
 | change them, so confirm on each provider's pricing page and override via env. Used limits are
 | multiplied by safety_margin. Credentials are read from env only and never printed or logged.
 | Intended for transactional mail (OTP, reset, reminders); not for mass mailing.
 | A provider needs enabled + host + username + password + a verified from_address to join the rotation.
 */

return [
    // 'priority' = first available by priority number; 'weighted' = round-robin by weight.
    'strategy' => env('MAIL_ROTATION_STRATEGY', 'priority'),

    // Quota periods reset at midnight / top of hour / month start in this zone (per-provider 'timezone' overrides).
    'timezone' => env('MAIL_ROTATION_TIMEZONE', 'UTC'),

    // Use at most this share of every limit (keeps room for provider-side counting differences).
    'safety_margin' => (float) env('MAIL_ROTATION_SAFETY_MARGIN', 0.9),

    // Share of every effective limit that only 'critical' mail may use (OTP, reset, security).
    'reserved' => ['critical' => (float) env('MAIL_ROTATION_RESERVED_CRITICAL', 0.2)],

    // 'bulk' mail is refused unless enabled, and then may use only max_usage of each effective limit.
    'bulk' => [
        'enabled' => (bool) env('MAIL_ROTATION_BULK_ENABLED', false),
        'max_usage' => (float) env('MAIL_ROTATION_BULK_MAX_USAGE', 0.5),
    ],

    'circuit' => [
        'threshold' => (int) env('MAIL_ROTATION_CIRCUIT_THRESHOLD', 3),       // consecutive transient failures
        'failure_window_seconds' => 600,
        'open_seconds' => (int) env('MAIL_ROTATION_CIRCUIT_OPEN_SECONDS', 300),
        'auth_open_seconds' => (int) env('MAIL_ROTATION_CIRCUIT_AUTH_OPEN_SECONDS', 3600),
        'quota_open_seconds' => (int) env('MAIL_ROTATION_CIRCUIT_QUOTA_OPEN_SECONDS', 3600),
    ],

    'alert_threshold' => (float) env('MAIL_ROTATION_ALERT_THRESHOLD', 0.8),

    // Outside production, a usable sandbox provider ('testing') is the ONLY one used: nothing real is sent.
    'sandbox_exclusive' => (bool) env('MAIL_ROTATION_SANDBOX_EXCLUSIVE', true),

    // One Reply-To for every provider (set only when the message has none).
    'reply_to' => env('MAIL_ROTATION_REPLY_TO'),

    // Durable aggregate counters (table mail_rotation_stats; never recipients or content). Page 'Pošta' reads them.
    'stats' => ['enabled' => (bool) env('MAIL_ROTATION_STATS', true), 'retention_days' => (int) env('MAIL_ROTATION_STATS_RETENTION_DAYS', 400)],

    // Admin page 'Pošta' (Filament platform panel): visible to platform administrators (users.is_platform_admin).

    'cache_store' => env('MAIL_ROTATION_CACHE_STORE'), // null = default store; use redis in production
    'log_channel' => env('MAIL_ROTATION_LOG_CHANNEL'),
    'lock_wait_seconds' => 3,
    'smtp_timeout_seconds' => (int) env('MAIL_ROTATION_SMTP_TIMEOUT', 15),
    'min_retry_seconds' => 30,
    'retry_after_fallback_seconds' => 300,

    'providers' => [
        'brevo' => [
            'enabled' => (bool) env('MAIL_BREVO_ENABLED', false),
            'host' => env('MAIL_BREVO_HOST', 'smtp-relay.brevo.com'),
            'port' => (int) env('MAIL_BREVO_PORT', 587),
            'encryption' => env('MAIL_BREVO_ENCRYPTION', 'tls'), // tls = STARTTLS, ssl = implicit TLS (465)
            'username' => env('MAIL_BREVO_USERNAME', ''),
            'password' => env('MAIL_BREVO_PASSWORD'), // SMTP key / API key; env only
            'from_address' => env('MAIL_BREVO_FROM_ADDRESS'), // address on a domain verified at THIS provider
            'from_name' => env('MAIL_BREVO_FROM_NAME'),
            'limits' => ['day' => env('MAIL_BREVO_LIMIT_DAY', 300), 'hour' => env('MAIL_BREVO_LIMIT_HOUR'), 'month' => env('MAIL_BREVO_LIMIT_MONTH')],
            'weight' => (int) env('MAIL_BREVO_WEIGHT', 1),
            'priority' => (int) env('MAIL_BREVO_PRIORITY', 10),
            'sandbox' => false,
            'production_allowed' => true,
            'dns' => ['spf_include' => env('MAIL_BREVO_SPF_INCLUDE'), 'dkim_selectors' => env('MAIL_BREVO_DKIM_SELECTORS', '')],
        ],
        'sendpulse' => [
            'enabled' => (bool) env('MAIL_SENDPULSE_ENABLED', false),
            'host' => env('MAIL_SENDPULSE_HOST', 'smtp-pulse.com'),
            'port' => (int) env('MAIL_SENDPULSE_PORT', 587),
            'encryption' => env('MAIL_SENDPULSE_ENCRYPTION', 'tls'), // tls = STARTTLS, ssl = implicit TLS (465)
            'username' => env('MAIL_SENDPULSE_USERNAME', ''),
            'password' => env('MAIL_SENDPULSE_PASSWORD'), // SMTP key / API key; env only
            'from_address' => env('MAIL_SENDPULSE_FROM_ADDRESS'), // address on a domain verified at THIS provider
            'from_name' => env('MAIL_SENDPULSE_FROM_NAME'),
            'limits' => ['day' => env('MAIL_SENDPULSE_LIMIT_DAY', 400), 'hour' => env('MAIL_SENDPULSE_LIMIT_HOUR', 50), 'month' => env('MAIL_SENDPULSE_LIMIT_MONTH', 12000)],
            'weight' => (int) env('MAIL_SENDPULSE_WEIGHT', 1),
            'priority' => (int) env('MAIL_SENDPULSE_PRIORITY', 20),
            'sandbox' => false,
            'production_allowed' => true,
            'dns' => ['spf_include' => env('MAIL_SENDPULSE_SPF_INCLUDE'), 'dkim_selectors' => env('MAIL_SENDPULSE_DKIM_SELECTORS', '')],
        ],
        'mailjet' => [
            'enabled' => (bool) env('MAIL_MAILJET_ENABLED', false),
            'host' => env('MAIL_MAILJET_HOST', 'in-v3.mailjet.com'),
            'port' => (int) env('MAIL_MAILJET_PORT', 587),
            'encryption' => env('MAIL_MAILJET_ENCRYPTION', 'tls'), // tls = STARTTLS, ssl = implicit TLS (465)
            'username' => env('MAIL_MAILJET_USERNAME', ''),
            'password' => env('MAIL_MAILJET_PASSWORD'), // SMTP key / API key; env only
            'from_address' => env('MAIL_MAILJET_FROM_ADDRESS'), // address on a domain verified at THIS provider
            'from_name' => env('MAIL_MAILJET_FROM_NAME'),
            'limits' => ['day' => env('MAIL_MAILJET_LIMIT_DAY', 200), 'hour' => env('MAIL_MAILJET_LIMIT_HOUR'), 'month' => env('MAIL_MAILJET_LIMIT_MONTH', 6000)],
            'weight' => (int) env('MAIL_MAILJET_WEIGHT', 1),
            'priority' => (int) env('MAIL_MAILJET_PRIORITY', 30),
            'sandbox' => false,
            'production_allowed' => true,
            'dns' => ['spf_include' => env('MAIL_MAILJET_SPF_INCLUDE'), 'dkim_selectors' => env('MAIL_MAILJET_DKIM_SELECTORS', '')],
        ],
        'mailtrap' => [
            'enabled' => (bool) env('MAIL_MAILTRAP_ENABLED', false),
            'host' => env('MAIL_MAILTRAP_HOST', 'live.smtp.mailtrap.io'),
            'port' => (int) env('MAIL_MAILTRAP_PORT', 587),
            'encryption' => env('MAIL_MAILTRAP_ENCRYPTION', 'tls'), // tls = STARTTLS, ssl = implicit TLS (465)
            'username' => env('MAIL_MAILTRAP_USERNAME', 'api'),
            'password' => env('MAIL_MAILTRAP_PASSWORD'), // SMTP key / API key; env only
            'from_address' => env('MAIL_MAILTRAP_FROM_ADDRESS'), // address on a domain verified at THIS provider
            'from_name' => env('MAIL_MAILTRAP_FROM_NAME'),
            'limits' => ['day' => env('MAIL_MAILTRAP_LIMIT_DAY', 150), 'hour' => env('MAIL_MAILTRAP_LIMIT_HOUR'), 'month' => env('MAIL_MAILTRAP_LIMIT_MONTH', 4000)],
            'weight' => (int) env('MAIL_MAILTRAP_WEIGHT', 1),
            'priority' => (int) env('MAIL_MAILTRAP_PRIORITY', 40),
            'sandbox' => false,
            'production_allowed' => true,
            'dns' => ['spf_include' => env('MAIL_MAILTRAP_SPF_INCLUDE'), 'dkim_selectors' => env('MAIL_MAILTRAP_DKIM_SELECTORS', '')],
        ],
        'resend' => [
            'enabled' => (bool) env('MAIL_RESEND_ENABLED', false),
            'host' => env('MAIL_RESEND_HOST', 'smtp.resend.com'),
            'port' => (int) env('MAIL_RESEND_PORT', 587),
            'encryption' => env('MAIL_RESEND_ENCRYPTION', 'tls'), // tls = STARTTLS, ssl = implicit TLS (465)
            'username' => env('MAIL_RESEND_USERNAME', 'resend'),
            'password' => env('MAIL_RESEND_PASSWORD'), // SMTP key / API key; env only
            'from_address' => env('MAIL_RESEND_FROM_ADDRESS'), // address on a domain verified at THIS provider
            'from_name' => env('MAIL_RESEND_FROM_NAME'),
            'limits' => ['day' => env('MAIL_RESEND_LIMIT_DAY', 100), 'hour' => env('MAIL_RESEND_LIMIT_HOUR'), 'month' => env('MAIL_RESEND_LIMIT_MONTH', 3000)],
            'weight' => (int) env('MAIL_RESEND_WEIGHT', 1),
            'priority' => (int) env('MAIL_RESEND_PRIORITY', 50),
            'sandbox' => false,
            'production_allowed' => true,
            'dns' => ['spf_include' => env('MAIL_RESEND_SPF_INCLUDE'), 'dkim_selectors' => env('MAIL_RESEND_DKIM_SELECTORS', '')],
        ],
        'testing' => [
            'enabled' => (bool) env('MAIL_TESTING_ENABLED', false),
            'host' => env('MAIL_TESTING_HOST', 'sandbox.smtp.mailtrap.io'),
            'port' => (int) env('MAIL_TESTING_PORT', 2525),
            'encryption' => env('MAIL_TESTING_ENCRYPTION', 'tls'), // tls = STARTTLS, ssl = implicit TLS (465)
            'username' => env('MAIL_TESTING_USERNAME', ''),
            'password' => env('MAIL_TESTING_PASSWORD'), // SMTP key / API key; env only
            'from_address' => env('MAIL_TESTING_FROM_ADDRESS'), // address on a domain verified at THIS provider
            'from_name' => env('MAIL_TESTING_FROM_NAME'),
            'limits' => ['day' => env('MAIL_TESTING_LIMIT_DAY'), 'hour' => env('MAIL_TESTING_LIMIT_HOUR'), 'month' => env('MAIL_TESTING_LIMIT_MONTH')],
            'weight' => (int) env('MAIL_TESTING_WEIGHT', 1),
            'priority' => (int) env('MAIL_TESTING_PRIORITY', 1000),
            'sandbox' => true,
            'production_allowed' => false,
            'dns' => ['spf_include' => env('MAIL_TESTING_SPF_INCLUDE'), 'dkim_selectors' => env('MAIL_TESTING_DKIM_SELECTORS', '')],
        ],
    ],
];
