-- ============================================================
-- 01 Ekstenzije i tipovi
-- ============================================================

CREATE EXTENSION IF NOT EXISTS pgcrypto;
CREATE EXTENSION IF NOT EXISTS btree_gist;
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS cube;
CREATE EXTENSION IF NOT EXISTS earthdistance;


CREATE TYPE appointment_status AS ENUM
  ('requested','held','confirmed','checked_in','in_progress','completed','cancelled','no_show');
CREATE TYPE consent_status AS ENUM ('active','revoked','expired');
CREATE TYPE clinical_record_status AS ENUM ('draft','signed','corrected','entered_in_error');


-- ============================================================
-- 02 Identitet i tenancy
-- ============================================================

CREATE TABLE users (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  email citext UNIQUE,
  phone text,
  password_hash text,
  -- DEFAULT 'sr' (migracija 0001_01_01_000023): osnovni jezik platforme je srpski, latinica.
  -- Ista vrijednost stoji u config('app.locale') i SetUiLocale::FALLBACK_LOCALE.
  locale varchar(10) NOT NULL DEFAULT 'sr',
  mfa_required boolean NOT NULL DEFAULT false,
  is_platform_admin boolean NOT NULL DEFAULT false,
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000038: dvostepena prijava osoblja (kod na e-mail, Filament).
  has_email_authentication boolean NOT NULL DEFAULT false,
  -- Migracija 0001_01_01_000039: izuzetak od dvostepene prijave po korisniku.
  mfa_exempt boolean NOT NULL DEFAULT false,
  CONSTRAINT users_mfa_flags_check CHECK (NOT (mfa_required AND mfa_exempt))
);


CREATE TABLE organizations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  legal_name text NOT NULL,
  public_name text NOT NULL,
  country_code char(2) NOT NULL,
  -- Migracija 0001_01_01_000016: ISO 3166-2 poddjela (BA-BIH/BA-SRP/BA-BRC, RS-..., ...).
  -- Fiskalna jurisdikcija u BiH je entitetska, ne drzavna, pa country_code nije dovoljan.
  subdivision_code varchar(10),
  -- Migracija 0001_01_01_000017: valuta fakturisanja po tenantu. Prije ovoga je InvoiceService
  -- upisivao 'BAM' bez obzira na državu — za organizaciju u Srbiji ili Makedoniji fiskalni račun
  -- MORA biti u RSD/MKD, a fiskalni adapteri namjerno ne diraju iznose.
  default_currency char(3) NOT NULL DEFAULT 'BAM',
  CONSTRAINT organizations_default_currency_check CHECK (default_currency ~ '^[A-Z]{3}$'),
  status text NOT NULL DEFAULT 'pending',
  created_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE locations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  name text NOT NULL,
  timezone text NOT NULL DEFAULT 'Europe/Sarajevo',
  address jsonb NOT NULL DEFAULT '{}',
  active boolean NOT NULL DEFAULT true,
  latitude numeric(9,6),
  longitude numeric(9,6),
  city text,
  municipality text,
  postal_code text,
  country_code char(2),
  -- Migracija 0001_01_01_000016: entitet/regija lokacije. Rjesava i rupu iz T1007 —
  -- PublicHolidayResolver zna razlikovati entitetske praznike, ali lokacija dosad nije imala
  -- nacin da kaze kojem entitetu pripada.
  subdivision_code varchar(10),
  street text,
  geocode_status text NOT NULL DEFAULT 'pending'
    CHECK (geocode_status IN ('pending','geocoded','failed','manual')),
  geocoded_at timestamptz,
  emergency_capable boolean NOT NULL DEFAULT false,
  emergency_phone text,
  public_slug citext UNIQUE,
  public_listed boolean NOT NULL DEFAULT false,
  -- Migracija 0001_01_01_000025 (spec 002 PX-07): rok za otkaz termina u portalu pacijenta.
  patient_cancel_notice_hours smallint NOT NULL DEFAULT 24,
  CONSTRAINT locations_patient_cancel_notice_hours_check CHECK (patient_cancel_notice_hours BETWEEN 0 AND 168),
  -- Migracija 0001_01_01_000026 (spec 002 PX-19): origin-i sajta ordinacije za widget (CORS).
  widget_origins jsonb NOT NULL DEFAULT '[]',
  CONSTRAINT locations_widget_origins_array_check CHECK (jsonb_typeof(widget_origins) = 'array'),
  -- Migracija 0001_01_01_000028: Google recenzija za zadovoljne pacijente poslije posjete.
  google_review_url text,
  CONSTRAINT locations_google_review_url_check CHECK (google_review_url IS NULL OR google_review_url ~ '^https://'),
  -- Migracija 0001_01_01_000036: javni opis "O ordinaciji".
  description text,
  CHECK (
    (latitude IS NULL AND longitude IS NULL)
    OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180)
  )
);


CREATE TABLE organization_memberships (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  user_id uuid NOT NULL REFERENCES users(id),
  role text NOT NULL,
  permissions jsonb NOT NULL DEFAULT '[]',
  active_from date NOT NULL DEFAULT current_date,
  active_until date,
  UNIQUE (organization_id, user_id, role)
);

-- Migracija 0001_01_01_000035: registracija prije potvrde emaila (nalog nastaje tek po potvrdi)
-- i pozivnice za osoblje (u bazi samo hash tokena).
CREATE TABLE pending_signups (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  kind text NOT NULL CHECK (kind IN ('practice', 'patient')),
  email citext NOT NULL,
  payload_enc bytea NOT NULL,
  token_hash text NOT NULL UNIQUE,
  locale varchar(10) NOT NULL DEFAULT 'sr',
  expires_at timestamptz NOT NULL,
  consumed_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX pending_signups_email_idx ON pending_signups (email, created_at);

CREATE TABLE staff_invitations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  email citext NOT NULL,
  role text NOT NULL CHECK (role IN ('owner_admin', 'dentist', 'hygienist_assistant', 'reception', 'finance')),
  display_name text,
  token_hash text NOT NULL UNIQUE,
  invited_by_user_id uuid REFERENCES users(id),
  expires_at timestamptz NOT NULL,
  accepted_at timestamptz,
  accepted_user_id uuid REFERENCES users(id),
  revoked_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX staff_invitations_org_idx ON staff_invitations (organization_id, created_at);


-- Nove tenant-owned tabele iz Faze 2C dobijaju sopstvenu organization_id kolonu i kad je
-- izvodljiva iz FK lanca (npr. preko location_id ili engagement_id), radi jednostavnijih
-- RLS politika i indeksa bez dodatnih joinova.
CREATE TABLE location_languages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id) ON DELETE CASCADE,
  language_code varchar(8) NOT NULL,
  staff_available boolean NOT NULL DEFAULT true,
  UNIQUE (location_id, language_code)
);


