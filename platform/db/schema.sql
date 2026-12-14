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
  -- Migracija 0001_01_01_000082: TOTP (tajna i recovery kodovi su sifrovani u aplikaciji).
  app_authentication_secret text,
  app_authentication_recovery_codes text,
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
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000091: kljucevi vgradjenih preseta koje je biznis primijenio (filter djelatnosti u imeniku).
  activity_keys text[] NOT NULL DEFAULT '{}'
);
CREATE INDEX organizations_activity_keys_idx ON organizations USING gin (activity_keys);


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
  -- Migracija 0001_01_01_000201: lokacija prima rezervacije stolova (restoran, kafic).
  table_booking_enabled boolean NOT NULL DEFAULT false,
  -- Migracija 0001_01_01_000025 (spec 002 PX-07): rok za otkaz termina u portalu pacijenta.
  patient_cancel_notice_hours smallint NOT NULL DEFAULT 24,
  CONSTRAINT locations_patient_cancel_notice_hours_check CHECK (patient_cancel_notice_hours BETWEEN 0 AND 168),
  -- Migracija 0001_01_01_000041: pravila online rezervacije (minimalna najava, najvise dana unaprijed).
  booking_min_notice_minutes integer NOT NULL DEFAULT 30,
  CONSTRAINT locations_booking_min_notice_minutes_check CHECK (booking_min_notice_minutes BETWEEN 0 AND 10080),
  booking_max_advance_days integer NOT NULL DEFAULT 90,
  CONSTRAINT locations_booking_max_advance_days_check CHECK (booking_max_advance_days BETWEEN 1 AND 730),
  -- Migracija 0001_01_01_000044: limit termina po danu i pravila samostalnog otkaza/pomjeranja.
  max_bookings_per_day smallint,
  CONSTRAINT locations_max_bookings_per_day_check CHECK (max_bookings_per_day IS NULL OR max_bookings_per_day BETWEEN 1 AND 1000),
  patient_self_cancel boolean NOT NULL DEFAULT true,
  patient_self_reschedule boolean NOT NULL DEFAULT true,
  patient_reschedule_notice_hours integer NOT NULL DEFAULT 24,
  CONSTRAINT locations_patient_reschedule_notice_hours_check CHECK (patient_reschedule_notice_hours BETWEEN 0 AND 720),
  patient_max_reschedules smallint NOT NULL DEFAULT 2,
  CONSTRAINT locations_patient_max_reschedules_check CHECK (patient_max_reschedules BETWEEN 0 AND 20),
  -- Migracija 0001_01_01_000042: koliko minuta termin ceka uplatu depozita prije nego se oslobodi (najvise 15, spec 003 T-10).
  deposit_hold_minutes integer NOT NULL DEFAULT 15,
  CONSTRAINT locations_deposit_hold_minutes_check CHECK (deposit_hold_minutes BETWEEN 5 AND 15),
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
  age_groups text[] NOT NULL DEFAULT '{}',
  -- Migracija 0001_01_01_000044: limit termina po danu za pruzaoca na ovoj lokaciji (NULL = bez limita).
  max_bookings_per_day smallint,
  CONSTRAINT provider_engagements_max_bookings_per_day_check CHECK (max_bookings_per_day IS NULL OR max_bookings_per_day BETWEEN 1 AND 1000)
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
  -- Migracija 0001_01_01_000051: zauzece uvezeno iz vanjskog kalendara (npr. Google) postaje odsustvo.
  source text CHECK (source IS NULL OR source IN ('google')),
  external_id text,
  CHECK (lower(slot) < upper(slot))
);
CREATE UNIQUE INDEX provider_absences_external_idx ON provider_absences (provider_id, source, external_id) WHERE source IS NOT NULL;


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
  resource_type text NOT NULL CHECK (resource_type IN ('chair','room','equipment','table')),
  name text NOT NULL,
  capabilities jsonb NOT NULL DEFAULT '[]',
  active boolean NOT NULL DEFAULT true,
  -- Migracija 0001_01_01_000060: stabilan kljuc preseta ("<preset>:<kod>") za idempotentnu primjenu.
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120)
);
CREATE UNIQUE INDEX resources_preset_key_idx ON resources (organization_id, preset_key) WHERE preset_key IS NOT NULL;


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
  -- Migracija 0001_01_01_000046: CRM brojaci i pristanak (odrzavaju ih servisi, vidi Domain/Crm).
  visit_count integer NOT NULL DEFAULT 0 CHECK (visit_count >= 0),
  last_visit_at timestamptz,
  no_show_count integer NOT NULL DEFAULT 0 CHECK (no_show_count >= 0),
  last_no_show_at timestamptz,
  loyalty_points integer NOT NULL DEFAULT 0 CHECK (loyalty_points >= 0),
  marketing_opt_in boolean NOT NULL DEFAULT false,
  marketing_opt_in_at timestamptz,
  online_booking_blocked boolean NOT NULL DEFAULT false,
  booking_block_reason text,
  birthday_greeted_year smallint,
  UNIQUE (organization_id, patient_identity_id)
);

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
  aftercare_instructions text,
  -- Migracija 0001_01_01_000044: limit po danu i prepisana pravila najave/horizonta za uslugu (NULL = pravilo lokacije).
  max_bookings_per_day smallint,
  CONSTRAINT services_max_bookings_per_day_check CHECK (max_bookings_per_day IS NULL OR max_bookings_per_day BETWEEN 1 AND 1000),
  min_notice_minutes integer,
  CONSTRAINT services_min_notice_minutes_check CHECK (min_notice_minutes IS NULL OR min_notice_minutes BETWEEN 0 AND 10080),
  max_advance_days integer,
  CONSTRAINT services_max_advance_days_check CHECK (max_advance_days IS NULL OR max_advance_days BETWEEN 1 AND 730),
  -- Migracija 0001_01_01_000050: video-sastanak online usluge (salje se u potvrdi termina).
  online_meeting_provider text CHECK (online_meeting_provider IS NULL OR online_meeting_provider IN ('zoom', 'meet', 'jitsi', 'teams', 'other')),
  online_meeting_url text CHECK (online_meeting_url IS NULL OR (online_meeting_url ~ '^https://' AND char_length(online_meeting_url) <= 500)),
  CONSTRAINT services_online_meeting_consistency_check CHECK (online_meeting_url IS NULL OR online_meeting_provider IS NOT NULL),
  -- Migracija 0001_01_01_000042: depozit pri online rezervaciji (fiksni iznos ili posto cijene).
  deposit_type text NOT NULL DEFAULT 'none',
  CONSTRAINT services_deposit_type_check CHECK (deposit_type IN ('none', 'fixed', 'percent')),
  deposit_value numeric(10,2) NOT NULL DEFAULT 0,
  CONSTRAINT services_deposit_value_check CHECK (
    (deposit_type = 'none' AND deposit_value = 0)
    OR (deposit_type = 'fixed' AND deposit_value > 0)
    OR (deposit_type = 'percent' AND deposit_value > 0 AND deposit_value <= 100)
  ),
  -- Migracija 0001_01_01_000060: stabilan kljuc preseta ("<preset>:<kod>") za idempotentnu primjenu.
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
  -- Migracija 0001_01_01_000092: boja usluge u kalendaru (#RRGGBB, opciono).
  color varchar(7) CHECK (color IS NULL OR color ~ '^#[0-9a-fA-F]{6}$'),
  -- Migracija 0001_01_01_000093 (ADR T-0001, korak 2): koliko RAZLICITIH primarnih resursa (chair) usluga zauzima odjednom.
  resource_quantity smallint NOT NULL DEFAULT 1 CHECK (resource_quantity BETWEEN 1 AND 10),
  -- Migracija 0001_01_01_000097 (ADR T-0001 korak 4): najveci broj polaznika grupnog termina (NULL = individualna usluga).
  group_capacity smallint CHECK (group_capacity IS NULL OR group_capacity BETWEEN 2 AND 200)
);
CREATE UNIQUE INDEX services_preset_key_idx ON services (organization_id, preset_key) WHERE preset_key IS NOT NULL;

-- Migracija 0001_01_01_000095 (ADR T-0001 korak 1): varijante usluge sa vlastitim trajanjem i opcionom cijenom.
CREATE TABLE service_variants (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  service_id uuid NOT NULL REFERENCES services(id) ON DELETE CASCADE,
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 120),
  duration_min integer NOT NULL CHECK (duration_min > 0 AND duration_min <= 1440),
  price_amount numeric(10,2) CHECK (price_amount IS NULL OR price_amount >= 0),
  position smallint NOT NULL DEFAULT 0,
  active boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX service_variants_service_idx ON service_variants (service_id, position);

-- Migracija 0001_01_01_000096 (ADR T-0001 korak 3): faze usluge; osoblje je zauzeto samo u aktivnim fazama, resursi cijelo vrijeme.
CREATE TABLE service_phases (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  service_id uuid NOT NULL REFERENCES services(id) ON DELETE CASCADE,
  position smallint NOT NULL CHECK (position >= 0),
  kind text NOT NULL CHECK (kind IN ('active', 'passive')),
  duration_min integer NOT NULL CHECK (duration_min > 0 AND duration_min <= 1440),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (service_id, position)
);


