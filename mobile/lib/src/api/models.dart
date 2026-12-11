/// Modeli prate tacan oblik JSON-a iz `App\Http\Controllers\Api\Staff\*`.
library;

class Engagement {
  const Engagement({required this.organizationId, required this.name, this.role, this.countryCode});

  factory Engagement.fromJson(Map<String, dynamic> j) => Engagement(
        organizationId: j['organization_id'].toString(),
        name: (j['name'] ?? '').toString(),
        role: j['role']?.toString(),
        countryCode: j['country_code']?.toString(),
      );

  final String organizationId;
  final String name;
  final String? role;
  final String? countryCode;
}

class StaffLocation {
  const StaffLocation({required this.id, required this.name, this.city, this.timezone});

  factory StaffLocation.fromJson(Map<String, dynamic> j) => StaffLocation(
        id: j['id'].toString(),
        name: (j['name'] ?? '').toString(),
        city: j['city']?.toString(),
        timezone: j['timezone']?.toString(),
      );

  final String id;
  final String name;
  final String? city;
  final String? timezone;
}

/// Rezultat prijave: ili token, ili zahtjev za drugi faktor.
class LoginResult {
  const LoginResult.authenticated(String this.token)
      : otpRequired = false,
        loginToken = null;
  const LoginResult.otp(String this.loginToken)
      : otpRequired = true,
        token = null;

  final bool otpRequired;
  final String? token;
  final String? loginToken;

  factory LoginResult.fromJson(Map<String, dynamic> j) {
    if (j['status'] == 'otp_required') return LoginResult.otp(j['login_token'].toString());
    return LoginResult.authenticated(j['token'].toString());
  }
}

/// Satnica "HH:mm" se uzima iz samog ISO stringa jer je API vec vraca u zoni lokacije;
/// pretvaranje u zonu uredjaja bi pokazalo pogresno vrijeme.
String? clockOf(String? iso) {
  if (iso == null) return null;
  final m = RegExp(r'T(\d{2}:\d{2})').firstMatch(iso);
  return m?.group(1);
}

class Appointment {
  const Appointment({
    required this.id,
    required this.status,
    this.startsAt,
    this.endsAt,
    this.patientName,
    this.service,
    this.provider,
    this.recordId,
    this.alertsCount = 0,
    this.hasCriticalAlert = false,
  });

  factory Appointment.fromJson(Map<String, dynamic> j) => Appointment(
        id: j['id'].toString(),
        status: (j['status'] ?? '').toString(),
        startsAt: j['starts_at']?.toString(),
        endsAt: j['ends_at']?.toString(),
        patientName: j['patient_name']?.toString(),
        service: j['service']?.toString(),
        provider: j['provider']?.toString(),
        recordId: j['record_id']?.toString(),
        alertsCount: (j['alerts_count'] as num?)?.toInt() ?? 0,
        hasCriticalAlert: j['has_critical_alert'] == true,
      );

  final String id;
  final String status;
  final String? startsAt;
  final String? endsAt;
  final String? patientName;
  final String? service;
  final String? provider;
  final String? recordId;
  final int alertsCount;
  final bool hasCriticalAlert;

  String? get startClock => clockOf(startsAt);
  String? get endClock => clockOf(endsAt);
  bool get canConfirm => status == 'requested';
  bool get canCancel => const ['requested', 'held', 'confirmed'].contains(status);
}

class ScheduleDay {
  const ScheduleDay({required this.date, this.locationId, this.locationName, required this.appointments});

  factory ScheduleDay.fromJson(Map<String, dynamic> j) {
    final loc = j['location'];
    return ScheduleDay(
      date: (j['date'] ?? '').toString(),
      locationId: loc is Map ? loc['id']?.toString() : null,
      locationName: loc is Map ? loc['name']?.toString() : null,
      appointments: [
        for (final a in (j['data'] as List? ?? const [])) Appointment.fromJson(Map<String, dynamic>.from(a as Map)),
      ],
    );
  }

  final String date;
  final String? locationId;
  final String? locationName;
  final List<Appointment> appointments;
}