CREATE TABLE providers (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id uuid UNIQUE REFERENCES users(id),
  display_name text NOT NULL,
  professional_title text,
  years_experience smallint,
  profile_status text NOT NULL DEFAULT 'draft',
  accepting_new_patients boolean NOT NULL DEFAULT false,
  specialties jsonb NOT NULL DEFAULT '[]',
  created_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE provider_profiles (
  provider_id uuid PRIMARY KEY REFERENCES providers(id) ON DELETE CASCADE,
  portrait_document_id uuid,
  short_bio jsonb NOT NULL DEFAULT '{}',
  full_bio jsonb NOT NULL DEFAULT '{}',
  languages text[] NOT NULL DEFAULT '{}',
  professional_interests text[] NOT NULL DEFAULT '{}',
  public_links jsonb NOT NULL DEFAULT '{}',
  field_visibility jsonb NOT NULL DEFAULT '{}',
  verified_identity boolean NOT NULL DEFAULT false,
  published_at timestamptz,
  updated_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE provider_licenses (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE CASCADE,
  license_type text NOT NULL,
  license_number_enc bytea NOT NULL,
  license_number_hash bytea NOT NULL,
  country_code char(2) NOT NULL,
  regulator_name text NOT NULL,
  issued_on date,
  expires_on date,
  status text NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending','verified','rejected','expired','suspended')),
  evidence_object_key text,
  verified_by uuid REFERENCES users(id),
  verified_at timestamptz,
  verification_note text,
  public_number_mask text,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (country_code, regulator_name, license_number_hash)
);


CREATE TABLE provider_education (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE CASCADE,
  education_type text NOT NULL,
  institution text NOT NULL,
  qualification text NOT NULL,
  country_code char(2),
  started_on date,
  completed_on date,
  verification_status text NOT NULL DEFAULT 'pending',
  evidence_object_key text,
  display_order smallint NOT NULL DEFAULT 0
);


CREATE TABLE provider_credentials (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE CASCADE,
  credential_type text NOT NULL CHECK
    (credential_type IN ('certificate','membership','course','publication','award')),
  title text NOT NULL,
  issuer text,
  issued_on date,
  expires_on date,
  verification_status text NOT NULL DEFAULT 'pending',
  evidence_object_key text,
  public boolean NOT NULL DEFAULT false
);


CREATE TABLE provider_engagements (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id),
  relationship_type text NOT NULL,
  role text NOT NULL DEFAULT 'dentist',
  starts_on date NOT NULL,
  ends_on date,
  booking_enabled boolean NOT NULL DEFAULT true,
  accepting_new_patients boolean NOT NULL DEFAULT false,
  age_groups text[] NOT NULL DEFAULT '{}'
);


-- language_code je globalni atribut stomatologa (ISO 639-1), nije tenant-owned.
CREATE TABLE provider_languages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id) ON DELETE CASCADE,
  language_code varchar(8) NOT NULL,
  proficiency text NOT NULL CHECK (proficiency IN ('native','fluent','professional','basic')),
  verified boolean NOT NULL DEFAULT false,
  evidence_object_key text,
  public boolean NOT NULL DEFAULT true,
  UNIQUE (provider_id, language_code)
);


-- ============================================================
-- 03 Radno vrijeme, zatvaranja i odsustva
-- ============================================================

CREATE TABLE location_opening_hours (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id) ON DELETE CASCADE,
  weekday smallint NOT NULL CHECK (weekday BETWEEN 0 AND 6),
  opens_at time,
  closes_at time,
  effective_range daterange NOT NULL DEFAULT daterange(current_date, NULL),
  note text,
  CHECK (opens_at < closes_at)
);


CREATE TABLE location_closures (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id),
  closure_type text NOT NULL
    CHECK (closure_type IN ('annual_leave','public_holiday','renovation','other')),
  period tstzrange NOT NULL,
  public_message jsonb NOT NULL DEFAULT '{}',
  blocks_booking boolean NOT NULL DEFAULT true,
  published boolean NOT NULL DEFAULT false,
  substitute_location_id uuid REFERENCES locations(id),
  created_by uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (lower(period) < upper(period))
);


CREATE TABLE provider_absences (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id),
  organization_id uuid REFERENCES organizations(id),
  absence_type text NOT NULL
    CHECK (absence_type IN ('annual_leave','sick','training','other')),
  slot tstzrange NOT NULL,
  visibility text NOT NULL DEFAULT 'busy_mask_only'
    CHECK (visibility IN ('busy_mask_only','details')),
  cross_practice_shared boolean NOT NULL DEFAULT false,
  note text,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (lower(slot) < upper(slot))
);


CREATE TABLE engagement_schedules (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  engagement_id uuid NOT NULL REFERENCES provider_engagements(id) ON DELETE CASCADE,
  location_id uuid REFERENCES locations(id),
  weekday smallint NOT NULL CHECK (weekday BETWEEN 0 AND 6),
  starts_at time NOT NULL,
  ends_at time NOT NULL,
  effective_range daterange NOT NULL DEFAULT daterange(current_date, NULL),
  CHECK (starts_at < ends_at)
);


-- ============================================================
-- 04 Resursi
-- ============================================================

CREATE TABLE resources (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  resource_type text NOT NULL CHECK (resource_type IN ('chair','room','equipment')),
  name text NOT NULL,
  capabilities jsonb NOT NULL DEFAULT '[]',
  active boolean NOT NULL DEFAULT true
);


CREATE TABLE resource_blocks (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  resource_id uuid NOT NULL REFERENCES resources(id),
  slot tstzrange NOT NULL,
  reason text,
  created_by uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  EXCLUDE USING gist (resource_id WITH =, slot WITH &&)
);


-- ============================================================
-- 05 Pacijent i klinički zapis
-- ============================================================

CREATE TABLE patient_identities (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id uuid UNIQUE REFERENCES users(id),
  legal_name_enc bytea,
  date_of_birth_enc bytea,
  national_id_hash bytea,
  contact_enc bytea,
  created_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE organization_patient_records (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  local_record_number text,
  status text NOT NULL DEFAULT 'active',
  alerts_summary jsonb NOT NULL DEFAULT '[]',
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000030: zadnji pregled anamneze (upozorenje kad je stariji od godinu dana).
  anamnesis_reviewed_at timestamptz,
  UNIQUE (organization_id, patient_identity_id)
);


-- Migracija 0001_01_01_000033 (spec 002 PX-18): radni nalog zubotehnickoj laboratoriji (link
-- bez naloga, minimum podataka, bez imena pacijenta i dijagnoze).
CREATE TABLE lab_orders (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  provider_id uuid REFERENCES providers(id),
  lab_name text NOT NULL,
  lab_contact text,
  work_type text NOT NULL CHECK (work_type IN ('crown', 'bridge', 'veneer', 'inlay', 'implant_crown', 'denture', 'partial_denture', 'night_guard', 'aligner', 'other')),
  teeth text,
  shade text,
  instructions text,
  due_date date,
  status text NOT NULL DEFAULT 'sent' CHECK (status IN ('sent', 'accepted', 'in_progress', 'ready', 'delivered', 'cancelled')),
  lab_price numeric(12,2) CHECK (lab_price IS NULL OR lab_price >= 0),
  currency char(3) NOT NULL DEFAULT 'BAM',
  lab_note text,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX lab_orders_org_status_idx ON lab_orders (organization_id, status, due_date);

-- Migracija 0001_01_01_000032 (spec 002 PX-17): informisana saglasnost potpisana prstom.
-- Potpisan red je nepromjenjiv (trigger treatment_consents_immutable, Ustav §4).
CREATE TABLE treatment_consents (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  provider_id uuid REFERENCES providers(id),
  template_key text NOT NULL,
  title text NOT NULL,
  body text NOT NULL,
  status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'signed')),
  signer_name_enc bytea,
  signature_enc bytea,
  signed_at timestamptz,
  document_hash char(64),
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (status = 'pending' OR (signed_at IS NOT NULL AND signature_enc IS NOT NULL AND document_hash IS NOT NULL))
);
CREATE INDEX treatment_consents_patient_idx ON treatment_consents (organization_id, patient_identity_id, created_at);

CREATE FUNCTION treatment_consents_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF OLD.status = 'signed' THEN
    RAISE EXCEPTION 'treatment_consents: potpisana saglasnost se ne mijenja niti brise (%)', OLD.id;
  END IF;
  IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER treatment_consents_immutable BEFORE UPDATE OR DELETE ON treatment_consents FOR EACH ROW EXECUTE FUNCTION treatment_consents_immutable();

