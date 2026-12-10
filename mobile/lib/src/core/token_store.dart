import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Apstrakcija nad sigurnim spremistem (Android Keystore / iOS Keychain).
abstract class TokenStore {
  Future<String?> readToken();
  Future<void> writeToken(String token);
  Future<String?> readOrganizationId();
  Future<void> writeOrganizationId(String? id);
  Future<void> clear();
}

class SecureTokenStore implements TokenStore {
  SecureTokenStore([FlutterSecureStorage? storage])
      : _s = storage ?? const FlutterSecureStorage(aOptions: AndroidOptions(encryptedSharedPreferences: true));

  final FlutterSecureStorage _s;
  static const _kToken = 'staff_token';
  static const _kOrg = 'staff_org';

  @override
  Future<String?> readToken() => _s.read(key: _kToken);
  @override
  Future<void> writeToken(String token) => _s.write(key: _kToken, value: token);
  @override
  Future<String?> readOrganizationId() => _s.read(key: _kOrg);
  @override
  Future<void> writeOrganizationId(String? id) =>
      id == null ? _s.delete(key: _kOrg) : _s.write(key: _kOrg, value: id);
  @override
  Future<void> clear() async {
    await _s.delete(key: _kToken);
    await _s.delete(key: _kOrg);
  }
}

class MemoryTokenStore implements TokenStore {
  String? token;
  String? org;
  @override
  Future<String?> readToken() async => token;
  @override
  Future<void> writeToken(String t) async => token = t;
  @override
  Future<String?> readOrganizationId() async => org;
  @override
  Future<void> writeOrganizationId(String? id) async => org = id;
  @override
  Future<void> clear() async {
    token = null;
    org = null;
  }
}