-- Migracija 0001_01_01_000045: kratki linkovi i QR kodovi za online zakazivanje (po lokaciji i usluzi) sa UTM
-- oznakama. Pored tenant_isolation politike, `code_lookup` (SELECT) dozvoljava anonimnom posjetiocu da
-- procita samo red ciji kod vec poznaje (sesijski parametar termini.booking_link_code).
CREATE TABLE booking_links (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id) ON DELETE CASCADE,
  service_id uuid REFERENCES services(id) ON DELETE CASCADE,
  code text NOT NULL UNIQUE CHECK (code ~ '^[a-z0-9]{6,12}$'),
  label text NOT NULL,
  utm_source text CHECK (utm_source IS NULL OR utm_source ~ '^[A-Za-z0-9_.+ -]{1,100}$'),
  utm_medium text CHECK (utm_medium IS NULL OR utm_medium ~ '^[A-Za-z0-9_.+ -]{1,100}$'),
  utm_campaign text CHECK (utm_campaign IS NULL OR utm_campaign ~ '^[A-Za-z0-9_.+ -]{1,100}$'),
  active boolean NOT NULL DEFAULT true,
  click_count integer NOT NULL DEFAULT 0 CHECK (click_count >= 0),
  last_clicked_at timestamptz,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX booking_links_org_idx ON booking_links (organization_id, location_id, created_at);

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
  -- Migracija 0001_01_01_000044: koliko je puta klijent sam pomjerio termin (limit lokacije).
  reschedule_count smallint NOT NULL DEFAULT 0,
  -- Migracija 0001_01_01_000045: odakle je termin stigao (kratki link i UTM kopija u trenutku rezervacije).
  booking_link_id uuid REFERENCES booking_links(id) ON DELETE SET NULL,
  utm jsonb,
  -- Migracija 0001_01_01_000072: paket iz kojeg je termin rezervisan (NULL = placa se redovno).
  -- FK se dodaje nakon CREATE TABLE client_packages (sekcija 09): tabela se kreira kasnije.
  client_package_id uuid,
  -- Migracija 0001_01_01_000095: izabrana varijanta usluge (ADR T-0001 korak 1).
  service_variant_id uuid REFERENCES service_variants(id) ON DELETE SET NULL,
  -- Migracija 0001_01_01_000303: serija ponavljajucih termina (NULL = pojedinacan termin); izuzetak = otkazan pojedinacno.
  series_id uuid,
  series_exception boolean NOT NULL DEFAULT false,
  CHECK (lower(slot) < upper(slot))
);
CREATE INDEX appointments_limit_count_idx ON appointments (location_id, (lower(slot))) WHERE status <> 'cancelled';
CREATE INDEX appointments_booking_link_idx ON appointments (booking_link_id) WHERE booking_link_id IS NOT NULL;
CREATE INDEX appointments_client_package_idx ON appointments (client_package_id) WHERE client_package_id IS NOT NULL;

-- Migracija 0001_01_01_000097 (ADR T-0001 korak 4): polaznici grupnog termina; termin-sesija je jedan red u appointments.
CREATE TABLE appointment_attendees (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  appointment_id uuid NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  status text NOT NULL DEFAULT 'booked' CHECK (status IN ('booked', 'pending_deposit', 'cancelled', 'attended', 'no_show')),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX appointment_attendees_active_idx ON appointment_attendees (appointment_id, patient_identity_id) WHERE status <> 'cancelled';
CREATE INDEX appointment_attendees_patient_idx ON appointment_attendees (patient_identity_id);


-- Migracije 0001_01_01_000201 i 000202 (spec 006): rezervacija stolova za restorane. Stolovi su i redovi u `resources`
-- (resource_type = 'table'), pa dvostruku dodjelu brani EXCLUDE na appointment_resources.
CREATE TABLE table_settings (
  location_id uuid PRIMARY KEY REFERENCES locations(id) ON DELETE CASCADE,
  organization_id uuid NOT NULL REFERENCES organizations(id),
  slot_interval_min smallint NOT NULL DEFAULT 15 CHECK (slot_interval_min BETWEEN 5 AND 120),
  buffer_min smallint NOT NULL DEFAULT 10 CHECK (buffer_min BETWEEN 0 AND 120),
  default_dwell_min smallint NOT NULL DEFAULT 90 CHECK (default_dwell_min BETWEEN 15 AND 480),
  max_party_size smallint NOT NULL DEFAULT 10 CHECK (max_party_size BETWEEN 1 AND 100),
  min_notice_minutes integer NOT NULL DEFAULT 60 CHECK (min_notice_minutes >= 0),
  max_advance_days smallint NOT NULL DEFAULT 60 CHECK (max_advance_days BETWEEN 1 AND 365),
  combine_tables boolean NOT NULL DEFAULT true,
  max_combined_tables smallint NOT NULL DEFAULT 3 CHECK (max_combined_tables BETWEEN 2 AND 6),
  overbooking_enabled boolean NOT NULL DEFAULT false,
  overbooking_percent smallint NOT NULL DEFAULT 10 CHECK (overbooking_percent BETWEEN 0 AND 50),
  auto_confirm boolean NOT NULL DEFAULT true,
  waitlist_enabled boolean NOT NULL DEFAULT true,
  deposit_enabled boolean NOT NULL DEFAULT false,
  deposit_per_person numeric(10,2) CHECK (deposit_per_person IS NULL OR deposit_per_person > 0),
  deposit_min_party smallint NOT NULL DEFAULT 6 CHECK (deposit_min_party BETWEEN 2 AND 100),
  no_show_grace_minutes smallint NOT NULL DEFAULT 15 CHECK (no_show_grace_minutes BETWEEN 0 AND 120),
  guest_matching_enabled boolean NOT NULL DEFAULT false,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE dining_areas (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 60),
  position smallint NOT NULL DEFAULT 0,
  active boolean NOT NULL DEFAULT true,
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX dining_areas_preset_key_idx ON dining_areas (organization_id, preset_key) WHERE preset_key IS NOT NULL;
CREATE INDEX dining_areas_location_idx ON dining_areas (location_id, position);
CREATE TABLE dining_tables (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  area_id uuid NOT NULL REFERENCES dining_areas(id),
  resource_id uuid NOT NULL UNIQUE REFERENCES resources(id),
  label text NOT NULL CHECK (char_length(label) BETWEEN 1 AND 30),
  capacity_min smallint NOT NULL DEFAULT 1 CHECK (capacity_min BETWEEN 1 AND 100),
  capacity_max smallint NOT NULL CHECK (capacity_max BETWEEN 1 AND 100),
  combinable boolean NOT NULL DEFAULT true,
  active boolean NOT NULL DEFAULT true,
  position smallint NOT NULL DEFAULT 0,
  grid_x smallint CHECK (grid_x IS NULL OR grid_x BETWEEN 0 AND 100),
  grid_y smallint CHECK (grid_y IS NULL OR grid_y BETWEEN 0 AND 100),
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (capacity_min <= capacity_max),
  UNIQUE (location_id, label)
);
CREATE UNIQUE INDEX dining_tables_preset_key_idx ON dining_tables (organization_id, preset_key) WHERE preset_key IS NOT NULL;
CREATE INDEX dining_tables_area_idx ON dining_tables (area_id);
CREATE TABLE table_adjacencies (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  table_id uuid NOT NULL REFERENCES dining_tables(id) ON DELETE CASCADE,
  adjacent_table_id uuid NOT NULL REFERENCES dining_tables(id) ON DELETE CASCADE,
  UNIQUE (table_id, adjacent_table_id),
  CHECK (table_id < adjacent_table_id)
);
CREATE INDEX table_adjacencies_adjacent_idx ON table_adjacencies (adjacent_table_id);
CREATE TABLE table_shifts (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  weekday smallint NOT NULL CHECK (weekday BETWEEN 1 AND 7),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 60),
  starts_at time NOT NULL,
  last_seating_at time NOT NULL,
  ends_at time NOT NULL,
  max_covers smallint CHECK (max_covers IS NULL OR max_covers > 0),
  active boolean NOT NULL DEFAULT true,
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (
    (starts_at <= ends_at AND starts_at <= last_seating_at AND last_seating_at <= ends_at)
    OR (ends_at < starts_at AND (last_seating_at >= starts_at OR last_seating_at <= ends_at))
  )
);
CREATE UNIQUE INDEX table_shifts_preset_key_idx ON table_shifts (organization_id, preset_key) WHERE preset_key IS NOT NULL;
CREATE INDEX table_shifts_location_idx ON table_shifts (location_id, weekday, starts_at);
CREATE TABLE table_dwell_rules (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  party_min smallint NOT NULL CHECK (party_min BETWEEN 1 AND 100),
  party_max smallint NOT NULL CHECK (party_max BETWEEN 1 AND 100),
  duration_min smallint NOT NULL CHECK (duration_min BETWEEN 15 AND 480),
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (party_min <= party_max),
  EXCLUDE USING gist (location_id WITH =, int4range(party_min::int, party_max::int, '[]') WITH &&)
);
CREATE UNIQUE INDEX table_dwell_rules_preset_key_idx ON table_dwell_rules (organization_id, preset_key) WHERE preset_key IS NOT NULL;
CREATE TABLE table_reservations (
  appointment_id uuid PRIMARY KEY REFERENCES appointments(id) ON DELETE CASCADE,
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  shift_id uuid REFERENCES table_shifts(id) ON DELETE SET NULL,
  party_size smallint NOT NULL CHECK (party_size BETWEEN 1 AND 100),
  channel text NOT NULL DEFAULT 'online' CHECK (channel IN ('online', 'staff', 'walk_in')),
  occasion text CHECK (occasion IS NULL OR occasion IN ('birthday', 'anniversary', 'business', 'date', 'other')),
  notes_enc bytea,
  guest_email_enc bytea,
  language text NOT NULL DEFAULT 'sr' CHECK (language IN ('bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en')),
  overbooked boolean NOT NULL DEFAULT false,
  arrived_at timestamptz,
  seated_at timestamptz,
  finished_at timestamptz,
  confirmation_sent_at timestamptz,
  reminder_sent_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX table_reservations_location_idx ON table_reservations (location_id, created_at);
CREATE INDEX table_reservations_shift_idx ON table_reservations (shift_id) WHERE shift_id IS NOT NULL;
CREATE TABLE table_waitlist_entries (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  party_size smallint NOT NULL CHECK (party_size BETWEEN 1 AND 100),
  desired_date date NOT NULL,
  from_time time NOT NULL,
  to_time time NOT NULL,
  status text NOT NULL DEFAULT 'waiting' CHECK (status IN ('waiting', 'notified', 'booked', 'cancelled', 'expired')),
  guest_email_enc bytea,
  language text NOT NULL DEFAULT 'sr' CHECK (language IN ('bs', 'sr', 'sr-Cyrl', 'hr', 'sl', 'mk', 'en')),
  notified_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (from_time <= to_time)
);
CREATE INDEX table_waitlist_lookup_idx ON table_waitlist_entries (location_id, desired_date, status);
CREATE UNIQUE INDEX table_waitlist_active_idx ON table_waitlist_entries (location_id, patient_identity_id, desired_date, party_size) WHERE status IN ('waiting', 'notified');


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
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000047: automatska ponuda oslobodjenog termina (slot, osoblje, rok, da li je poruka dostavljena).
  offered_slot tstzrange,
  offered_provider_id uuid REFERENCES providers(id),
  offered_at timestamptz,
  offer_expires_at timestamptz,
  offer_notified boolean NOT NULL DEFAULT false,
  declined_offers jsonb NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(declined_offers) = 'array')
);
CREATE INDEX waitlist_entries_offer_expiry_idx ON waitlist_entries (offer_expires_at) WHERE status = 'offered';