-- Migracija 0001_01_01_000027 (spec 002 PX-16): samoprijava novog pacijenta preko QR koda.
-- Zahtjev koji osoblje prihvata ili odbija; licni i zdravstveni podaci su sifrovani.
CREATE TABLE patient_intakes (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  legal_name_enc bytea NOT NULL,
  date_of_birth_enc bytea,
  contact_enc bytea,
  questionnaire_enc bytea,
  status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'accepted', 'rejected')),
  patient_identity_id uuid REFERENCES patient_identities(id),
  reviewed_by_user_id uuid REFERENCES users(id),
  reviewed_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX patient_intakes_org_status_idx ON patient_intakes (organization_id, status, created_at);


-- Pokriva edge case maloljetnika. Nije tenant-owned: staratelj je globalni odnos između
-- dva platformska identiteta, ne podatak jedne ordinacije.
CREATE TABLE guardianships (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  guardian_patient_identity_id uuid REFERENCES patient_identities(id),
  guardian_user_id uuid REFERENCES users(id),
  relationship text NOT NULL,
  valid_range daterange NOT NULL DEFAULT daterange(current_date, NULL),
  evidence_object_key text,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (guardian_patient_identity_id IS NOT NULL OR guardian_user_id IS NOT NULL)
);


CREATE TABLE encounters (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  provider_id uuid NOT NULL REFERENCES providers(id),
  location_id uuid REFERENCES locations(id),
  started_at timestamptz NOT NULL,
  ended_at timestamptz,
  status clinical_record_status NOT NULL DEFAULT 'draft',
  signed_at timestamptz
);


CREATE TABLE clinical_notes (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  author_provider_id uuid REFERENCES providers(id),
  note_type text NOT NULL,
  content_enc bytea NOT NULL,
  status clinical_record_status NOT NULL DEFAULT 'draft',
  supersedes_id uuid REFERENCES clinical_notes(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  signed_at timestamptz
);


CREATE TABLE allergies (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  substance_code text,
  substance_text text NOT NULL,
  criticality text,
  reaction text,
  verification_status text NOT NULL DEFAULT 'unconfirmed',
  recorded_by uuid REFERENCES providers(id),
  recorded_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE medications (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  author_provider_id uuid REFERENCES providers(id),
  medication_code text,
  medication_text text NOT NULL,
  dosage_text text,
  medication_status text NOT NULL DEFAULT 'active'
    CHECK (medication_status IN ('active','completed','stopped')),
  record_status clinical_record_status NOT NULL DEFAULT 'draft',
  effective_at timestamptz NOT NULL DEFAULT now(),
  supersedes_id uuid REFERENCES medications(id)
);


CREATE TABLE conditions (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  author_provider_id uuid REFERENCES providers(id),
  condition_code text,
  condition_text text NOT NULL,
  clinical_status text NOT NULL DEFAULT 'active'
    CHECK (clinical_status IN ('active','resolved','remission')),
  onset_date date,
  record_status clinical_record_status NOT NULL DEFAULT 'draft',
  effective_at timestamptz NOT NULL DEFAULT now(),
  supersedes_id uuid REFERENCES conditions(id)
);


CREATE TABLE observations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  author_provider_id uuid REFERENCES providers(id),
  observation_code text,
  observation_text text,
  value_text text,
  value_numeric numeric,
  unit text,
  record_status clinical_record_status NOT NULL DEFAULT 'draft',
  effective_at timestamptz NOT NULL DEFAULT now(),
  supersedes_id uuid REFERENCES observations(id)
);


CREATE TABLE tooth_events (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  author_provider_id uuid REFERENCES providers(id),
  dentition text NOT NULL CHECK (dentition IN ('primary','permanent')),
  tooth_code varchar(4) NOT NULL,
  surfaces text[] NOT NULL DEFAULT '{}',
  event_type text NOT NULL,
  clinical_code text,
  payload jsonb NOT NULL DEFAULT '{}',
  record_status clinical_record_status NOT NULL DEFAULT 'draft',
  effective_at timestamptz NOT NULL DEFAULT now(),
  supersedes_id uuid REFERENCES tooth_events(id)
);


CREATE TABLE treatment_plans (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  author_provider_id uuid REFERENCES providers(id),
  title text NOT NULL,
  description jsonb NOT NULL DEFAULT '{}',
  status text NOT NULL DEFAULT 'proposed'
    CHECK (status IN ('proposed','accepted','in_progress','completed','cancelled')),
  record_status clinical_record_status NOT NULL DEFAULT 'draft',
  created_at timestamptz NOT NULL DEFAULT now(),
  supersedes_id uuid REFERENCES treatment_plans(id),
  -- Migracija 0001_01_01_000031: pacijent je prihvatio plan (i predracun) u portalu.
  patient_accepted_at timestamptz
);


CREATE TABLE procedures (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  encounter_id uuid REFERENCES encounters(id),
  tooth_event_id uuid REFERENCES tooth_events(id),
  treatment_plan_id uuid REFERENCES treatment_plans(id),
  author_provider_id uuid REFERENCES providers(id),
  procedure_code text,
  procedure_text text NOT NULL,
  status text NOT NULL DEFAULT 'completed'
    CHECK (status IN ('planned','in_progress','completed','cancelled')),
  performed_at timestamptz,
  record_status clinical_record_status NOT NULL DEFAULT 'draft',
  supersedes_id uuid REFERENCES procedures(id)
);


-- ============================================================
-- 06 Scheduling i hitna pomoć
-- ============================================================

CREATE TABLE services (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  name text NOT NULL,
  category text NOT NULL,
  duration_min integer NOT NULL CHECK (duration_min > 0),
  buffer_before_min integer NOT NULL DEFAULT 0,
  buffer_after_min integer NOT NULL DEFAULT 0,
  booking_mode text NOT NULL CHECK (booking_mode IN ('direct','indirect','staff_only')),
  required_capabilities jsonb NOT NULL DEFAULT '[]',
  public boolean NOT NULL DEFAULT false,
  emergency boolean NOT NULL DEFAULT false,
  emergency_reserve_slots_per_day smallint NOT NULL DEFAULT 0
    CHECK (emergency_reserve_slots_per_day >= 0),
  -- Migracija 0001_01_01_000028: upute nakon zahvata, samo iza potpisanog linka (pravilo 7).
  aftercare_instructions text
);


CREATE TABLE appointments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  patient_identity_id uuid REFERENCES patient_identities(id),
  provider_id uuid REFERENCES providers(id),
  service_id uuid REFERENCES services(id),
  slot tstzrange NOT NULL,
  status appointment_status NOT NULL DEFAULT 'requested',
  source text NOT NULL DEFAULT 'staff',
  triage_summary jsonb,
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000024 (spec 002 PX-14): pacijent potvrdio dolazak linkom iz podsjetnika.
  patient_confirmed_at timestamptz,
  CHECK (lower(slot) < upper(slot))
);


CREATE TABLE appointment_resources (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  appointment_id uuid NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
  resource_id uuid NOT NULL REFERENCES resources(id),
  slot tstzrange NOT NULL,
  active boolean NOT NULL DEFAULT true,
  EXCLUDE USING gist (resource_id WITH =, slot WITH &&) WHERE (active)
);


CREATE TABLE provider_busy_intervals (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  provider_id uuid NOT NULL REFERENCES providers(id),
  appointment_id uuid REFERENCES appointments(id),
  slot tstzrange NOT NULL,
  active boolean NOT NULL DEFAULT true,
  EXCLUDE USING gist (provider_id WITH =, slot WITH &&) WHERE (active)
);


