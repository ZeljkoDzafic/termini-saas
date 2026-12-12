import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:termini_business/src/api/api_exception.dart';
import 'package:termini_business/src/api/models.dart';
import 'package:termini_business/src/api/staff_api.dart';

import 'mock_adapter.dart';

void main() {
  deletionTests();
  test('login: authenticated vs otp_required', () async {
    final a = MockAdapter({
      'POST /api/staff/token': (200, {'status': 'authenticated', 'token': 'tok', 'expires_at': null}),
    });
    final r = await StaffApi(mockDio(a)).login('a@b.c', 'pw');
    expect(r.otpRequired, isFalse);
    expect(r.token, 'tok');
    expect((a.requests.single.body as Map)['email'], 'a@b.c');

    final b = MockAdapter({
      'POST /api/staff/token': (200, {'status': 'otp_required', 'login_token': 'uid'}),
      'POST /api/staff/token/verify': (401, {'message': 'Pogresan ili istekao kod.'}),
    });
    final api = StaffApi(mockDio(b));
    final o = await api.login('a@b.c', 'pw');
    expect(o.otpRequired, isTrue);
    expect(o.loginToken, 'uid');
    await expectLater(
      api.verifyOtp('uid', '000000'),
      throwsA(isA<ApiException>().having((e) => e.kind, 'kind', ApiErrorKind.unauthorized)),
    );
  });

  test('engagements, locations parse', () async {
    final a = MockAdapter({
      'GET /api/staff/engagements': (200, {
        'data': [
          {'organization_id': 'o1', 'name': 'Salon A', 'role': 'owner', 'country_code': 'BA'},
        ],
      }),
      'GET /api/staff/locations': (200, {
        'data': [
          {'id': 'l1', 'name': 'Centar', 'city': 'Sarajevo', 'timezone': 'Europe/Sarajevo'},
        ],
      }),
    });
    final api = StaffApi(mockDio(a));
    final e = await api.engagements();
    expect(e.single.organizationId, 'o1');
    expect(e.single.role, 'owner');
    final l = await api.locations('o1');
    expect(l.single.timezone, 'Europe/Sarajevo');
    expect(a.requests.last.query['organization_id'], 'o1');
  });

  test('appointments: parse + query params + clock from location tz', () async {
    final a = MockAdapter({
      'GET /api/staff/appointments': (200, {
        'date': '2026-12-10',
        'location': {'id': 'l1', 'name': 'Centar'},
        'data': [
          {
            'id': 'a1',
            'starts_at': '2026-12-10T09:30:00+01:00',
            'ends_at': '2026-12-10T10:00:00+01:00',
            'status': 'requested',
            'patient_name': 'Ime Prezime',
            'service': 'Usluga',
            'provider': 'Pružalac',
            'record_id': 'r1',
            'alerts_count': 2,
            'has_critical_alert': true,
          },
          {'id': 'a2', 'starts_at': null, 'ends_at': null, 'status': 'cancelled', 'patient_name': null},
        ],
      }),
    });
    final day = await StaffApi(mockDio(a)).appointments('o1', date: '2026-12-10', locationId: 'l1', mine: true);
    expect(day.locationName, 'Centar');
    final first = day.appointments.first;
    expect(first.startClock, '09:30');
    expect(first.endClock, '10:00');
    expect(first.canConfirm, isTrue);
    expect(first.canCancel, isTrue);
    expect(first.hasCriticalAlert, isTrue);
    expect(first.alertsCount, 2);
    expect(day.appointments[1].patientName, isNull);
    expect(day.appointments[1].canCancel, isFalse);
    final q = a.requests.single.query;
    expect(q['organization_id'], 'o1');
    expect(q['date'], '2026-12-10');
    expect(q['location_id'], 'l1');
    expect(q['mine'], 1);
  });

  test('confirm/cancel error mapping: 422 code, 409 conflict, 401', () async {
    final a = MockAdapter({
      'POST /api/staff/appointments/x/confirm': (409, {'message': 'slot_unavailable'}),
      'POST /api/staff/appointments/y/confirm': (422, {'message': 'cannot_confirm'}),
      'POST /api/staff/appointments/z/cancel': (401, {'message': 'Unauthenticated.'}),
      'POST /api/staff/appointments/ok/cancel': (200, {'data': {'id': 'ok', 'status': 'cancelled'}}),
    });
    final api = StaffApi(mockDio(a));
    await expectLater(api.confirmAppointment('o1', 'x'),
        throwsA(isA<ApiException>().having((e) => e.kind, 'k', ApiErrorKind.conflict).having((e) => e.code, 'c', 'slot_unavailable')));
    await expectLater(api.confirmAppointment('o1', 'y'),
        throwsA(isA<ApiException>().having((e) => e.kind, 'k', ApiErrorKind.validation).having((e) => e.code, 'c', 'cannot_confirm')));
    await expectLater(api.cancelAppointment('o1', 'z'), throwsA(isA<ApiException>().having((e) => e.kind, 'k', ApiErrorKind.unauthorized)));
    await api.cancelAppointment('o1', 'ok');
    expect((a.requests.last.body as Map)['organization_id'], 'o1');
  });

  test('Laravel validation errors map to fieldErrors', () {
    final e = ApiException.fromStatus(422, {
      'message': 'The given data was invalid.',
      'errors': {
        'ends_at': ['The ends at field must be a date after starts at.'],
      },
    });
    expect(e.kind, ApiErrorKind.validation);
    expect(e.fieldErrors['ends_at']!.single, contains('after'));
  });

  test('clients: page + detail with alerts of mixed shape', () async {
    final a = MockAdapter({
      'GET /api/staff/patients': (200, {
        'data': [
          {'id': 'r1', 'local_record_number': 'K-001', 'status': 'active', 'patient_name': 'Ime', 'alerts_count': 1},
        ],
        'pagination': {'page': 1, 'per_page': 25, 'total': 40},
      }),
      'GET /api/staff/patients/r1': (200, {
        'data': {
          'id': 'r1',
          'local_record_number': 'K-001',
          'status': 'active',
          'patient_name': 'Ime',
          'alerts_count': 3,
          'alerts': ['tekst', {'label': 'oznaka'}, {'x': 1}],
        },
      }),
    });
    final api = StaffApi(mockDio(a));
    final p = await api.clients('o1', search: ' K-0 ');
    expect(p.items.single.localRecordNumber, 'K-001');
    expect(p.hasMore, isTrue);
    expect(a.requests.single.query['search'], 'K-0');
    final c = await api.client('o1', 'r1');
    expect(c.alerts, ['tekst', 'oznaka']);
    expect(c.alertsCount, 3);
  });

  test('blocks: list + create sends UTC ISO and parses clipped', () async {
    final a = MockAdapter({
      'GET /api/staff/blocks': (200, {
        'data': [
          {'id': 'b1', 'type': 'sick', 'starts_at': '2026-12-11T08:00:00+00:00', 'ends_at': '2026-12-11T10:00:00+00:00', 'note': null},
        ],
      }),
      'POST /api/staff/blocks': (201, {'data': {'id': 'b2', 'clipped': []}}),
    });
    final api = StaffApi(mockDio(a));
    expect((await api.blocks('o1')).single.type, 'sick');
    final r = await api.createBlock('o1', startsAt: DateTime(2026, 12, 12, 9), endsAt: DateTime(2026, 12, 12, 10), type: 'training', note: ' x ');
    expect(r.id, 'b2');
    expect(r.clipped, isFalse);
    final body = a.requests.last.body as Map;
    expect(body['starts_at'], endsWith('Z'));
    expect(body['type'], 'training');
    expect(body['note'], 'x');
    expect(BlockCreateResult.fromJson({'data': {'id': 'q', 'clipped': [1]}}).clipped, isTrue);
  });

  test('network failure without response -> ApiErrorKind.network', () async {
    final dio = mockDio(MockAdapter({}));
    dio.httpClientAdapter = _Failing();
    await expectLater(StaffApi(dio).engagements(), throwsA(isA<ApiException>().having((e) => e.kind, 'k', ApiErrorKind.network)));
  });
}

void deletionTests() {
  test('brisanje naloga: zahtjev salje frazu, blokada se mapira na kod greske', () async {
    final ok = MockAdapter({
      'POST /api/staff/account/deletion': (201, {'data': {'scheduled': true, 'scheduled_for': '2026-12-25T10:00:00+00:00', 'grace_days': 14, 'phrase': 'OBRISI'}}),
    });
    final d = await StaffApi(mockDio(ok)).requestDeletion('OBRISI');
    expect(d.scheduled, isTrue);
    expect(d.graceDays, 14);
    expect((ok.requests.single.body as Map)['confirmation'], 'OBRISI');

    final blocked = MockAdapter({
      'POST /api/staff/account/deletion': (422, {'message': 'blocked_upcoming_appointments'}),
    });
    await expectLater(
      StaffApi(mockDio(blocked)).requestDeletion('OBRISI'),
      throwsA(isA<ApiException>().having((e) => e.code, 'code', 'blocked_upcoming_appointments')),
    );
  });
}

class _Failing extends MockAdapter {
  _Failing() : super({});
  @override
  Future<ResponseBody> fetch(options, requestStream, cancelFuture) => throw DioException(requestOptions: options);
}