-- Migracija 0001_01_01_000046: CRM klijenata. Sve je vlasnistvo biznisa (RLS); biljeske su sifrovane;
-- loyalty_ledger je dnevnik samo za dopisivanje (stanje je zbir, kesirano u organization_patient_records).
CREATE TABLE crm_settings (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL UNIQUE REFERENCES organizations(id),
  loyalty_enabled boolean NOT NULL DEFAULT false,
  loyalty_points_per_visit integer NOT NULL DEFAULT 10 CHECK (loyalty_points_per_visit BETWEEN 0 AND 10000),
  loyalty_redeem_threshold integer NOT NULL DEFAULT 100 CHECK (loyalty_redeem_threshold BETWEEN 1 AND 1000000),
  birthday_greeting_enabled boolean NOT NULL DEFAULT false,
  birthday_bonus_points integer NOT NULL DEFAULT 0 CHECK (birthday_bonus_points BETWEEN 0 AND 10000),
  no_show_block_threshold smallint CHECK (no_show_block_threshold IS NULL OR no_show_block_threshold BETWEEN 1 AND 50),
  no_show_window_days smallint NOT NULL DEFAULT 180 CHECK (no_show_window_days BETWEEN 1 AND 1095),
  -- Migracija 0001_01_01_000098 (C02): predlozeni nacin potvrde za NOVE usluge; usluga i dalje ima svoj booking_mode.
  default_booking_mode text NOT NULL DEFAULT 'direct' CHECK (default_booking_mode IN ('direct', 'indirect')),
  updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE client_tags (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 40),
  color text NOT NULL DEFAULT 'gray' CHECK (color IN ('gray', 'primary', 'success', 'warning', 'danger', 'info')),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, name),
  -- Migracija 0001_01_01_000060: stabilan kljuc preseta ("<preset>:<kod>") za idempotentnu primjenu.
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120)
);
CREATE UNIQUE INDEX client_tags_preset_key_idx ON client_tags (organization_id, preset_key) WHERE preset_key IS NOT NULL;

CREATE TABLE client_tag_assignments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  tag_id uuid NOT NULL REFERENCES client_tags(id) ON DELETE CASCADE,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, patient_identity_id, tag_id)
);
CREATE INDEX client_tag_assignments_client_idx ON client_tag_assignments (organization_id, patient_identity_id);

CREATE TABLE client_notes (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  appointment_id uuid REFERENCES appointments(id) ON DELETE SET NULL,
  author_user_id uuid REFERENCES users(id),
  body_enc bytea NOT NULL,
  pinned boolean NOT NULL DEFAULT false,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX client_notes_client_idx ON client_notes (organization_id, patient_identity_id, created_at);

CREATE TABLE loyalty_ledger (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  appointment_id uuid REFERENCES appointments(id) ON DELETE SET NULL,
  points integer NOT NULL CHECK (points <> 0),
  reason text NOT NULL CHECK (reason IN ('visit', 'birthday', 'manual', 'redeem')),
  note text,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX loyalty_ledger_client_idx ON loyalty_ledger (organization_id, patient_identity_id, created_at);
CREATE UNIQUE INDEX loyalty_ledger_visit_once ON loyalty_ledger (appointment_id) WHERE reason = 'visit';

CREATE FUNCTION loyalty_ledger_append_only() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'loyalty_ledger je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER loyalty_ledger_append_only BEFORE UPDATE OR DELETE ON loyalty_ledger FOR EACH ROW EXECUTE FUNCTION loyalty_ledger_append_only();

CREATE TABLE client_segments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 80),
  rules jsonb NOT NULL DEFAULT '{}' CHECK (jsonb_typeof(rules) = 'object'),
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX client_segments_org_idx ON client_segments (organization_id, name);


-- Migracija 0001_01_01_000051: kalendar osoblja u Google/Apple/Outlook. ICS feed iza tajnog opozivog tokena
-- (token_lookup SELECT politika za anonimni kalendarski klijent), veze sa vanjskim kalendarom (OAuth tokeni
-- sifrovani) i veze termin <-> vanjski dogadjaj.
CREATE TABLE calendar_feed_tokens (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  provider_id uuid NOT NULL REFERENCES providers(id),
  token_hash text NOT NULL UNIQUE CHECK (token_hash ~ '^[0-9a-f]{64}$'),
  label text NOT NULL CHECK (char_length(label) BETWEEN 1 AND 80),
  created_by_user_id uuid REFERENCES users(id),
  last_used_at timestamptz,
  revoked_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX calendar_feed_tokens_org_idx ON calendar_feed_tokens (organization_id, provider_id);

CREATE TABLE calendar_connections (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  provider_id uuid NOT NULL REFERENCES providers(id),
  kind text NOT NULL CHECK (kind IN ('google')),
  external_calendar_id text NOT NULL DEFAULT 'primary',
  access_token_enc bytea,
  refresh_token_enc bytea,
  token_expires_at timestamptz,
  push_enabled boolean NOT NULL DEFAULT true,
  pull_enabled boolean NOT NULL DEFAULT true,
  status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'error', 'disconnected')),
  last_synced_at timestamptz,
  last_error text,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, provider_id, kind)
);

CREATE TABLE calendar_event_links (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  connection_id uuid NOT NULL REFERENCES calendar_connections(id) ON DELETE CASCADE,
  appointment_id uuid NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
  external_event_id text NOT NULL,
  synced_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (connection_id, appointment_id)
);

-- Migracija 0001_01_01_000052: prepiska klijent <-> biznis uz termin, sabloni poruka i masovne obavijesti
-- segmentu (samo klijentima sa pristankom za marketing). Tekst poruka je sifrovan; kroz SMS/OTT ide samo
-- obavijest sa potpisanim linkom.
CREATE TABLE message_templates (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 80),
  body text NOT NULL CHECK (char_length(body) BETWEEN 1 AND 1000),
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, name),
  -- Migracija 0001_01_01_000060: stabilan kljuc preseta ("<preset>:<kod>") za idempotentnu primjenu.
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120)
);
CREATE UNIQUE INDEX message_templates_preset_key_idx ON message_templates (organization_id, preset_key) WHERE preset_key IS NOT NULL;