CREATE TABLE triage_assessments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid REFERENCES organizations(id),
  patient_identity_id uuid REFERENCES patient_identities(id),
  input_enc bytea,
  output jsonb NOT NULL,
  urgency text NOT NULL,
  model_name text,
  model_version text,
  prompt_version text,
  reviewed_by uuid REFERENCES users(id),
  reviewed_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE waitlist_entries (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  service_id uuid NOT NULL REFERENCES services(id),
  location_id uuid REFERENCES locations(id),
  preferred_range tstzrange,
  priority smallint NOT NULL DEFAULT 0,
  status text NOT NULL DEFAULT 'waiting'
    CHECK (status IN ('waiting','offered','booked','expired','cancelled')),
  created_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE emergency_duty_shifts (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  provider_id uuid REFERENCES providers(id),
  slot tstzrange NOT NULL,
  walk_in_only boolean NOT NULL DEFAULT true,
  contact_phone text,
  published boolean NOT NULL DEFAULT false,
  note jsonb NOT NULL DEFAULT '{}',
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (lower(slot) < upper(slot)),
  EXCLUDE USING gist (location_id WITH =, slot WITH &&) WHERE (published)
);


-- Namjerno bez patient_identity_id i bez koordinata pacijenta: koordinate pretrage se koriste
-- samo u trenutku upita (ll_to_earth poređenje sa idx_locations_geo) i ne persistuju se, jer
-- nisu klinički niti operativno neophodne, a povećavaju rizik po Ustav §7.
CREATE TABLE emergency_routing_logs (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  occurred_at timestamptz NOT NULL DEFAULT now(),
  requested_language varchar(8),
  radius_km numeric(6,2),
  results_count integer,
  served_location_id uuid REFERENCES locations(id),
  red_flag boolean NOT NULL DEFAULT false,
  outcome text,
  context jsonb NOT NULL DEFAULT '{}'
);


-- ============================================================
-- 07 Dijeljenje i saglasnost
-- ============================================================

CREATE TABLE practice_relationships (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  status text NOT NULL,
  verification_method text,
  verified_at timestamptz,
  UNIQUE (organization_id, patient_identity_id)
);


CREATE TABLE consent_grants (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  recipient_organization_id uuid NOT NULL REFERENCES organizations(id),
  source_organization_ids uuid[] NOT NULL DEFAULT '{}',
  scopes text[] NOT NULL,
  purpose text NOT NULL,
  status consent_status NOT NULL DEFAULT 'active',
  valid_from timestamptz NOT NULL DEFAULT now(),
  valid_until timestamptz,
  revoked_at timestamptz,
  notice_version text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now()
);


-- T402 (migracija 0001_01_01_000015): jednokratan, vremenski ogranicen poziv ordinacije
-- pacijentu da potvrdi practice_relationships. token_hash je HMAC (EncryptedBinary::deterministicHash),
-- sirovi token se nikad ne persistuje.
CREATE TABLE practice_invitations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  token_hash text NOT NULL,
  expires_at timestamptz NOT NULL,
  used_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);


-- ============================================================
-- 08 Direktorijum i marketplace
-- ============================================================

CREATE TABLE public_profiles (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id),
  headline jsonb NOT NULL DEFAULT '{}',
  description jsonb NOT NULL DEFAULT '{}',
  gallery jsonb NOT NULL DEFAULT '[]',
  published boolean NOT NULL DEFAULT false,
  verified_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);


-- Aplikacioni sloj mora provjeriti da appointment_id pripada istom patient_identity_id i da je
-- posjeta završena prije nego dozvoli recenziju; DB to ne može provjeriti bez triggera na
-- appointments, pa je pravilo dokumentovano ovdje umjesto implementirano kao CHECK.
CREATE TABLE reviews (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  appointment_id uuid NOT NULL REFERENCES appointments(id),
  rating smallint NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment text,
  verified_visit boolean NOT NULL DEFAULT false,
  status text NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending','published','rejected','removed')),
  published_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);


-- Sponzorisani rezultat mora biti označen (disclosure_label) svuda gdje se prikazuje.
CREATE TABLE sponsored_campaigns (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id),
  budget numeric(10,2),
  period tstzrange NOT NULL,
  active boolean NOT NULL DEFAULT true,
  disclosure_label text NOT NULL DEFAULT 'Sponsored',
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (lower(period) < upper(period))
);


-- Praznici su podatak, ne hardkod. Entiteti BiH se predstavljaju kao subdivision_code
-- (BA-BIH, BA-SRP, BA-BRC); NULL subdivision_code znači praznik na nivou cijele države.
CREATE TABLE public_holidays (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  country_code char(2) NOT NULL,
  subdivision_code text,
  holiday_date date NOT NULL,
  name jsonb NOT NULL DEFAULT '{}',
  UNIQUE NULLS NOT DISTINCT (country_code, subdivision_code, holiday_date)
);


-- ============================================================
-- 09 Komercijalno
-- ============================================================

CREATE TABLE price_items (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  service_id uuid REFERENCES services(id),
  name text NOT NULL,
  price_type text NOT NULL CHECK (price_type IN ('fixed','range','estimate_after_exam')),
  amount_min numeric(10,2),
  amount_max numeric(10,2),
  currency char(3) NOT NULL DEFAULT 'BAM',
  active boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (
    (price_type = 'fixed' AND amount_min IS NOT NULL AND amount_max IS NULL)
    OR (price_type = 'range' AND amount_min IS NOT NULL AND amount_max IS NOT NULL AND amount_min <= amount_max)
    OR (price_type = 'estimate_after_exam')
  )
);


CREATE TABLE invoices (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  appointment_id uuid REFERENCES appointments(id),
  status text NOT NULL DEFAULT 'draft'
    CHECK (status IN ('draft','issued','paid','void','overdue')),
  total_amount numeric(10,2) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT 'BAM',
  issued_at timestamptz,
  -- Migracija 0001_01_01_000016: fiskalni trag. Prije ovoga je FiscalReceiptReference bio vracan
  -- iz adaptera ali nigdje cuvan — placena a nefiskalizovana faktura se nije mogla razlikovati od
  -- fiskalizovane. Jurisdikcija je entitetska u BiH (FBiH i RS imaju odvojene sisteme), pa
  -- country_code na organizaciji nije dovoljan. fiscal_payload cuva odgovor provajdera za
  -- reklamacije/reviziju.
  fiscal_receipt_number text,
  fiscal_jurisdiction text,
  fiscalized_at timestamptz,
  fiscal_payload jsonb,
  due_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT invoices_fiscal_jurisdiction_check
    CHECK (fiscal_jurisdiction IS NULL OR fiscal_jurisdiction IN ('ba-fbih','ba-srp','rs','mk'))
);

-- Dupli fiskalni broj unutar iste jurisdikcije znaci dvostruko prijavljen promet — poreski
-- prekrsaj, ne samo aplikativna greska.
CREATE UNIQUE INDEX idx_invoices_fiscal_receipt
  ON invoices (fiscal_jurisdiction, fiscal_receipt_number)
  WHERE fiscal_receipt_number IS NOT NULL;


CREATE TABLE payments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  invoice_id uuid NOT NULL REFERENCES invoices(id),
  amount numeric(10,2) NOT NULL,
  currency char(3) NOT NULL DEFAULT 'BAM',
  -- Migracija 0001_01_01_000016: 'wallet' za digitalne novcanike (Skrill) — Monri je karticni
  -- gateway pa ostaje 'card', ali novcanik pod 'card' bi bio netacna finansijska klasifikacija.
  method text NOT NULL CHECK (method IN ('card','cash','bank_transfer','insurance','wallet')),
  status text NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending','completed','failed','refunded')),
  paid_at timestamptz,
  provider_reference text,
  created_at timestamptz NOT NULL DEFAULT now()
);

