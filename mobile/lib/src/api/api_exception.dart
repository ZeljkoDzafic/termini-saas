enum ApiErrorKind {
  unauthorized,
  forbidden,
  notFound,
  validation,
  conflict,
  tooManyRequests,
  network,
  server,
  unknown,
}

/// Greska API-ja. `code` je `message` iz odgovora (npr. `cannot_confirm`, `slot_unavailable`),
/// `fieldErrors` je Laravel `errors` mapa za 422 validaciju.
class ApiException implements Exception {
  ApiException(this.kind, {this.code, this.statusCode, this.fieldErrors = const {}});

  final ApiErrorKind kind;
  final String? code;
  final int? statusCode;
  final Map<String, List<String>> fieldErrors;

  static ApiException fromStatus(int? status, Object? body) {
    String? code;
    var fields = <String, List<String>>{};
    if (body is Map) {
      final m = body['message'];
      if (m is String) code = m;
      final errors = body['errors'];
      if (errors is Map) {
        fields = {
          for (final e in errors.entries)
            e.key.toString(): [
              if (e.value is List) ...(e.value as List).map((x) => x.toString()),
              if (e.value is String) e.value as String,
            ],
        };
      }
    }
    final kind = switch (status) {
      401 => ApiErrorKind.unauthorized,
      403 => ApiErrorKind.forbidden,
      404 => ApiErrorKind.notFound,
      409 => ApiErrorKind.conflict,
      422 => ApiErrorKind.validation,
      429 => ApiErrorKind.tooManyRequests,
      final s? when s >= 500 => ApiErrorKind.server,
      _ => ApiErrorKind.unknown,
    };
    return ApiException(kind, code: code, statusCode: status, fieldErrors: fields);
  }

  @override
  String toString() => 'ApiException($kind, code: $code, status: $statusCode)';
}
