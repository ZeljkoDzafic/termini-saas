import 'package:dio/dio.dart';

import 'api_exception.dart';
import 'models.dart';

/// Tanki klijent za `/api/staff/*`. Prima gotov [Dio] (baseUrl + auth interceptor se
/// postavljaju u `buildDio`), pa se u testovima moze podmetnuti mock adapter.
class StaffApi {
  StaffApi(this._dio);

  final Dio _dio;

  Future<Map<String, dynamic>> _json(Future<Response<dynamic>> Function() call) async {
    try {
      final r = await call();
      final d = r.data;
      return d is Map ? Map<String, dynamic>.from(d) : <String, dynamic>{};
    } on DioException catch (e) {
      throw mapDioError(e);
    }
  }

  static ApiException mapDioError(DioException e) {
    final res = e.response;
    if (res != null) return ApiException.fromStatus(res.statusCode, res.data);
    return ApiException(ApiErrorKind.network);
  }

  Future<LoginResult> login(String email, String password, {String deviceName = 'NađiTermin Biznis'}) async {
    final j = await _json(() => _dio.post('/api/staff/token',
        data: {'email': email, 'password': password, 'device_name': deviceName}));
    return LoginResult.fromJson(j);
  }

  Future<LoginResult> verifyOtp(String loginToken, String code, {String deviceName = 'NađiTermin Biznis'}) async {
    final j = await _json(() => _dio.post('/api/staff/token/verify',
        data: {'login_token': loginToken, 'code': code, 'device_name': deviceName}));
    return LoginResult.fromJson(j);
  }

  Future<void> logout() async {
    await _json(() => _dio.delete('/api/staff/token'));
  }

  /// Brisanje naloga iz aplikacije (Play): stanje, zahtjev (uz upisanu frazu) i otkazivanje zakazanog brisanja.
  Future<AccountDeletion> deletionStatus() async =>
      AccountDeletion.fromJson(await _json(() => _dio.get('/api/staff/account/deletion')));

  Future<AccountDeletion> requestDeletion(String confirmation) async => AccountDeletion.fromJson(
      await _json(() => _dio.post('/api/staff/account/deletion', data: {'confirmation': confirmation})));

  Future<AccountDeletion> cancelDeletion() async =>
      AccountDeletion.fromJson(await _json(() => _dio.delete('/api/staff/account/deletion')));

  Future<List<Engagement>> engagements() async {
    final j = await _json(() => _dio.get('/api/staff/engagements'));
    return [for (final e in (j['data'] as List? ?? const [])) Engagement.fromJson(Map<String, dynamic>.from(e as Map))];
  }

  Future<List<StaffLocation>> locations(String organizationId) async {
    final j = await _json(() => _dio.get('/api/staff/locations', queryParameters: {'organization_id': organizationId}));
    return [for (final e in (j['data'] as List? ?? const [])) StaffLocation.fromJson(Map<String, dynamic>.from(e as Map))];
  }

  Future<ScheduleDay> appointments(
    String organizationId, {
    required String date,
    String? locationId,
    bool mine = false,
  }) async {
    final j = await _json(() => _dio.get('/api/staff/appointments', queryParameters: {
          'organization_id': organizationId,
          'date': date,
          if (locationId != null) 'location_id': locationId,
          if (mine) 'mine': 1,
        }));
    return ScheduleDay.fromJson(j);
  }

  Future<void> confirmAppointment(String organizationId, String id) async {
    await _json(() => _dio.post('/api/staff/appointments/$id/confirm', data: {'organization_id': organizationId}));
  }

  Future<void> cancelAppointment(String organizationId, String id) async {
    await _json(() => _dio.post('/api/staff/appointments/$id/cancel', data: {'organization_id': organizationId}));
  }

  Future<ClientPage> clients(String organizationId, {String? search, int page = 1}) async {
    final j = await _json(() => _dio.get('/api/staff/patients', queryParameters: {
          'organization_id': organizationId,
          if (search != null && search.trim().isNotEmpty) 'search': search.trim(),
          if (page > 1) 'page': page,
        }));
    return ClientPage.fromJson(j);
  }

  Future<ClientSummary> client(String organizationId, String record) async {
    final j = await _json(() => _dio.get('/api/staff/patients/$record', queryParameters: {'organization_id': organizationId}));
    return ClientSummary.fromJson(Map<String, dynamic>.from(j['data'] as Map));
  }

  Future<List<TimeBlock>> blocks(String organizationId) async {
    final j = await _json(() => _dio.get('/api/staff/blocks', queryParameters: {'organization_id': organizationId}));
    return [for (final e in (j['data'] as List? ?? const [])) TimeBlock.fromJson(Map<String, dynamic>.from(e as Map))];
  }

  Future<BlockCreateResult> createBlock(
    String organizationId, {
    required DateTime startsAt,
    required DateTime endsAt,
    String type = 'other',
    String? note,
  }) async {
    final j = await _json(() => _dio.post('/api/staff/blocks', data: {
          'organization_id': organizationId,
          'starts_at': startsAt.toUtc().toIso8601String(),
          'ends_at': endsAt.toUtc().toIso8601String(),
          'type': type,
          if (note != null && note.trim().isNotEmpty) 'note': note.trim(),
        }));
    return BlockCreateResult.fromJson(j);
  }

  /// Push token uredjaja. Server vraca 404 dok `mobile.push_enabled` nije ukljucen.
  Future<void> registerDevice({required String platform, required String token}) async {
    await _json(() => _dio.post('/api/staff/devices', data: {'platform': platform, 'token': token}));
  }

  Future<void> unregisterDevice(String token) async {
    await _json(() => _dio.delete('/api/staff/devices', data: {'token': token}));
  }
}
