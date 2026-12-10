/// Apstrakcija push obavijesti. Push je u ovoj verziji ISKLJUCEN (`AppConfig.pushEnabled=false`):
/// nema Firebase zavisnosti ni `google-services.json`.
///
/// TODO(push): kad se ukljuci server flag `mobile.push_enabled`:
///  1. dodati `firebase_core` + `firebase_messaging`, `google-services.json` (Android) i APNs (iOS);
///  2. implementirati [PushService] (dobiti FCM token, pozvati `StaffApi.registerDevice`,
///     pri odjavi `StaffApi.unregisterDevice`);
///  3. zamijeniti [NoopPushService] u `pushServiceProvider`, postaviti `AppConfig.pushEnabled=true`;
///  4. ažurirati Data safety odgovore u PLAY-CHECKLIST.md (identifikatori uredjaja).
abstract class PushService {
  /// Registruje uredjaj nakon prijave (no-op kad je push iskljucen).
  Future<void> register();

  /// Odjavljuje uredjaj prije brisanja tokena sesije.
  Future<void> unregister();
}

class NoopPushService implements PushService {
  const NoopPushService();
  @override
  Future<void> register() async {}
  @override
  Future<void> unregister() async {}
}