CREATE TABLE message_threads (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  appointment_id uuid REFERENCES appointments(id) ON DELETE SET NULL,
  subject text CHECK (subject IS NULL OR char_length(subject) <= 120),
  status text NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
  last_message_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX message_threads_org_idx ON message_threads (organization_id, status, last_message_at);
CREATE UNIQUE INDEX message_threads_appointment_idx ON message_threads (appointment_id) WHERE appointment_id IS NOT NULL;

CREATE TABLE messages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  thread_id uuid NOT NULL REFERENCES message_threads(id) ON DELETE CASCADE,
  direction text NOT NULL CHECK (direction IN ('out', 'in')),
  body_enc bytea NOT NULL,
  author_user_id uuid REFERENCES users(id),
  notified boolean NOT NULL DEFAULT false,
  read_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX messages_thread_idx ON messages (thread_id, created_at);

CREATE TABLE bulk_messages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  segment_id uuid REFERENCES client_segments(id) ON DELETE SET NULL,
  body text NOT NULL CHECK (char_length(body) BETWEEN 1 AND 1000),
  status text NOT NULL DEFAULT 'queued' CHECK (status IN ('queued', 'sending', 'done')),
  recipients integer NOT NULL DEFAULT 0 CHECK (recipients >= 0),
  sent integer NOT NULL DEFAULT 0 CHECK (sent >= 0),
  failed integer NOT NULL DEFAULT 0 CHECK (failed >= 0),
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  completed_at timestamptz
);
CREATE INDEX bulk_messages_org_idx ON bulk_messages (organization_id, created_at);

-- Migracija 0001_01_01_000060: konfigurabilni presetovi djelatnosti (spec 005). preset_flags je globalni
-- platformski prekidac (nije tenant tabela); ostale tri su pod RLS-om.
CREATE TABLE preset_flags (
  preset_key text PRIMARY KEY CHECK (preset_key ~ '^[a-z][a-z0-9_]{1,39}$'),
  enabled boolean NOT NULL DEFAULT true,
  updated_by_user_id uuid REFERENCES users(id),
  updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE custom_presets (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  preset_key text NOT NULL CHECK (preset_key ~ '^custom_[a-z0-9_]{1,32}$'),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 80),
  definition jsonb NOT NULL,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, preset_key)
);

CREATE TABLE preset_applications (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  preset_key text NOT NULL,
  sections jsonb NOT NULL DEFAULT '[]',
  groups jsonb NOT NULL DEFAULT '[]',
  summary jsonb NOT NULL DEFAULT '{}',
  applied_by_user_id uuid REFERENCES users(id),
  applied_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX preset_applications_org_idx ON preset_applications (organization_id, preset_key, applied_at);

CREATE TABLE preset_forms (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  preset_key text NOT NULL,
  form_key text NOT NULL CHECK (form_key ~ '^[a-z][a-z0-9_]{1,39}$'),
  definition jsonb NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, preset_key, form_key)
);

-- Migracija 0001_01_01_000071: predlosci poklon bonova (spec 005 O05).
CREATE TABLE voucher_templates (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120),
  name text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 120),
  amount numeric(10,2) NOT NULL CHECK (amount > 0),
  currency char(3) NOT NULL DEFAULT 'BAM',
  validity_days integer CHECK (validity_days IS NULL OR validity_days BETWEEN 1 AND 3650),
  active boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX voucher_templates_preset_key_idx ON voucher_templates (organization_id, preset_key) WHERE preset_key IS NOT NULL;

-- Migracija 0001_01_01_000073 (spec 004 X15): saglasnosti uz samoprijavu, verzionisane i opozive.
CREATE TABLE intake_consents (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_intake_id uuid NOT NULL REFERENCES patient_intakes(id),
  patient_identity_id uuid REFERENCES patient_identities(id),
  scope text NOT NULL CHECK (scope ~ '^[a-z][a-z0-9_]{1,39}$'),
  consent_version text NOT NULL CHECK (char_length(consent_version) BETWEEN 1 AND 40),
  text_sha256 char(64) NOT NULL,
  locale varchar(8) NOT NULL,
  granted_at timestamptz NOT NULL DEFAULT now(),
  revoked_at timestamptz,
  revoked_reason text CHECK (revoked_reason IS NULL OR char_length(revoked_reason) <= 300),
  revoked_by_user_id uuid REFERENCES users(id),
  UNIQUE (patient_intake_id, scope)
);
CREATE INDEX intake_consents_org_idx ON intake_consents (organization_id, scope, granted_at);

-- Migracija 0001_01_01_000074 (spec 004 X14): provizije osoblja po usluzi i/ili osoblju.
CREATE TABLE commission_rules (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  provider_id uuid REFERENCES providers(id),
  service_id uuid REFERENCES services(id),
  type text NOT NULL CHECK (type IN ('percent', 'fixed')),
  value numeric(10,2) NOT NULL CHECK (value >= 0),
  active boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (type <> 'percent' OR value <= 100)
);
CREATE UNIQUE INDEX commission_rules_scope_idx ON commission_rules (organization_id, COALESCE(provider_id, '00000000-0000-0000-0000-000000000000'::uuid), COALESCE(service_id, '00000000-0000-0000-0000-000000000000'::uuid)) WHERE active;

-- Migracija 0001_01_01_000075 (spec 004 X21): uredjaji osoblja za push; vezano za korisnika, nije tenant tabela.
CREATE TABLE staff_devices (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id uuid NOT NULL REFERENCES users(id),
  platform text NOT NULL CHECK (platform IN ('android', 'ios')),
  token_hash char(64) NOT NULL,
  token_enc text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now(),
  last_seen_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (user_id, token_hash)
);

-- Migracija 0001_01_01_000080: zahtjev za brisanje naloga (grace period); globalna tabela, nije tenant.
CREATE TABLE account_deletion_requests (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  user_id uuid NOT NULL REFERENCES users(id),
  kind text NOT NULL CHECK (kind IN ('client', 'staff', 'owner')),
  source text NOT NULL CHECK (source IN ('public_page', 'portal', 'panel', 'mobile_app')),
  status text NOT NULL DEFAULT 'awaiting_confirmation'
    CHECK (status IN ('awaiting_confirmation', 'scheduled', 'cancelled', 'completed', 'blocked')),
  email_hash char(64),
  blocked_reason text,
  requested_at timestamptz NOT NULL DEFAULT now(),
  confirmed_at timestamptz,
  scheduled_for timestamptz,
  cancelled_at timestamptz,
  completed_at timestamptz
);
CREATE UNIQUE INDEX account_deletion_requests_open_idx ON account_deletion_requests (user_id) WHERE status IN ('awaiting_confirmation', 'scheduled');
CREATE INDEX account_deletion_requests_due_idx ON account_deletion_requests (scheduled_for) WHERE status = 'scheduled';

-- Migracija 0001_01_01_000081: marketinski pristanak po biznisu i namjeni (RLS, vidi sekciju 13).
CREATE TABLE marketing_consents (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  purpose text NOT NULL CHECK (purpose IN ('birthday_greeting', 'recall')),
  source text NOT NULL CHECK (source IN ('patient_portal', 'in_practice', 'legacy_import', 'online_booking')),
  notice_version text NOT NULL,
  recorded_by_user_id uuid REFERENCES users(id),
  granted_at timestamptz NOT NULL DEFAULT now(),
  revoked_at timestamptz,
  revoked_by_user_id uuid REFERENCES users(id)
);
CREATE UNIQUE INDEX marketing_consents_active_idx ON marketing_consents (organization_id, patient_identity_id, purpose) WHERE revoked_at IS NULL;

-- Migracija 0001_01_01_000083: API kljucevi po biznisu (samo SHA-256 tajne; RLS u sekciji 13).
CREATE TABLE api_keys (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  name text NOT NULL,
  prefix text NOT NULL,
  key_hash text NOT NULL,
  scopes jsonb NOT NULL DEFAULT '[]',
  rate_limit_per_minute integer NOT NULL DEFAULT 60 CHECK (rate_limit_per_minute BETWEEN 1 AND 600),
  expires_at timestamptz NOT NULL,
  last_used_at timestamptz,
  revoked_at timestamptz,
  created_by_user_id uuid REFERENCES users(id),
  rotated_from_id uuid REFERENCES api_keys(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX api_keys_org_idx ON api_keys (organization_id, revoked_at);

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
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000049: javni odgovor biznisa i prijava recenzije platformi na provjeru.
  business_reply text CHECK (business_reply IS NULL OR char_length(business_reply) BETWEEN 1 AND 1000),
  business_reply_at timestamptz,
  flagged_at timestamptz,
  flag_reason text CHECK (flag_reason IS NULL OR char_length(flag_reason) BETWEEN 1 AND 500)
);
CREATE INDEX reviews_flagged_idx ON reviews (flagged_at) WHERE flagged_at IS NOT NULL;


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
  -- Migracija 0001_01_01_000043: 'voucher' i 'package' (iskoristenje poklon bona / termina iz paketa).
  method text NOT NULL CHECK (method IN ('card','cash','bank_transfer','insurance','wallet','voucher','package')),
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

-- Migracija 0001_01_01_000042 (spec 003 T-10): depozit pri online rezervaciji. Jedan depozit po
-- terminu; uplata ide na sopstveni racun (invoice_id), a kad se izda racun za zavrseni termin
-- prebacuje se na njega (applied_invoice_id). pending -> paid -> applied | refund_pending ->
-- refunded | forfeited; pending -> expired.
CREATE TABLE appointment_deposits (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  appointment_id uuid NOT NULL REFERENCES appointments(id),
  attendee_id uuid REFERENCES appointment_attendees(id),
  invoice_id uuid NOT NULL REFERENCES invoices(id),
  payment_id uuid REFERENCES payments(id),
  applied_invoice_id uuid REFERENCES invoices(id),
  amount numeric(10,2) NOT NULL CHECK (amount > 0),
  currency char(3) NOT NULL DEFAULT 'BAM',
  status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'paid', 'applied', 'refund_pending', 'refunded', 'forfeited', 'expired')),
  resolution text,
  expires_at timestamptz NOT NULL,
  paid_at timestamptz,
  resolved_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX appointment_deposits_org_status_idx ON appointment_deposits (organization_id, status, expires_at);
