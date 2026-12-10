import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:termini_business/src/app.dart';
import 'package:termini_business/src/core/token_store.dart';
import 'package:termini_business/src/state/providers.dart';

import 'mock_adapter.dart';

Widget _app(MockAdapter adapter, MemoryTokenStore store) => ProviderScope(
      overrides: [
        tokenStoreProvider.overrideWithValue(store),
        httpAdapterProvider.overrideWithValue(adapter),
      ],
      child: const NadjiTerminApp(locale: Locale('bs')),
    );

void main() {
  testWidgets('bez tokena prikazuje prijavu; uspjesna prijava vodi na raspored', (tester) async {
    final adapter = MockAdapter({
      'POST /api/staff/token': (200, {'status': 'authenticated', 'token': 'tok'}),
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
      'GET /api/staff/appointments': (200, {
        'date': '2026-12-10',
        'location': {'id': 'l1', 'name': 'Centar'},
        'data': [
          {'id': 'a1', 'starts_at': '2026-12-10T09:30:00+01:00', 'ends_at': '2026-12-10T10:00:00+01:00', 'status': 'requested', 'patient_name': 'Test Klijent', 'service': 'Usluga 1', 'provider': 'Ana', 'record_id': null, 'alerts_count': 0, 'has_critical_alert': false},
        ],
      }),
    });
    final store = MemoryTokenStore();
    await tester.pumpWidget(_app(adapter, store));
    await tester.pumpAndSettle();

    expect(find.text('Prijava'), findsNothing); // naslov je naziv aplikacije + dugme
    expect(find.text('Prijavi se'), findsOneWidget);

    await tester.enterText(find.byType(TextFormField).at(0), 'a@b.c');
    await tester.enterText(find.byType(TextFormField).at(1), 'pw');
    await tester.tap(find.text('Prijavi se'));
    await tester.pumpAndSettle();

    expect(store.token, 'tok');
    expect(find.text('Test Klijent'), findsOneWidget);
    expect(find.text('09:30'), findsOneWidget);
    expect(find.text('Zahtjev'), findsOneWidget);
    // organizacija je jedina -> bez izbora
    expect(adapter.requests.any((r) => r.path == '/api/staff/appointments' && r.query['organization_id'] == 'o1'), isTrue);
  });

  testWidgets('pogresna lozinka prikazuje poruku', (tester) async {
    final adapter = MockAdapter({
      'POST /api/staff/token': (401, {'message': 'Pogresan email ili lozinka.'}),
    });
    await tester.pumpWidget(_app(adapter, MemoryTokenStore()));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).at(0), 'a@b.c');
    await tester.enterText(find.byType(TextFormField).at(1), 'x');
    await tester.tap(find.text('Prijavi se'));
    await tester.pumpAndSettle();
    expect(find.text('Pogrešan e-mail ili lozinka.'), findsOneWidget);
  });

  testWidgets('401 na zasticenom pozivu vraca na prijavu', (tester) async {
    final adapter = MockAdapter({'GET /api/staff/engagements': (401, {'message': 'Unauthenticated.'})});
    final store = MemoryTokenStore()..token = 'stari';
    await tester.pumpWidget(_app(adapter, store));
    await tester.pumpAndSettle();
    expect(store.token, isNull);
    expect(find.text('Prijavi se'), findsOneWidget);
  });

  testWidgets('vise organizacija -> izbor organizacije', (tester) async {
    final adapter = MockAdapter({
      'GET /api/staff/engagements': (200, {
        'data': [
          {'organization_id': 'o1', 'name': 'Salon A', 'role': 'owner', 'country_code': 'BA'},
          {'organization_id': 'o2', 'name': 'Salon B', 'role': 'staff', 'country_code': 'BA'},
        ],
      }),
    });
    final store = MemoryTokenStore()..token = 'tok';
    await tester.pumpWidget(_app(adapter, store));
    await tester.pumpAndSettle();
    expect(find.text('Izaberite organizaciju'), findsOneWidget);
    expect(find.text('Salon B'), findsOneWidget);
  });
}