-- Plan otplate na rate (spec 002): rata nema status; placena je kad zavrsene uplate pokriju zbir rata do nje.
CREATE TABLE invoice_installments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  invoice_id uuid NOT NULL REFERENCES invoices(id) ON DELETE CASCADE,
  sequence smallint NOT NULL CHECK (sequence >= 1),
  due_on date NOT NULL,
  amount numeric(12,2) NOT NULL CHECK (amount > 0),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (invoice_id, sequence)
);
CREATE INDEX invoice_installments_org_due_idx ON invoice_installments (organization_id, due_on);

-- Migracija 0001_01_01_000036: javni profil ordinacije. Clan tima ne mora imati nalog; slike se
-- isporucuju javno samo za javno vidljive lokacije, server ih ponovo kodira pri uploadu.
CREATE TABLE practice_team_members (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id) ON DELETE CASCADE,
  user_id uuid REFERENCES users(id),
  display_name text NOT NULL,
  role text NOT NULL CHECK (role IN ('dental_nurse', 'assistant', 'hygienist', 'dental_technician', 'reception', 'manager', 'other')),
  title text,
  short_bio text,
  public boolean NOT NULL DEFAULT true,
  sort smallint NOT NULL DEFAULT 0,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX practice_team_members_org_idx ON practice_team_members (organization_id, location_id, sort);

CREATE TABLE practice_media (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id) ON DELETE CASCADE,
  kind text NOT NULL CHECK (kind IN ('logo', 'cover', 'gallery', 'portrait', 'team')),
  provider_id uuid REFERENCES providers(id) ON DELETE CASCADE,
  team_member_id uuid REFERENCES practice_team_members(id) ON DELETE CASCADE,
  object_key text NOT NULL,
  mime_type text NOT NULL CHECK (mime_type IN ('image/jpeg', 'image/png')),
  width integer NOT NULL,
  height integer NOT NULL,
  caption text,
  sort smallint NOT NULL DEFAULT 0,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (kind <> 'portrait' OR provider_id IS NOT NULL),
  CHECK (kind <> 'team' OR team_member_id IS NOT NULL)
);
CREATE INDEX practice_media_org_idx ON practice_media (organization_id, location_id, kind, sort);