class ClientSummary {
  const ClientSummary({
    required this.id,
    this.localRecordNumber,
    this.status,
    this.patientName,
    this.alertsCount = 0,
    this.alerts = const [],
  });

  factory ClientSummary.fromJson(Map<String, dynamic> j) => ClientSummary(
        id: j['id'].toString(),
        localRecordNumber: j['local_record_number']?.toString(),
        status: j['status']?.toString(),
        patientName: j['patient_name']?.toString(),
        alertsCount: (j['alerts_count'] as num?)?.toInt() ?? 0,
        alerts: _alertLabels(j['alerts']),
      );

  final String id;
  final String? localRecordNumber;
  final String? status;
  final String? patientName;
  final int alertsCount;

  /// Sazetak upozorenja kakav server posalje (samo u detalju). Oblik stavke nije fiksiran u
  /// kontroleru, pa se prikazuju samo tekstualne oznake (string ili `label`/`title`/`name`).
  final List<String> alerts;

  static List<String> _alertLabels(Object? raw) {
    if (raw is! List) return const [];
    final out = <String>[];
    for (final a in raw) {
      if (a is String && a.trim().isNotEmpty) {
        out.add(a);
      } else if (a is Map) {
        final v = a['label'] ?? a['title'] ?? a['name'];
        if (v is String && v.trim().isNotEmpty) out.add(v);
      }
    }
    return out;
  }
}

class ClientPage {
  const ClientPage({required this.items, required this.page, required this.perPage, required this.total});

  factory ClientPage.fromJson(Map<String, dynamic> j) {
    final p = j['pagination'] is Map ? Map<String, dynamic>.from(j['pagination'] as Map) : const <String, dynamic>{};
    return ClientPage(
      items: [
        for (final c in (j['data'] as List? ?? const [])) ClientSummary.fromJson(Map<String, dynamic>.from(c as Map)),
      ],
      page: (p['page'] as num?)?.toInt() ?? 1,
      perPage: (p['per_page'] as num?)?.toInt() ?? 25,
      total: (p['total'] as num?)?.toInt() ?? 0,
    );
  }

  final List<ClientSummary> items;
  final int page;
  final int perPage;
  final int total;

  bool get hasMore => page * perPage < total;
}

class TimeBlock {
  const TimeBlock({required this.id, this.type, this.startsAt, this.endsAt, this.note});

  factory TimeBlock.fromJson(Map<String, dynamic> j) => TimeBlock(
        id: j['id'].toString(),
        type: j['type']?.toString(),
        startsAt: j['starts_at']?.toString(),
        endsAt: j['ends_at']?.toString(),
        note: j['note']?.toString(),
      );

  final String id;
  final String? type;
  final String? startsAt;
  final String? endsAt;
  final String? note;
}

class BlockCreateResult {
  const BlockCreateResult({required this.id, required this.clipped});

  factory BlockCreateResult.fromJson(Map<String, dynamic> j) {
    final d = j['data'] is Map ? Map<String, dynamic>.from(j['data'] as Map) : const <String, dynamic>{};
    final c = d['clipped'];
    final clipped = c == true || (c is List && c.isNotEmpty) || (c is num && c != 0);
    return BlockCreateResult(id: d['id'].toString(), clipped: clipped);
  }

  final String id;
  final bool clipped;
}

class AccountDeletion {
  const AccountDeletion({required this.scheduled, this.scheduledFor, this.graceDays = 14, this.phrase = 'OBRISI'});

  factory AccountDeletion.fromJson(Map<String, dynamic> j) {
    final d = j['data'] is Map ? Map<String, dynamic>.from(j['data'] as Map) : <String, dynamic>{};
    return AccountDeletion(
      scheduled: d['scheduled'] == true,
      scheduledFor: d['scheduled_for'] == null ? null : DateTime.tryParse(d['scheduled_for'].toString())?.toLocal(),
      graceDays: (d['grace_days'] as num?)?.toInt() ?? 14,
      phrase: (d['phrase'] ?? 'OBRISI').toString(),
    );
  }

  final bool scheduled;
  final DateTime? scheduledFor;
  final int graceDays;
  final String phrase;
}
