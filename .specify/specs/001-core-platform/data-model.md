# Data model — Termini SaaS Core (MVP)

> Izvor istine će biti Laravel migracije u `platform/database/migrations`. Ovaj dokument je projektni ugovor.

## Global / platform

### users
- id (uuid)
- name
- email (unique, nullable za phone-only tokove)
- phone (nullable)
- password_hash (nullable za OTP-only naloge)
- locale
- email_verified_at, phone_verified_at
- timestamps

### organizations
- id (uuid)
- name
- slug (unique)
- type (salon/barber/beauty/wellness/other)
- owner_user_id (fk users)
- timezone
- status (draft/active/suspended)
- settings jsonb
- timestamps

### organization_user (membership)
- organization_id fk
- user_id fk
- role (owner/admin/staff/reception)
- status
- unique (organization_id, user_id)

## Tenant business setup

### locations
- id, organization_id
- name, address, city, country_code
- latitude/longitude nullable (geokodirano, javno)
- timezone
- phone, email
- is_public
- timestamps

### location_opening_hours
- id, organization_id, location_id
- day_of_week (0-6)
- opens_at, closes_at
- effective_from/to nullable

### services
- id, organization_id
- name, description
- category
- duration_minutes
- buffer_before_minutes, buffer_after_minutes
- price_cents nullable, price_from_cents nullable, currency
- is_active, is_public
- requires_staff boolean
- timestamps

### staff_profiles
- id, organization_id, user_id nullable
- display_name
- bio, photo_path nullable
- is_active, is_bookable
- timestamps

### staff_location
- organization_id, staff_profile_id, location_id

### staff_service (kompetencije)
- organization_id, staff_profile_id, service_id

### staff_schedules
- id, organization_id, staff_profile_id, location_id nullable
- day_of_week
- starts_at, ends_at
- effective_from/to

### time_offs
- id, organization_id, staff_profile_id nullable, location_id nullable
- starts_at, ends_at (tstzrange)
- reason (internal)
- created_by

## Clients & booking

### clients
- id, organization_id
- user_id nullable (ako klijent ima nalog)
- first_name, last_name, phone, email
- notes_internal nullable (PII/oprez)
- tags jsonb
- timestamps
- unique soft constraint po (organization_id, phone/email) gdje postoji

### appointments
- id, organization_id, location_id
- client_id fk clients
- staff_profile_id nullable (dok ne bude assigned)
- service_id fk services
- starts_at, ends_at
- slot tstzrange generated/stored
- status (requested/confirmed/completed/cancelled/no_show)
- source (public_web/mobile/admin/manual)
- price_cents_snapshot nullable
- cancelled_at/by/reason nullable
- notes_internal nullable
- created_by nullable
- timestamps

**Constraints/indexes**
- GiST exclusion: no overlap for same staff_profile_id when status blocks capacity.
- index (organization_id, starts_at)
- index (staff_profile_id, starts_at)

### appointment_events (audit)
- id, organization_id, appointment_id
- actor_user_id nullable
- type (created/confirmed/rescheduled/cancelled/completed/no_show)
- old_values jsonb, new_values jsonb
- created_at immutable

## Notifications

### notification_templates
- organization_id nullable (platform default)
- channel (email/sms/telegram/viber/whatsapp/push)
- key (appointment_confirmed/reminder_24h/...)
- locale
- subject/body

### notification_logs
- id, organization_id nullable
- appointment_id nullable
- channel, status (queued/sent/delivered/failed/skipped)
- recipient_hash/recipient_masked
- provider_message_id nullable
- template_key
- error_class nullable
- sent_at

### channel_identities
- id, organization_id nullable, client_id nullable/user_id nullable
- channel (telegram/viber/whatsapp)
- external_id encrypted/value object
- opt_in_at, opt_out_at
- metadata jsonb

## Billing/reporting (MVP light)

### payments
- id, organization_id, appointment_id nullable, client_id
- amount_cents, currency
- method (cash/card/online/manual)
- status (unpaid/partially_paid/paid/refunded/void)
- paid_at
- reference

## Platform

### plans / subscriptions (kasnije)
- plan limits: locations, staff, bookings/month, sms credits.

## Audit / security

### audit_logs (append-only)
- id, organization_id nullable
- actor_user_id nullable
- action
- auditable_type/id
- payload jsonb (bez tajni/PII viška)
- created_at

RLS/policy napomena: tenant tabele moraju biti filtrirane po `organization_id`; audit log append-only.