-- Migracija 0001_01_01_000037: inventar i repromaterijal. quantity odrzava InventoryService pod
-- zakljucavanjem; inventory_movements je dnevnik samo za dopisivanje (ispravka = korekcija).
CREATE TABLE inventory_items (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid REFERENCES locations(id),
  name text NOT NULL,
  category text NOT NULL DEFAULT 'consumable' CHECK (category IN ('consumable', 'material', 'anesthetic', 'instrument', 'disinfection', 'protective', 'lab', 'medication', 'other')),
  unit text NOT NULL DEFAULT 'pcs' CHECK (unit IN ('pcs', 'box', 'pack', 'ml', 'g', 'carpule', 'syringe', 'pair')),
  sku text,
  supplier text,
  min_quantity numeric(12,2) NOT NULL DEFAULT 0 CHECK (min_quantity >= 0),
  quantity numeric(12,2) NOT NULL DEFAULT 0 CHECK (quantity >= 0),
  unit_cost numeric(12,2) CHECK (unit_cost IS NULL OR unit_cost >= 0),
  active boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX inventory_items_org_idx ON inventory_items (organization_id, active, name);

CREATE TABLE inventory_movements (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  item_id uuid NOT NULL REFERENCES inventory_items(id),
  type text NOT NULL CHECK (type IN ('receipt', 'usage', 'adjustment', 'waste')),
  quantity numeric(12,2) NOT NULL CHECK (quantity <> 0),
  balance_after numeric(12,2) NOT NULL CHECK (balance_after >= 0),
  lot_number text,
  expires_on date,
  unit_cost numeric(12,2) CHECK (unit_cost IS NULL OR unit_cost >= 0),
  note text,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX inventory_movements_item_idx ON inventory_movements (item_id, created_at);
CREATE INDEX inventory_movements_expiry_idx ON inventory_movements (organization_id, expires_on) WHERE expires_on IS NOT NULL;

CREATE FUNCTION inventory_movements_append_only() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'inventory_movements je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER inventory_movements_append_only BEFORE UPDATE OR DELETE ON inventory_movements FOR EACH ROW EXECUTE FUNCTION inventory_movements_append_only();

-- Migracija 0001_01_01_000017: referenca koju MI izdajemo platnom provajderu — callback po njoj
-- pronalazi red. Dva reda sa istom referencom znače da callback ne može znati koji je pravi;
-- aplikacija to detektuje, ali detekcija u kodu nije isto što i nemogućnost u bazi. Parcijalan
-- indeks jer je NULL legitiman (gotovina, bankovni transfer).
CREATE UNIQUE INDEX idx_payments_provider_reference
  ON payments (provider_reference)
  WHERE provider_reference IS NOT NULL;


CREATE TABLE subscriptions (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  plan_code text NOT NULL,
  status text NOT NULL DEFAULT 'trialing'
    CHECK (status IN ('trialing','active','past_due','cancelled')),
  seats integer NOT NULL DEFAULT 1,
  current_period tstzrange,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (current_period IS NULL OR lower(current_period) < upper(current_period))
);


-- ============================================================
-- 09a Identifikatori pacijenta po kanalu (migracija 0001_01_01_000016)
-- ============================================================
--
-- Bez ove tabele messaging kaskada radi samo djelimično: telefon iz patient_identities.contact_enc
-- pokriva viber/whatsapp/sms, ali Telegram koristi chat_id koji NIJE telefon i ne može se izvesti
-- (bot ne može inicirati razgovor — pacijent mora prvi poslati /start).
--
-- identifier_enc je šifrovan istim mehanizmom kao contact_enc (EncryptedBinary) — identifikator
-- kanala je lični podatak, ne tehnički ključ. opt_in_at je pravni artefakt, ne UX detalj: slanje
-- na messaging kanal bez dokazanog opt-ina je problem i po GDPR-u i po ToS-u samih platformi
-- (posebno WhatsApp).

CREATE TABLE patient_channel_identities (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  channel text NOT NULL,
  identifier_enc bytea NOT NULL,
  -- identifier_hash (migracija 0001_01_01_000018): deterministički HMAC identifikatora (isti
  -- mehanizam kao patient_identities.national_id_hash). identifier_enc je nedeterministički
  -- šifrat pa se red ne može NAĆI po identifikatoru — a Viber `unsubscribed` webhook nosi SAMO
  -- subscriber ID i povlačenje opt-ina se mora sprovesti bez dekriptovanja svih redova.
  identifier_hash text,
  opt_in_at timestamptz,
  verified_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (patient_identity_id, channel),
  CONSTRAINT patient_channel_identities_channel_check
    CHECK (channel IN ('sms','whatsapp','viber','telegram'))
);

CREATE INDEX patient_channel_identities_channel_identifier_hash_idx
  ON patient_channel_identities (channel, identifier_hash);

-- Opt-in tokeni (migracija 0001_01_01_000018): jednokratni, vremenski ograničeni deep-link token
-- kojim se pacijentov Telegram chat_id / Viber subscriber ID vezuje za patient_identities red.
-- Ordinacija/portal izdaju link (t.me/<bot>?start=<token>, viber://pa?chatURI=...&context=<token>),
-- webhook (App\Http\Controllers\Webhooks\*) token zamijeni za patient_channel_identities red sa
-- opt_in_at. Čuva se ISKLJUČIVO deterministički hash tokena, nikad plaintext — procureni red iz
-- baze nije dovoljan da se tuđi nalog veže na napadačev Telegram. channel NULL = bilo koji
-- messaging kanal (isti link radi za Telegram i Viber).

CREATE TABLE channel_opt_in_tokens (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  token_hash text NOT NULL UNIQUE,
  channel text,
  expires_at timestamptz NOT NULL,
  used_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT channel_opt_in_tokens_channel_check
    CHECK (channel IS NULL OR channel IN ('sms','whatsapp','viber','telegram'))
);


-- ============================================================
-- 09b Geo šifarnik (migracija 0001_01_01_000016)
-- ============================================================
--
-- NAMJERNO bez FK sa locations.city / locations.country_code: šifarnik je pomoć pri unosu
-- (autocomplete pri registraciji), osnova filtera u direktorijumu i izvor koordinata za
-- geo pretragu bez geocoding poziva — nikad ograničenje. Bilo koji grad i bilo koja država
-- moraju ostati unosivi (produktni zahtjev), pa slobodan tekst na `locations` ostaje izvor
-- istine za tu konkretnu lokaciju.

CREATE TABLE countries (
  code char(2) PRIMARY KEY,
  name text NOT NULL,
  name_localized jsonb NOT NULL DEFAULT '{}'::jsonb,
  calling_code text,
  currency_code char(3),
  default_timezone text,
  -- Fokus tržište (bivša Jugoslavija) se u UI-u nudi prvo; ovo je redoslijed prikaza, ne dozvola.
  primary_market boolean NOT NULL DEFAULT false,
  active boolean NOT NULL DEFAULT true
);


CREATE TABLE cities (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  country_code char(2) NOT NULL REFERENCES countries(code),
  subdivision_code varchar(10),
  name text NOT NULL,
  -- Latinični oblik bez dijakritike: pretraga "Banja Luka" mora naći i "Бања Лука". Isti problem
  -- koji Transliterator rješava za korisnički unos, ovdje predračunato radi indeksa.
  name_ascii text NOT NULL,
  name_localized jsonb NOT NULL DEFAULT '{}'::jsonb,
  latitude numeric(9,6),
  longitude numeric(9,6),
  population integer,
  active boolean NOT NULL DEFAULT true,
  UNIQUE (country_code, name)
);

CREATE INDEX cities_country_code_name_ascii_index ON cities (country_code, name_ascii);


-- ============================================================
-- 10 Notifikacije i dokumenti
-- ============================================================

CREATE TABLE documents (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  uploaded_by uuid REFERENCES users(id),
  object_key text NOT NULL UNIQUE,
  filename text NOT NULL,
  mime_type text NOT NULL,
  size_bytes bigint NOT NULL,
  sha256 char(64) NOT NULL,
  malware_status text NOT NULL DEFAULT 'pending',
  metadata jsonb NOT NULL DEFAULT '{}',
  created_at timestamptz NOT NULL DEFAULT now()
);


-- linked_id je polimorfna referenca (bez FK) ka tabeli određenoj kolonom linked_type.
CREATE TABLE document_links (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  document_id uuid NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
  linked_type text NOT NULL
    CHECK (linked_type IN
      ('encounter','clinical_note','tooth_event','treatment_plan','procedure','appointment','triage_assessment')),
  linked_id uuid NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (document_id, linked_type, linked_id)
);


-- Samo metapodaci o slanju; sadržaj poruke se ovdje ne čuva.
-- Migracija 0001_01_01_000029: obavjestenje ordinacije pacijentima (kaskada kanala, opt-in).
CREATE TABLE practice_notices (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  body text NOT NULL CHECK (char_length(body) BETWEEN 5 AND 320),
  audience text NOT NULL CHECK (audience IN ('all', 'upcoming')),
  range_from date,
  range_to date,
  created_by_user_id uuid REFERENCES users(id),
  recipients integer NOT NULL DEFAULT 0,
  sent integer NOT NULL DEFAULT 0,
  status text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'sending', 'done')),
  created_at timestamptz NOT NULL DEFAULT now()
);


CREATE TABLE notification_log (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid REFERENCES patient_identities(id),
  -- Migracija 0001_01_01_000016: viber/telegram/signal dodani jer u regionu messaging aplikacije
  -- imaju vecu penetraciju i drasticno nizu cijenu od SMS-a (SMS je fallback kanal, ne primarni).
  channel text NOT NULL CHECK (channel IN ('sms','email','whatsapp','viber','telegram','push')),
  template_key text NOT NULL,
  status text NOT NULL DEFAULT 'queued',
  provider_message_id text,
  sent_at timestamptz,
  -- delivered_at (migracija 0001_01_01_000019): vrijeme kad je provajder POTVRDIO isporuku.
  -- `status='sent'` znači samo "provajder primio zahtjev" — SMS na ugašen telefon ili blokiran
  -- bot i dalje izgledaju kao uspjeh. NULL uz `sent` znači "poslato, potvrda nije stigla", što
  -- je različito od neuspjeha.
  delivered_at timestamptz,
  error text,
  created_at timestamptz NOT NULL DEFAULT now()
);

-- Webhook provajdera nosi ISKLJUČIVO provider_message_id, pa bez ovog indeksa svaki izvještaj o
-- dostavi radi sekvencijalno čitanje cijele tabele. Djelimičan (WHERE NOT NULL) jer redovi u
-- statusu queued/failed nemaju taj identifikator.
CREATE INDEX notification_log_provider_message_id_idx
  ON notification_log (provider_message_id) WHERE provider_message_id IS NOT NULL;


-- ============================================================
-- 11 Audit (particionisano)
-- ============================================================

CREATE TABLE access_audit_logs (
  id bigint GENERATED ALWAYS AS IDENTITY,
  occurred_at timestamptz NOT NULL DEFAULT now(),
  actor_user_id uuid REFERENCES users(id),
  acting_organization_id uuid REFERENCES organizations(id),
  patient_identity_id uuid REFERENCES patient_identities(id),
  action text NOT NULL,
  resource_type text NOT NULL,
  resource_id uuid,
  purpose text,
  consent_grant_id uuid REFERENCES consent_grants(id),
  result text NOT NULL,
  context jsonb NOT NULL DEFAULT '{}',
  PRIMARY KEY (id, occurred_at)
) PARTITION BY RANGE (occurred_at);

-- Sigurnosna mreža: hvata sve što ne upadne u eksplicitnu mjesečnu particiju (npr. backfill
-- stariji od izrađenih particija, ili budući redovi prije nego scheduled job stigne da kreira
-- narednu particiju). Bez ovoga bi INSERT bacio grešku, a audit log je append-only i obavezan
-- po Ustavu §4 — ne smije prekinuti pisanje.
CREATE TABLE access_audit_logs_default PARTITION OF access_audit_logs DEFAULT;

-- Primjer mjesečnih particija za tekuću (2026) godinu. U produkciji ih kreira scheduled job
-- (pg_cron) ili pg_partman po istom obrascu imenovanja (access_audit_logs_YYYY_MM), unaprijed
-- za nekoliko mjeseci, tako da redovi rijetko ili nikad ne padnu u DEFAULT particiju.
CREATE TABLE access_audit_logs_2026_07 PARTITION OF access_audit_logs
  FOR VALUES FROM ('2026-07-01') TO ('2026-08-01');
CREATE TABLE access_audit_logs_2026_08 PARTITION OF access_audit_logs
  FOR VALUES FROM ('2026-08-01') TO ('2026-09-01');
CREATE TABLE access_audit_logs_2026_09 PARTITION OF access_audit_logs
  FOR VALUES FROM ('2026-09-01') TO ('2026-10-01');
CREATE TABLE access_audit_logs_2026_10 PARTITION OF access_audit_logs
  FOR VALUES FROM ('2026-10-01') TO ('2026-11-01');

-- Append-only po Ustavu §4: niko ne smije mijenjati ili brisati već upisan audit red.
-- Napomena: privilegije se ne prenose automatski na particije kreirane kasnije od strane
-- scheduled joba — taj job mora ponoviti isti REVOKE nad svakom novom particijom.
REVOKE UPDATE, DELETE ON access_audit_logs FROM PUBLIC;

-- Drugi sloj (migracija 0001_01_01_000021): REVOKE gore NE važi za vlasnika tabele, a od odluke
-- iz DEPLOYMENT.md § Jedna aplikaciona rola aplikacija radi kao rola koja JESTE vlasnik. Bez
-- ovog trigera je `UPDATE access_audit_logs SET ...` pod tom rolom uredno prolazio (izmjereno).
-- Row-level trigger na particionisanoj tabeli PostgreSQL automatski primjenjuje i na SVAKU
-- kasnije kreiranu particiju — za razliku od privilegija, koje se ne nasljeđuju.
CREATE OR REPLACE FUNCTION access_audit_logs_append_only() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'access_audit_logs je append-only (Ustav §4): % nije dozvoljen', TG_OP
    USING ERRCODE = 'insufficient_privilege';
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER access_audit_logs_no_update_delete
  BEFORE UPDATE OR DELETE ON access_audit_logs
  FOR EACH ROW EXECUTE FUNCTION access_audit_logs_append_only();


-- ============================================================
-- 11b API tokeni (Sanctum, migracija 0001_01_01_000020)
-- ============================================================
--
-- Token autentikacija za pacijentskog mobilnog klijenta (ADR-0017). NAMJERNO se ne koristi
-- Sanctumova ugrađena migracija: ona radi `morphs('tokenable')` sa **bigint** ID-em, a `users.id`
-- je ovdje **uuid** — token se s njom ne bi mogao vezati za korisnika. Sanctumovo automatsko
-- učitavanje migracija je isključeno (`Sanctum::ignoreMigrations()` u AppServiceProvider).
--
-- `expires_at` je nullable samo zato što Sanctum tako očekuje; PatientApiTokenService ga UVIJEK
-- postavlja — token bez roka je trajan pristup kliničkim podacima.

CREATE TABLE personal_access_tokens (
  id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tokenable_type varchar(255) NOT NULL,
  tokenable_id uuid NOT NULL,
  name text NOT NULL,
  token varchar(64) NOT NULL UNIQUE,
  abilities text,
  last_used_at timestamptz,
  expires_at timestamptz,
  created_at timestamptz,
  updated_at timestamptz
);

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index
  ON personal_access_tokens (tokenable_type, tokenable_id);
CREATE INDEX personal_access_tokens_expires_at_index ON personal_access_tokens (expires_at);


-- ============================================================
-- 12 Indeksi
-- ============================================================

-- Osnovni klinički i scheduling indeksi
CREATE INDEX idx_patient_record_patient ON organization_patient_records(patient_identity_id);
CREATE INDEX idx_encounter_patient_time ON encounters(patient_identity_id, started_at DESC);
CREATE INDEX idx_tooth_history ON tooth_events(patient_identity_id, tooth_code, effective_at DESC);
CREATE INDEX idx_appointment_org_slot ON appointments USING gist(organization_id, slot);
CREATE INDEX idx_consent_recipient ON consent_grants(recipient_organization_id, patient_identity_id);

-- Audit
CREATE INDEX idx_audit_patient_time ON access_audit_logs (patient_identity_id, occurred_at DESC);
CREATE INDEX idx_audit_actor_time ON access_audit_logs (actor_user_id, occurred_at DESC);

-- Geo i direktorijum (Faza 2C). ll_to_earth vraća domain "earth" nad cube; GiST radi nad njim
-- preko earthdistance ekstenzije. Argumenti se eksplicitno kastuju u float8 jer numeric->float8
-- nije implicitni cast u razrešavanju argumenata funkcije.
CREATE INDEX idx_locations_geo ON locations
  USING gist (ll_to_earth(latitude::float8, longitude::float8))
  WHERE public_listed AND geocode_status = 'geocoded';
CREATE INDEX idx_location_opening_hours_day ON location_opening_hours(location_id, weekday);
CREATE INDEX idx_location_closures_org_period ON location_closures USING gist (organization_id, period);
CREATE INDEX idx_provider_absences_provider_slot ON provider_absences USING gist (provider_id, slot);

-- organization_id indeksi na tenant-owned tabelama (performanse i preduslov za RLS iz sekcije 13)
CREATE INDEX idx_locations_org ON locations(organization_id);
CREATE INDEX idx_provider_engagements_org ON provider_engagements(organization_id);
CREATE INDEX idx_resources_org ON resources(organization_id, location_id);
CREATE INDEX idx_resource_blocks_org ON resource_blocks(organization_id);
CREATE INDEX idx_location_opening_hours_org ON location_opening_hours(organization_id);
CREATE INDEX idx_provider_absences_org ON provider_absences(organization_id) WHERE organization_id IS NOT NULL;
CREATE INDEX idx_engagement_schedules_org ON engagement_schedules(organization_id);
CREATE INDEX idx_location_languages_org ON location_languages(organization_id);
CREATE INDEX idx_encounters_org ON encounters(organization_id);
CREATE INDEX idx_clinical_notes_org ON clinical_notes(organization_id);
CREATE INDEX idx_allergies_org ON allergies(organization_id);
CREATE INDEX idx_medications_org ON medications(organization_id, patient_identity_id);
CREATE INDEX idx_conditions_org ON conditions(organization_id, patient_identity_id);
CREATE INDEX idx_observations_org ON observations(organization_id, patient_identity_id);
CREATE INDEX idx_tooth_events_org ON tooth_events(organization_id);
CREATE INDEX idx_treatment_plans_org ON treatment_plans(organization_id, patient_identity_id);
CREATE INDEX idx_procedures_org ON procedures(organization_id, patient_identity_id);
CREATE INDEX idx_services_org ON services(organization_id);
CREATE INDEX idx_waitlist_org ON waitlist_entries(organization_id, status);
CREATE INDEX idx_emergency_duty_shifts_org ON emergency_duty_shifts(organization_id);
CREATE INDEX idx_documents_org ON documents(organization_id);
CREATE INDEX idx_document_links_org ON document_links(organization_id);
CREATE INDEX idx_notification_log_org ON notification_log(organization_id);
CREATE INDEX idx_triage_org ON triage_assessments(organization_id);
CREATE INDEX idx_public_profiles_org ON public_profiles(organization_id);
CREATE INDEX idx_reviews_org ON reviews(organization_id);
CREATE INDEX idx_sponsored_campaigns_org ON sponsored_campaigns(organization_id);
CREATE INDEX idx_price_items_org ON price_items(organization_id);
CREATE INDEX idx_invoices_org ON invoices(organization_id);
CREATE INDEX idx_payments_org ON payments(organization_id);
CREATE INDEX idx_subscriptions_org ON subscriptions(organization_id);


-- ============================================================
-- 13 Row Level Security
-- ============================================================

-- Kontrakt: aplikacija mora izvršiti `SET LOCAL dentalhub.organization_id = '<uuid>'` na početku
-- SVAKE tenant transakcije (Laravel middleware, prije bilo kog upita nad tabelama ispod). Laravel
-- global scope nad organization_id je pomoć za ergonomiju upita, NIJE zamjena za RLS — global
-- scope se lako zaobiđe (raw query, zaboravljen scope, drugi kontekst), RLS ne.
--
-- Politika je default-deny: ako `dentalhub.organization_id` nije postavljen, current_setting
-- vraća NULL, poređenje organization_id = NULL je NULL (nije TRUE), pa red nije vidljiv.
--
-- RLS namjerno NE pokriva cross-tenant čitanje kroz consent_grants (ordinacija B koja čita
-- izvorni zapis ordinacije A uz aktivnu saglasnost). To ostaje na policy/aplikacionom sloju,
-- gdje se provjerava validnost i scope granta — RLS ovdje bi zahtijevao proveru granta unutar
-- same politike (podupit po transakciji), što je namjerno izostavljeno iz MVP-a radi
-- jednostavnosti i performansi; policy sloj mora nadoknaditi tu provjeru pri svakom pristupu.

ALTER TABLE practice_notices ENABLE ROW LEVEL SECURITY;
ALTER TABLE practice_notices FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON practice_notices
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE lab_orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE lab_orders FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON lab_orders
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE invoice_installments ENABLE ROW LEVEL SECURITY;
ALTER TABLE invoice_installments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON invoice_installments
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE staff_invitations ENABLE ROW LEVEL SECURITY;
ALTER TABLE staff_invitations FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON staff_invitations
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE practice_team_members ENABLE ROW LEVEL SECURITY;
ALTER TABLE practice_team_members FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON practice_team_members
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE practice_media ENABLE ROW LEVEL SECURITY;
ALTER TABLE practice_media FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON practice_media
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE inventory_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory_items FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON inventory_items
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE inventory_movements ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory_movements FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON inventory_movements
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE treatment_consents ENABLE ROW LEVEL SECURITY;
ALTER TABLE treatment_consents FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON treatment_consents
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE patient_intakes ENABLE ROW LEVEL SECURITY;
ALTER TABLE patient_intakes FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON patient_intakes
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE organization_patient_records ENABLE ROW LEVEL SECURITY;
ALTER TABLE organization_patient_records FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON organization_patient_records
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE encounters ENABLE ROW LEVEL SECURITY;
ALTER TABLE encounters FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON encounters
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE clinical_notes ENABLE ROW LEVEL SECURITY;
ALTER TABLE clinical_notes FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON clinical_notes
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE allergies ENABLE ROW LEVEL SECURITY;
ALTER TABLE allergies FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON allergies
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE tooth_events ENABLE ROW LEVEL SECURITY;
ALTER TABLE tooth_events FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON tooth_events
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE documents ENABLE ROW LEVEL SECURITY;
ALTER TABLE documents FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON documents
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE appointments ENABLE ROW LEVEL SECURITY;
ALTER TABLE appointments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON appointments
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

-- triage_assessments.organization_id je nullable (anonimna trijaža prije izbora ordinacije).
-- Pod ovom politikom takvi redovi (organization_id IS NULL) nisu vidljivi ni jednom tenant
-- kontekstu — to je namjerno; njihov naredni pristup ide kroz aplikacioni put koji ne
-- zavisi od RLS transakcionog konteksta.
ALTER TABLE triage_assessments ENABLE ROW LEVEL SECURITY;
ALTER TABLE triage_assessments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON triage_assessments
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE medications ENABLE ROW LEVEL SECURITY;
ALTER TABLE medications FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON medications
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE conditions ENABLE ROW LEVEL SECURITY;
ALTER TABLE conditions FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON conditions
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE observations ENABLE ROW LEVEL SECURITY;
ALTER TABLE observations FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON observations
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE treatment_plans ENABLE ROW LEVEL SECURITY;
ALTER TABLE treatment_plans FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON treatment_plans
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);