CREATE INDEX appointment_deposits_invoice_idx ON appointment_deposits (invoice_id);
CREATE UNIQUE INDEX appointment_deposits_appointment_idx ON appointment_deposits (appointment_id) WHERE attendee_id IS NULL;
CREATE UNIQUE INDEX appointment_deposits_attendee_idx ON appointment_deposits (attendee_id) WHERE attendee_id IS NOT NULL;

-- Migracija 0001_01_01_000043 (spec 003 T-09): paketi termina i poklon bonovi. package_redemptions i
-- voucher_transactions su dnevnici samo za dopisivanje (trigger odbija UPDATE i DELETE).
CREATE TABLE service_packages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  service_id uuid REFERENCES services(id),
  name text NOT NULL,
  sessions integer NOT NULL CHECK (sessions BETWEEN 2 AND 100),
  price numeric(10,2) NOT NULL CHECK (price > 0),
  currency char(3) NOT NULL DEFAULT 'BAM',
  validity_days integer CHECK (validity_days IS NULL OR validity_days BETWEEN 1 AND 3650),
  active boolean NOT NULL DEFAULT true,
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000060: stabilan kljuc preseta ("<preset>:<kod>") za idempotentnu primjenu.
  preset_key text CHECK (preset_key IS NULL OR char_length(preset_key) <= 120)
);
CREATE UNIQUE INDEX service_packages_preset_key_idx ON service_packages (organization_id, preset_key) WHERE preset_key IS NOT NULL;
CREATE INDEX service_packages_org_idx ON service_packages (organization_id, active, name);

CREATE TABLE client_packages (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  service_package_id uuid NOT NULL REFERENCES service_packages(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  service_id uuid REFERENCES services(id),
  name text NOT NULL,
  sessions_total integer NOT NULL CHECK (sessions_total > 0),
  sessions_remaining integer NOT NULL,
  session_value numeric(10,2) NOT NULL CHECK (session_value > 0),
  currency char(3) NOT NULL DEFAULT 'BAM',
  status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'exhausted', 'expired', 'cancelled')),
  expires_at timestamptz,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (sessions_remaining BETWEEN 0 AND sessions_total)
);
CREATE INDEX client_packages_client_idx ON client_packages (organization_id, patient_identity_id, status);
ALTER TABLE appointments ADD FOREIGN KEY (client_package_id) REFERENCES client_packages(id);

CREATE TABLE package_redemptions (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  client_package_id uuid NOT NULL REFERENCES client_packages(id),
  type text NOT NULL CHECK (type IN ('sale', 'redeem', 'restore', 'expire', 'cancel', 'reserve', 'release', 'settle')),
  -- Migracija 0001_01_01_000072: reserve/release/settle vezuju zapis za termin; settle ima 0 termina.
  sessions integer NOT NULL CHECK (sessions <> 0 OR type = 'settle'),
  appointment_id uuid REFERENCES appointments(id),
  balance_after integer NOT NULL CHECK (balance_after >= 0),
  invoice_id uuid REFERENCES invoices(id),
  payment_id uuid REFERENCES payments(id),
  note text,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX package_redemptions_package_idx ON package_redemptions (client_package_id, created_at);

CREATE TABLE vouchers (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  code text NOT NULL,
  initial_amount numeric(10,2) NOT NULL CHECK (initial_amount > 0),
  balance numeric(10,2) NOT NULL CHECK (balance >= 0),
  currency char(3) NOT NULL DEFAULT 'BAM',
  status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'redeemed', 'expired', 'cancelled')),
  expires_at timestamptz,
  recipient_name text,
  buyer_patient_identity_id uuid REFERENCES patient_identities(id),
  note text,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, code),
  CHECK (balance <= initial_amount)
);
CREATE INDEX vouchers_org_status_idx ON vouchers (organization_id, status, expires_at);

CREATE TABLE voucher_transactions (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  voucher_id uuid NOT NULL REFERENCES vouchers(id),
  type text NOT NULL CHECK (type IN ('issue', 'redeem', 'expire', 'cancel')),
  amount numeric(10,2) NOT NULL CHECK (amount <> 0),
  balance_after numeric(10,2) NOT NULL CHECK (balance_after >= 0),
  invoice_id uuid REFERENCES invoices(id),
  payment_id uuid REFERENCES payments(id),
  note text,
  created_by_user_id uuid REFERENCES users(id),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX voucher_transactions_voucher_idx ON voucher_transactions (voucher_id, created_at);

CREATE FUNCTION package_redemptions_append_only() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'package_redemptions je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER package_redemptions_append_only BEFORE UPDATE OR DELETE ON package_redemptions FOR EACH ROW EXECUTE FUNCTION package_redemptions_append_only();

CREATE FUNCTION voucher_transactions_append_only() RETURNS trigger AS $$
BEGIN
  RAISE EXCEPTION 'voucher_transactions je dnevnik: izmjena i brisanje nisu dozvoljeni, koristite korekciju';
END;
$$ LANGUAGE plpgsql;
CREATE TRIGGER voucher_transactions_append_only BEFORE UPDATE OR DELETE ON voucher_transactions FOR EACH ROW EXECUTE FUNCTION voucher_transactions_append_only();


CREATE TABLE subscriptions (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  plan_code text NOT NULL,
  status text NOT NULL DEFAULT 'trialing'
    CHECK (status IN ('trialing','active','past_due','cancelled')),
  seats integer NOT NULL DEFAULT 1,
  current_period tstzrange,
  created_at timestamptz NOT NULL DEFAULT now(),
  -- Migracija 0001_01_01_000076: veza sa pretplatom kod provajdera naplate.
  provider text,
  provider_reference text,
  CHECK (current_period IS NULL OR lower(current_period) < upper(current_period))
);
CREATE UNIQUE INDEX subscriptions_provider_ref_idx ON subscriptions (provider, provider_reference) WHERE provider_reference IS NOT NULL;

-- Migracija 0001_01_01_000076 (spec 004 X23): obradjeni webhookovi naplate pretplate (idempotentnost).
CREATE TABLE subscription_events (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  subscription_id uuid REFERENCES subscriptions(id),
  provider text NOT NULL,
  provider_event_id text NOT NULL,
  type text NOT NULL,
  outcome text NOT NULL,
  received_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (provider, provider_event_id)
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
CREATE INDEX idx_services_org ON services(organization_id);
CREATE INDEX idx_waitlist_org ON waitlist_entries(organization_id, status);
CREATE INDEX idx_documents_org ON documents(organization_id);
CREATE INDEX idx_document_links_org ON document_links(organization_id);
CREATE INDEX idx_notification_log_org ON notification_log(organization_id);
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

-- Kontrakt: aplikacija mora izvršiti `SET LOCAL termini.organization_id = '<uuid>'` na početku
-- SVAKE tenant transakcije (Laravel middleware, prije bilo kog upita nad tabelama ispod). Laravel
-- global scope nad organization_id je pomoć za ergonomiju upita, NIJE zamjena za RLS — global
-- scope se lako zaobiđe (raw query, zaboravljen scope, drugi kontekst), RLS ne.
--
-- Politika je default-deny: ako `termini.organization_id` nije postavljen, current_setting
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
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE invoice_installments ENABLE ROW LEVEL SECURITY;
ALTER TABLE invoice_installments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON invoice_installments
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE staff_invitations ENABLE ROW LEVEL SECURITY;
ALTER TABLE staff_invitations FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON staff_invitations
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE practice_team_members ENABLE ROW LEVEL SECURITY;
ALTER TABLE practice_team_members FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON practice_team_members
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE practice_media ENABLE ROW LEVEL SECURITY;
ALTER TABLE practice_media FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON practice_media
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE inventory_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory_items FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON inventory_items
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE inventory_movements ENABLE ROW LEVEL SECURITY;
ALTER TABLE inventory_movements FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON inventory_movements
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE appointment_deposits ENABLE ROW LEVEL SECURITY;
ALTER TABLE appointment_deposits FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON appointment_deposits
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE service_packages ENABLE ROW LEVEL SECURITY;
ALTER TABLE service_packages FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON service_packages
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE client_packages ENABLE ROW LEVEL SECURITY;
ALTER TABLE client_packages FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON client_packages
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE package_redemptions ENABLE ROW LEVEL SECURITY;
ALTER TABLE package_redemptions FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON package_redemptions
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE vouchers ENABLE ROW LEVEL SECURITY;
ALTER TABLE vouchers FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON vouchers
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE voucher_transactions ENABLE ROW LEVEL SECURITY;
ALTER TABLE voucher_transactions FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON voucher_transactions
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE patient_intakes ENABLE ROW LEVEL SECURITY;
ALTER TABLE patient_intakes FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON patient_intakes
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE organization_patient_records ENABLE ROW LEVEL SECURITY;
ALTER TABLE organization_patient_records FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON organization_patient_records
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE documents ENABLE ROW LEVEL SECURITY;
ALTER TABLE documents FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON documents
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE appointments ENABLE ROW LEVEL SECURITY;
ALTER TABLE appointments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON appointments
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);


ALTER TABLE booking_links ENABLE ROW LEVEL SECURITY;
ALTER TABLE booking_links FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON booking_links
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY code_lookup ON booking_links FOR SELECT
  USING (code = NULLIF(current_setting('termini.booking_link_code', true), ''));

ALTER TABLE crm_settings ENABLE ROW LEVEL SECURITY;
ALTER TABLE crm_settings FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON crm_settings
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE client_tags ENABLE ROW LEVEL SECURITY;
ALTER TABLE client_tags FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON client_tags
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE client_tag_assignments ENABLE ROW LEVEL SECURITY;
ALTER TABLE client_tag_assignments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON client_tag_assignments
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE client_notes ENABLE ROW LEVEL SECURITY;
ALTER TABLE client_notes FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON client_notes
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE loyalty_ledger ENABLE ROW LEVEL SECURITY;
ALTER TABLE loyalty_ledger FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON loyalty_ledger
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE client_segments ENABLE ROW LEVEL SECURITY;
ALTER TABLE client_segments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON client_segments
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE calendar_feed_tokens ENABLE ROW LEVEL SECURITY;
ALTER TABLE calendar_feed_tokens FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON calendar_feed_tokens
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE calendar_connections ENABLE ROW LEVEL SECURITY;
ALTER TABLE calendar_connections FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON calendar_connections
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE calendar_event_links ENABLE ROW LEVEL SECURITY;
ALTER TABLE calendar_event_links FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON calendar_event_links
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY token_lookup ON calendar_feed_tokens FOR SELECT
  USING (token_hash = NULLIF(current_setting('termini.calendar_feed_token_hash', true), ''));

ALTER TABLE message_templates ENABLE ROW LEVEL SECURITY;
ALTER TABLE message_templates FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON message_templates
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE message_threads ENABLE ROW LEVEL SECURITY;
ALTER TABLE message_threads FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON message_threads
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE messages ENABLE ROW LEVEL SECURITY;
ALTER TABLE messages FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON messages
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE bulk_messages ENABLE ROW LEVEL SECURITY;
ALTER TABLE bulk_messages FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON bulk_messages
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

-- Migracija 0001_01_01_000053: waitlist_entries i reviews. Objavljene recenzije su javne po dizajnu
-- (imenik, prosjek ocjena preko biznisa), pa uz tenant_isolation postoji i SELECT politika za status 'published'.
ALTER TABLE waitlist_entries ENABLE ROW LEVEL SECURITY;
ALTER TABLE waitlist_entries FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON waitlist_entries
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE reviews ENABLE ROW LEVEL SECURITY;
ALTER TABLE reviews FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON reviews
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY published_public_read ON reviews FOR SELECT USING (status = 'published');
-- Migracija 0001_01_01_000070: namjerne cross-tenant rute (platform moderacija, klijentski portal).
CREATE POLICY platform_admin_access ON reviews
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
CREATE POLICY patient_own_read ON reviews FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);
CREATE POLICY patient_own_read ON waitlist_entries FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);

