/// Konfiguracija aplikacije (build-time).
///
/// Server se zadaje kroz `--dart-define=API_BASE_URL=https://...` (bez zavrsnog `/api`).
class AppConfig {
  const AppConfig._();

  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://termini.example',
  );

  /// Push obavijesti su ISKLJUCENE po defaultu (nema Firebase zavisnosti). Vidi `push_service.dart`.
  static const bool pushEnabled = false;
}