ALTER TABLE procedures ENABLE ROW LEVEL SECURITY;
ALTER TABLE procedures FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON procedures
  USING (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('dentalhub.organization_id', true), '')::uuid);


-- ============================================================
-- 14 Framework tabele (cache, sesije, red poslova)
-- ============================================================
--
-- Migracija 0001_01_01_000022. Preporučeni driver za sve troje je i dalje **redis**
-- (`config/cache.php`, `config/session.php`, `config/queue.php` imaju `redis` kao default), a ove
-- tabele postoje da `database` driver bude ISPRAVNA ALTERNATIVA umjesto tihog kvara.
--
-- Zašto su dodate: Laravelov vlastiti default za `CACHE_STORE`/`SESSION_DRIVER`/`QUEUE_CONNECTION`
-- je `database`, pa svaki `.env` prepisan iz generičkog Laravel šablona prebaci aplikaciju na
-- driver za koji ranije nije postojala nijedna tabela. Izmjereno na produkcijskoj slici: sa
-- `CACHE_STORE=database` javni `/up` vraća HTTP 500 pri PRVOM zahtjevu (boot log pritom pokazuje
-- potpun uspjeh), healthcheck padne, kontejner je `unhealthy` i deploy stane.
--
-- `sessions.user_id` je **uuid**, ne bigint kao u Laravelovoj stock migraciji — `users.id` je u
-- ovom repou uuid. Isti razlog zbog kojeg sekcija 11b koristi `uuidMorphs`. Namjerno BEZ foreign
-- key-a: sesija mora preživjeti brisanje korisnika, a Laravel tu kolonu koristi samo kao indeks.
--
-- NAPOMENA o queue-u: `config/horizon.php` je vezan na `connection => 'redis'`. Sa
-- `QUEUE_CONNECTION=database` poslovi uredno padnu u `jobs`, ali ih Horizon NIKAD ne pokupi —
-- podsjetnici se tiho ne šalju. Zato `deploy:check` za queue javlja FAIL, a za keš i sesije samo
-- upozorenje.