ALTER TABLE custom_presets ENABLE ROW LEVEL SECURITY;
ALTER TABLE custom_presets FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON custom_presets
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE preset_applications ENABLE ROW LEVEL SECURITY;
ALTER TABLE preset_applications FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON preset_applications
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE preset_forms ENABLE ROW LEVEL SECURITY;
ALTER TABLE preset_forms FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON preset_forms
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE voucher_templates ENABLE ROW LEVEL SECURITY;
ALTER TABLE voucher_templates FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON voucher_templates
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE intake_consents ENABLE ROW LEVEL SECURITY;
ALTER TABLE intake_consents FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON intake_consents
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE commission_rules ENABLE ROW LEVEL SECURITY;
ALTER TABLE commission_rules FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON commission_rules
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE service_variants ENABLE ROW LEVEL SECURITY;
ALTER TABLE service_variants FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON service_variants
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE service_phases ENABLE ROW LEVEL SECURITY;
ALTER TABLE service_phases FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON service_phases
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE appointment_attendees ENABLE ROW LEVEL SECURITY;
ALTER TABLE appointment_attendees FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON appointment_attendees
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE table_settings ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_settings FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_settings
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE dining_areas ENABLE ROW LEVEL SECURITY;
ALTER TABLE dining_areas FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON dining_areas
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE dining_tables ENABLE ROW LEVEL SECURITY;
ALTER TABLE dining_tables FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON dining_tables
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE table_adjacencies ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_adjacencies FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_adjacencies
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE table_shifts ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_shifts FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_shifts
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE table_dwell_rules ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_dwell_rules FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_dwell_rules
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE table_reservations ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_reservations FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_reservations
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE table_waitlist_entries ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_waitlist_entries FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_waitlist_entries
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE api_keys ENABLE ROW LEVEL SECURITY;
ALTER TABLE api_keys FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON api_keys
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE marketing_consents ENABLE ROW LEVEL SECURITY;
ALTER TABLE marketing_consents FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON marketing_consents
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

-- Migracija 0001_01_01_000090: klijentski portal (cross-tenant, samo vlastiti redovi po termini.patient_identity_id).
-- Finansijski podaci i termini: samo SELECT. marketing_consents: SELECT/INSERT/UPDATE, bez DELETE.
CREATE POLICY patient_own_read ON appointments FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);
CREATE POLICY patient_own_read ON client_packages FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);
CREATE POLICY patient_own_read ON package_redemptions FOR SELECT
  USING (EXISTS (SELECT 1 FROM client_packages cp WHERE cp.id = package_redemptions.client_package_id AND cp.patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid));
CREATE POLICY patient_own_read ON appointment_deposits FOR SELECT
  USING (EXISTS (SELECT 1 FROM appointments a WHERE a.id = appointment_deposits.appointment_id AND a.patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid));
CREATE POLICY patient_own_read ON marketing_consents FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);
CREATE POLICY patient_own_insert ON marketing_consents FOR INSERT
  WITH CHECK (
    patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid
    AND source IN ('patient_portal', 'online_booking')
    AND revoked_at IS NULL AND revoked_by_user_id IS NULL
    AND EXISTS (
      SELECT 1 FROM practice_relationships pr
      WHERE pr.organization_id = marketing_consents.organization_id
        AND pr.patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid
        AND pr.status = 'active'
    )
  );
CREATE POLICY patient_own_update ON marketing_consents FOR UPDATE
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid)
  WITH CHECK (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);

-- Migracija 0001_01_01_000094: javni imenik/profil veze objavljene recenzije sa terminom bez tenant konteksta.
CREATE POLICY public_reviewed_read ON appointments FOR SELECT
  USING (EXISTS (SELECT 1 FROM reviews rv WHERE rv.appointment_id = appointments.id AND rv.status = 'published'));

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

-- Spec 006 O02 (000302): slijepi indeks gostiju po biznisu (spajanje po telefonu/e-mailu uz pristanak)
CREATE TABLE table_guest_keys (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id) ON DELETE CASCADE,
  kind text NOT NULL CHECK (kind IN ('phone', 'email')),
  key_hash text NOT NULL CHECK (char_length(key_hash) = 64),
  consent_source text NOT NULL CHECK (consent_source IN ('guest_checkbox', 'staff_entry')),
  consented_at timestamptz NOT NULL DEFAULT now(),
  created_at timestamptz NOT NULL DEFAULT now(),
  UNIQUE (organization_id, kind, key_hash)
);
CREATE INDEX table_guest_keys_identity_idx ON table_guest_keys (patient_identity_id);
ALTER TABLE table_guest_keys ENABLE ROW LEVEL SECURITY;
ALTER TABLE table_guest_keys FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON table_guest_keys
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

-- Migracija 0001_01_01_000303: ponavljajuci termini (serije); termin je obican termin, serija je recept.
CREATE TABLE appointment_series (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  location_id uuid NOT NULL REFERENCES locations(id),
  service_id uuid NOT NULL REFERENCES services(id),
  provider_id uuid NOT NULL REFERENCES providers(id),
  patient_identity_id uuid NOT NULL REFERENCES patient_identities(id),
  frequency text NOT NULL CHECK (frequency IN ('weekly', 'biweekly')),
  starts_at timestamptz NOT NULL,
  occurrences smallint CHECK (occurrences IS NULL OR occurrences BETWEEN 1 AND 52),
  until_date date,
  excluded_dates jsonb NOT NULL DEFAULT '[]'::jsonb,
  status text NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'cancelled')),
  created_by_user_id uuid REFERENCES users(id) ON DELETE SET NULL,
  cancelled_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (occurrences IS NOT NULL OR until_date IS NOT NULL)
);
CREATE INDEX appointment_series_org_idx ON appointment_series (organization_id, status, starts_at);
CREATE INDEX appointment_series_patient_idx ON appointment_series (patient_identity_id);
ALTER TABLE appointment_series ENABLE ROW LEVEL SECURITY;
ALTER TABLE appointment_series FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON appointment_series
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
ALTER TABLE appointments ADD CONSTRAINT appointments_series_id_fkey FOREIGN KEY (series_id) REFERENCES appointment_series(id) ON DELETE SET NULL;
CREATE INDEX appointments_series_idx ON appointments (series_id) WHERE series_id IS NOT NULL;

