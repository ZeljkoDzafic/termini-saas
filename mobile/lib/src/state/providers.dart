import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../api/api_exception.dart';
import '../api/models.dart';
import '../api/staff_api.dart';
import '../config.dart';
import '../core/push_service.dart';
import '../core/token_store.dart';

final tokenStoreProvider = Provider<TokenStore>((ref) => SecureTokenStore());
final baseUrlProvider = Provider<String>((ref) => AppConfig.apiBaseUrl);
final pushServiceProvider = Provider<PushService>((ref) => const NoopPushService());

/// Samo za testove: podmetanje mock HTTP adaptera (interceptori ostaju stvarni).
final httpAdapterProvider = Provider<HttpClientAdapter?>((ref) => null);

/// Dio sa auth interceptorom. 401 na zasticenim pozivima = istekla sesija -> prijava.
final dioProvider = Provider<Dio>((ref) {
  final dio = Dio(BaseOptions(
    baseUrl: ref.watch(baseUrlProvider),
    connectTimeout: const Duration(seconds: 15),
    receiveTimeout: const Duration(seconds: 20),
    headers: {'Accept': 'application/json'},
  ));
  final adapter = ref.watch(httpAdapterProvider);
  if (adapter != null) dio.httpClientAdapter = adapter;
  dio.interceptors.add(InterceptorsWrapper(
    onRequest: (options, handler) async {
      final token = await ref.read(tokenStoreProvider).readToken();
      if (token != null) options.headers['Authorization'] = 'Bearer $token';
      handler.next(options);
    },
    onError: (e, handler) {
      final isLogin = e.requestOptions.path.startsWith('/api/staff/token');
      if (e.response?.statusCode == 401 && !isLogin) {
        ref.read(authProvider.notifier).sessionExpired();
      }
      handler.next(e);
    },
  ));
  return dio;
});

final apiProvider = Provider<StaffApi>((ref) => StaffApi(ref.watch(dioProvider)));

enum AuthStatus { unknown, unauthenticated, authenticated }

class AuthState {
  const AuthState(this.status, {this.expired = false});
  final AuthStatus status;
  final bool expired;
}

class AuthController extends Notifier<AuthState> {
  @override
  AuthState build() {
    _bootstrap();
    return const AuthState(AuthStatus.unknown);
  }

  Future<void> _bootstrap() async {
    final token = await ref.read(tokenStoreProvider).readToken();
    state = AuthState(token == null ? AuthStatus.unauthenticated : AuthStatus.authenticated);
  }

  Future<void> completeLogin(String token) async {
    await ref.read(tokenStoreProvider).writeToken(token);
    state = const AuthState(AuthStatus.authenticated);
    if (AppConfig.pushEnabled) {
      try {
        await ref.read(pushServiceProvider).register();
      } catch (_) {/* push nikad ne smije blokirati prijavu */}
    }
  }

  Future<void> sessionExpired() async {
    if (state.status != AuthStatus.authenticated) return;
    await _wipe();
    state = const AuthState(AuthStatus.unauthenticated, expired: true);
  }

  /// Odjava: best-effort opoziv tokena na serveru, lokalno brisanje uvijek.
  Future<void> logout() async {
    try {
      if (AppConfig.pushEnabled) await ref.read(pushServiceProvider).unregister();
      await ref.read(apiProvider).logout();
    } catch (_) {/* lokalna odjava se svejedno provodi */}
    await _wipe();
    state = const AuthState(AuthStatus.unauthenticated);
  }

  Future<void> _wipe() async {
    await ref.read(tokenStoreProvider).clear();
    ref.invalidate(selectedOrgProvider);
    ref.invalidate(scheduleDateProvider);
    ref.invalidate(selectedLocationProvider);
    ref.invalidate(onlyMineProvider);
  }
}

final authProvider = NotifierProvider<AuthController, AuthState>(AuthController.new);

final engagementsProvider = FutureProvider.autoDispose<List<Engagement>>((ref) async {
  final auth = ref.watch(authProvider);
  if (auth.status != AuthStatus.authenticated) return const [];
  return ref.watch(apiProvider).engagements();
});

/// Organizacija koju je korisnik izabrao (persistira se u secure storage).
class SelectedOrg extends Notifier<String?> {
  @override
  String? build() {
    ref.read(tokenStoreProvider).readOrganizationId().then((v) {
      if (v != null && state == null) state = v;
    });
    return null;
  }

  void select(String? id) {
    state = id;
    ref.read(tokenStoreProvider).writeOrganizationId(id);
  }
}

final selectedOrgProvider = NotifierProvider<SelectedOrg, String?>(SelectedOrg.new);

/// Efektivna organizacija: izabrana (ako je jos clan), ili jedina dostupna.
final activeOrgProvider = Provider<Engagement?>((ref) {
  final list = ref.watch(engagementsProvider).valueOrNull ?? const <Engagement>[];
  final sel = ref.watch(selectedOrgProvider);
  for (final e in list) {
    if (e.organizationId == sel) return e;
  }
  return list.length == 1 ? list.first : null;
});

String _orgId(Ref ref) {
  final org = ref.watch(activeOrgProvider);
  if (org == null) throw ApiException(ApiErrorKind.notFound);
  return org.organizationId;
}

final scheduleDateProvider = StateProvider<DateTime>((ref) => DateTime.now());
final selectedLocationProvider = StateProvider<String?>((ref) => null);
final onlyMineProvider = StateProvider<bool>((ref) => false);

final locationsProvider = FutureProvider.autoDispose<List<StaffLocation>>((ref) {
  return ref.watch(apiProvider).locations(_orgId(ref));
});

String formatDate(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

final scheduleProvider = FutureProvider.autoDispose<ScheduleDay>((ref) {
  final org = _orgId(ref);
  final date = ref.watch(scheduleDateProvider);
  final loc = ref.watch(selectedLocationProvider);
  final mine = ref.watch(onlyMineProvider);
  return ref.watch(apiProvider).appointments(org, date: formatDate(date), locationId: loc, mine: mine);
});

final clientSearchProvider = StateProvider<String>((ref) => '');

final clientDetailProvider = FutureProvider.autoDispose.family<ClientSummary, String>((ref, id) {
  return ref.watch(apiProvider).client(_orgId(ref), id);
});

final blocksProvider = FutureProvider.autoDispose<List<TimeBlock>>((ref) {
  return ref.watch(apiProvider).blocks(_orgId(ref));
});

/// Id organizacije za akcije (potvrda/otkaz/unos blokade) izvan `watch` konteksta.
String currentOrgId(WidgetRef ref) {
  final org = ref.read(activeOrgProvider);
  if (org == null) throw ApiException(ApiErrorKind.notFound);
  return org.organizationId;
}