CREATE TABLE cache (
  key varchar(255) PRIMARY KEY,
  value text NOT NULL,
  expiration integer NOT NULL
);

CREATE TABLE cache_locks (
  key varchar(255) PRIMARY KEY,
  owner varchar(255) NOT NULL,
  expiration integer NOT NULL
);

CREATE TABLE sessions (
  id varchar(255) PRIMARY KEY,
  user_id uuid,
  ip_address varchar(45),
  user_agent text,
  payload text NOT NULL,
  last_activity integer NOT NULL
);
CREATE INDEX sessions_user_id_index ON sessions (user_id);
CREATE INDEX sessions_last_activity_index ON sessions (last_activity);

CREATE TABLE jobs (
  id bigserial PRIMARY KEY,
  queue varchar(255) NOT NULL,
  payload text NOT NULL,
  attempts smallint NOT NULL,
  reserved_at integer,
  available_at integer NOT NULL,
  created_at integer NOT NULL
);
CREATE INDEX jobs_queue_index ON jobs (queue);

CREATE TABLE job_batches (
  id varchar(255) PRIMARY KEY,
  name varchar(255) NOT NULL,
  total_jobs integer NOT NULL,
  pending_jobs integer NOT NULL,
  failed_jobs integer NOT NULL,
  failed_job_ids text NOT NULL,
  options text,
  cancelled_at integer,
  created_at integer NOT NULL,
  finished_at integer
);

CREATE TABLE failed_jobs (
  id bigserial PRIMARY KEY,
  uuid varchar(255) NOT NULL UNIQUE,
  connection text NOT NULL,
  queue text NOT NULL,
  payload text NOT NULL,
  exception text NOT NULL,
  failed_at timestamp(0) NOT NULL DEFAULT CURRENT_TIMESTAMP
);