-- Migracija 0001_01_01_000304: RLS za document_links (dijete documents; samo kroz dokument u kontekstu biznisa).
ALTER TABLE document_links ENABLE ROW LEVEL SECURITY;
ALTER TABLE document_links FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON document_links
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

-- Migracija 0001_01_01_000305: RLS za preostale tabele sa javnim/platformskim citaocima (tenant_isolation + platform_admin_access + uske SELECT-only javne politike).
ALTER TABLE locations ENABLE ROW LEVEL SECURITY;
ALTER TABLE locations FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON locations
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON locations
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE location_opening_hours ENABLE ROW LEVEL SECURITY;
ALTER TABLE location_opening_hours FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON location_opening_hours
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON location_opening_hours
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE location_languages ENABLE ROW LEVEL SECURITY;
ALTER TABLE location_languages FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON location_languages
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON location_languages
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE location_closures ENABLE ROW LEVEL SECURITY;
ALTER TABLE location_closures FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON location_closures
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON location_closures
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE services ENABLE ROW LEVEL SECURITY;
ALTER TABLE services FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON services
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON services
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE price_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE price_items FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON price_items
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON price_items
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE public_profiles ENABLE ROW LEVEL SECURITY;
ALTER TABLE public_profiles FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON public_profiles
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON public_profiles
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE resources ENABLE ROW LEVEL SECURITY;
ALTER TABLE resources FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON resources
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON resources
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE resource_blocks ENABLE ROW LEVEL SECURITY;
ALTER TABLE resource_blocks FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON resource_blocks
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON resource_blocks
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE engagement_schedules ENABLE ROW LEVEL SECURITY;
ALTER TABLE engagement_schedules FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON engagement_schedules
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON engagement_schedules
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE provider_absences ENABLE ROW LEVEL SECURITY;
ALTER TABLE provider_absences FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON provider_absences
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON provider_absences
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
CREATE POLICY public_listed_read ON locations FOR SELECT
  USING (public_listed = true);
CREATE POLICY patient_own_read ON locations FOR SELECT
  USING (id IN (SELECT a.location_id FROM appointments a WHERE a.patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid));
CREATE POLICY public_listed_read ON location_opening_hours FOR SELECT
  USING (location_id IN (SELECT l.id FROM locations l WHERE l.public_listed = true));
CREATE POLICY public_listed_read ON location_languages FOR SELECT
  USING (location_id IN (SELECT l.id FROM locations l WHERE l.public_listed = true));
CREATE POLICY public_published_read ON location_closures FOR SELECT
  USING (published = true);
CREATE POLICY public_listed_read ON services FOR SELECT
  USING (public = true);
CREATE POLICY patient_own_read ON services FOR SELECT
  USING (id IN (SELECT a.service_id FROM appointments a WHERE a.patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid));
CREATE POLICY public_listed_read ON price_items FOR SELECT
  USING (service_id IS NOT NULL AND service_id IN (SELECT s.id FROM services s WHERE s.public = true));
CREATE POLICY public_published_read ON public_profiles FOR SELECT
  USING (published = true);
CREATE POLICY cross_practice_shared_read ON provider_absences FOR SELECT
  USING (cross_practice_shared = true OR organization_id IS NULL);
ALTER TABLE subscriptions ENABLE ROW LEVEL SECURITY;
ALTER TABLE subscriptions FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON subscriptions
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON subscriptions
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE sponsored_campaigns ENABLE ROW LEVEL SECURITY;
ALTER TABLE sponsored_campaigns FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON sponsored_campaigns
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON sponsored_campaigns
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
CREATE POLICY public_active_read ON sponsored_campaigns FOR SELECT
  USING (active = true AND period @> now());

-- RLS za preostalih sest tabela (migracija 0001_01_01_000307, docs/product/RLS-COVERAGE.md).
ALTER TABLE provider_engagements ENABLE ROW LEVEL SECURITY;
ALTER TABLE provider_engagements FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON provider_engagements
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON provider_engagements
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE practice_relationships ENABLE ROW LEVEL SECURITY;
ALTER TABLE practice_relationships FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON practice_relationships
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON practice_relationships
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE invoices ENABLE ROW LEVEL SECURITY;
ALTER TABLE invoices FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON invoices
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON invoices
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE payments ENABLE ROW LEVEL SECURITY;
ALTER TABLE payments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON payments
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON payments
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE organization_memberships ENABLE ROW LEVEL SECURITY;
ALTER TABLE organization_memberships FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON organization_memberships
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON organization_memberships
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
ALTER TABLE notification_log ENABLE ROW LEVEL SECURITY;
ALTER TABLE notification_log FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON notification_log
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON notification_log
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
CREATE POLICY public_listed_read ON provider_engagements FOR SELECT
  USING (location_id IN (SELECT l.id FROM locations l WHERE l.public_listed = true));
CREATE POLICY patient_own_read ON practice_relationships FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);
CREATE POLICY patient_own_read ON invoices FOR SELECT
  USING (patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid);
CREATE POLICY patient_own_read ON payments FOR SELECT
  USING (invoice_id IN (SELECT i.id FROM invoices i WHERE i.patient_identity_id = NULLIF(current_setting('termini.patient_identity_id', true), '')::uuid));
CREATE POLICY user_own_read ON organization_memberships FOR SELECT
  USING (user_id = NULLIF(current_setting('termini.user_id', true), '')::uuid);


-- ============================================================
-- Geo (zajednicki modul App\Support\Geo, migracije 0000_01_01_000099 i *_add_geo_city_id_to_locations)
-- GLOBALNE referentne tabele: nemaju organization_id i nisu pod RLS-om (isti status kao countries/cities iznad).
-- locations.city ostaje slobodan tekst; geo_city_id je opciona referenca.
-- ============================================================

CREATE TABLE geo_countries (
  code char(2) PRIMARY KEY,
  iso3 char(3),
  name_sr varchar(255),
  name_sr_cyrl varchar(255),
  name_bs varchar(255),
  name_hr varchar(255),
  name_en varchar(255),
  phone_code varchar(8),
  currency_code char(3),
  currency_name varchar(40),
  geonames_id bigint,
  separate_mode_only boolean NOT NULL DEFAULT false
);

CREATE TABLE geo_regions (
  id bigserial PRIMARY KEY,
  code varchar(40) NOT NULL UNIQUE,
  country_code char(2) NOT NULL,
  parent_id bigint,
  type varchar(20) NOT NULL,
  name varchar(255) NOT NULL,
  name_cyr varchar(255),
  name_en varchar(255),
  area_code varchar(20),
  geonames_id bigint,
  wikidata_id varchar(20),
  lat double precision,
  lon double precision,
  population integer
);
CREATE INDEX geo_regions_country_code_index ON geo_regions (country_code);
CREATE INDEX geo_regions_parent_id_index ON geo_regions (parent_id);
CREATE INDEX geo_regions_country_code_type_index ON geo_regions (country_code, type);

CREATE TABLE geo_cities (
  id bigserial PRIMARY KEY,
  geonames_id bigint NOT NULL UNIQUE,
  country_code char(2) NOT NULL,
  region_id bigint,
  area_code varchar(20),
  name varchar(255) NOT NULL,
  name_cyr varchar(255),
  name_en varchar(255),
  kind varchar(20) NOT NULL,
  postal_code varchar(12),
  lat double precision,
  lon double precision,
  population integer,
  aliases text,
  search text NOT NULL,
  is_active boolean NOT NULL DEFAULT true
);
CREATE INDEX geo_cities_region_id_index ON geo_cities (region_id);
CREATE INDEX geo_cities_country_code_area_code_index ON geo_cities (country_code, area_code);
CREATE INDEX geo_cities_country_code_population_index ON geo_cities (country_code, population);
CREATE INDEX geo_cities_name_index ON geo_cities (name);

ALTER TABLE locations ADD COLUMN geo_city_id bigint REFERENCES geo_cities(id) ON DELETE SET NULL;
-- ============================================================
-- 15 Rotacija e-pošte (migracija 0001_01_01_000309)
-- ============================================================
-- Globalni agregati slanja (provajder / sat / klasa poruke / ishod). Nema tenant podataka, primalaca
-- ni sadržaja: bez organization_id, pa NAMJERNO bez RLS politike (kao cache/jobs).

CREATE TABLE mail_rotation_stats (
  id bigserial PRIMARY KEY,
  provider varchar(40) NOT NULL,
  bucket_hour timestamptz(0) NOT NULL,
  priority varchar(16) NOT NULL,
  outcome varchar(40) NOT NULL,
  count integer NOT NULL DEFAULT 0,
  duration_ms_total bigint NOT NULL DEFAULT 0,
  created_at timestamptz(0),
  updated_at timestamptz(0),
  UNIQUE (provider, bucket_hour, priority, outcome)
);
CREATE INDEX mail_rotation_stats_bucket_hour_index ON mail_rotation_stats (bucket_hour);
-- Fiskalizacija (OFS, Republika Srpska) — migracija 0001_01_01_000308. Sve tabele su tenant-scoped
-- sa FORCE RLS. U fiskalnim tabelama NEMA podataka o pacijentu: samo nazivi usluga, iznosi, brojevi
-- fiskalnih racuna i stanje uredjaja. Tajna (API kljuc uredjaja) je sifrovana u aplikaciji
-- (Laravel `encrypted`), u bazi je samo sifrat.

-- Stavke fakture: sta je naplaceno (stavka cjenovnika, kolicina, iznos). Bez naziva (naziv za
-- fiskalni racun se izvodi iz kataloga, vidi fiscal_item_codes).
CREATE TABLE invoice_lines (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  invoice_id uuid NOT NULL REFERENCES invoices(id) ON DELETE CASCADE,
  price_item_id uuid NOT NULL REFERENCES price_items(id),
  quantity numeric(10,3) NOT NULL DEFAULT 1 CHECK (quantity > 0),
  unit_amount numeric(10,2) NOT NULL CHECK (unit_amount >= 0),
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX invoice_lines_invoice_idx ON invoice_lines (invoice_id);

-- Postavke fiskalizacije po organizaciji. mode=off: nista se ne salje (postojeci rezim
-- "external_device"). api_key_enc je sifrat; kljuc se nikad ne vraca u UI ni log.
CREATE TABLE fiscal_settings (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL UNIQUE REFERENCES organizations(id),
  jurisdiction text NOT NULL DEFAULT 'ba-srp' CHECK (jurisdiction IN ('ba-srp')),
  mode text NOT NULL DEFAULT 'off' CHECK (mode IN ('off','optional','required')),
  transport text NOT NULL DEFAULT 'local' CHECK (transport IN ('local','cloud')),
  base_url text,
  api_key_enc text,
  device_serial text,
  cashier text,
  default_tax_label text,
  receipt_layout text NOT NULL DEFAULT 'Slip' CHECK (receipt_layout IN ('Slip','Invoice')),
  image_format text NOT NULL DEFAULT 'Png' CHECK (image_format IN ('Png','Pdf','Html')),
  training_mode boolean NOT NULL DEFAULT false,
  device_state jsonb,
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
);

-- Stabilan numericki kod stavke kataloga (OFS GTIN, 8-14 znakova = code_number dopunjen nulama).
-- price_item_id NULL = genericki kod za racune bez stavki. tax_label je opciono prepisivanje
-- oznake po usluzi (mora postojati u statusu uredjaja); fiscal_name opciono prepisuje naziv.
CREATE TABLE fiscal_item_codes (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  price_item_id uuid REFERENCES price_items(id),
  code_number bigint GENERATED BY DEFAULT AS IDENTITY NOT NULL UNIQUE,
  fiscal_name text,
  tax_label text,
  created_at timestamptz NOT NULL DEFAULT now(),
  CHECK (code_number BETWEEN 1 AND 99999999999999)
);
CREATE UNIQUE INDEX fiscal_item_codes_item_uidx ON fiscal_item_codes (organization_id, price_item_id) WHERE price_item_id IS NOT NULL;
CREATE UNIQUE INDEX fiscal_item_codes_generic_uidx ON fiscal_item_codes (organization_id) WHERE price_item_id IS NULL;

-- Outbox: jedan red po fiskalnom zahtjevu. HTTP poziv nikad nije unutar transakcije domena.
-- request_id = OFS zaglavlje RequestId (32 hex znaka). payload = neutralni zahtjev (nazivi usluga,
-- kodovi, iznosi, placanja, referenca) — bez podataka o pacijentu.
CREATE TABLE fiscal_outbox (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  invoice_id uuid NOT NULL REFERENCES invoices(id),
  kind text NOT NULL CHECK (kind IN ('sale','refund','copy','training')),
  idempotency_key text NOT NULL UNIQUE,
  request_id text NOT NULL UNIQUE CHECK (request_id ~ '^[A-Za-z0-9]{1,32}$'),
  status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','sent','failed','needs_reconcile')),
  payload jsonb NOT NULL,
  attempts integer NOT NULL DEFAULT 0,
  post_attempts integer NOT NULL DEFAULT 0,
  next_attempt_at timestamptz,
  locked_until timestamptz,
  posted_at timestamptz,
  last_attempt_at timestamptz,
  last_error_class text,
  sent_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX fiscal_outbox_due_idx ON fiscal_outbox (status, next_attempt_at);
CREATE INDEX fiscal_outbox_invoice_idx ON fiscal_outbox (invoice_id);
CREATE INDEX fiscal_outbox_org_idx ON fiscal_outbox (organization_id, status);

-- Fiskalni racuni (odgovor uredjaja). `journal` se NAMJERNO ne cuva: OFS zabranjuje stampu tog
-- polja. image = izgled racuna iz odgovora (jedini dozvoljen za stampu/PDF).
CREATE TABLE fiscal_receipts (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  invoice_id uuid NOT NULL REFERENCES invoices(id),
  outbox_id uuid NOT NULL UNIQUE REFERENCES fiscal_outbox(id),
  jurisdiction text NOT NULL,
  kind text NOT NULL CHECK (kind IN ('sale','refund','copy','training')),
  request_id text NOT NULL,
  fiscal_number text NOT NULL,
  counter text,
  total_amount numeric(12,2),
  issued_at timestamptz,
  verification_url text,
  qr_code text,
  signature text,
  signed_by text,
  device_serial text,
  tin text,
  tax_group_revision integer,
  tax_items jsonb NOT NULL DEFAULT '[]',
  messages text,
  image_format text,
  image text,
  print_error boolean NOT NULL DEFAULT false,
  referent_number text,
  referent_at timestamptz,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX fiscal_receipts_number_uidx ON fiscal_receipts (organization_id, fiscal_number);
CREATE INDEX fiscal_receipts_invoice_idx ON fiscal_receipts (invoice_id);

ALTER TABLE invoice_lines ENABLE ROW LEVEL SECURITY;
ALTER TABLE invoice_lines FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON invoice_lines
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE fiscal_settings ENABLE ROW LEVEL SECURITY;
ALTER TABLE fiscal_settings FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON fiscal_settings
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE fiscal_item_codes ENABLE ROW LEVEL SECURITY;
ALTER TABLE fiscal_item_codes FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON fiscal_item_codes
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE fiscal_outbox ENABLE ROW LEVEL SECURITY;
ALTER TABLE fiscal_outbox FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON fiscal_outbox
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

ALTER TABLE fiscal_receipts ENABLE ROW LEVEL SECURITY;
ALTER TABLE fiscal_receipts FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON fiscal_receipts
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);

-- Migracija 0001_01_01_000309: interni model uplate pretplate platforme (manual | stripe | monri | fake), nezavisan od provajdera.
-- amount_minor je NULL kad provajder potvrdi uplatu bez iznosa u dogadjaju. Najvise jedan otvoren `manual` nalog po biznisu.
CREATE TABLE subscription_payments (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  organization_id uuid NOT NULL REFERENCES organizations(id),
  plan_code text NOT NULL,
  driver text NOT NULL CHECK (driver IN ('manual','stripe','monri','fake')),
  status text NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','paid','failed','cancelled','refunded')),
  amount_minor bigint CHECK (amount_minor IS NULL OR amount_minor > 0),
  currency char(3),
  reference_number text NOT NULL UNIQUE,
  provider_reference text,
  due_on date,
  paid_at timestamptz,
  confirmed_by_user_id uuid REFERENCES users(id) ON DELETE SET NULL,
  confirmation_note text,
  last_reminded_at timestamptz,
  refunded_amount_minor bigint NOT NULL DEFAULT 0 CHECK (refunded_amount_minor >= 0),
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX subscription_payments_org_idx ON subscription_payments (organization_id, status);
CREATE INDEX subscription_payments_due_idx ON subscription_payments (driver, status, due_on);
CREATE UNIQUE INDEX subscription_payments_one_pending_idx ON subscription_payments (organization_id) WHERE status = 'pending' AND driver = 'manual';
ALTER TABLE subscription_payments ENABLE ROW LEVEL SECURITY;
ALTER TABLE subscription_payments FORCE ROW LEVEL SECURITY;
CREATE POLICY tenant_isolation ON subscription_payments
  USING (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid)
  WITH CHECK (organization_id = NULLIF(current_setting('termini.organization_id', true), '')::uuid);
CREATE POLICY platform_admin_access ON subscription_payments
  USING (current_setting('termini.platform_admin', true) = 'on')
  WITH CHECK (current_setting('termini.platform_admin', true) = 'on');
