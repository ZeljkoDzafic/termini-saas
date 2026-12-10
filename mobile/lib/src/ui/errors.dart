import '../../l10n/app_localizations.dart';
import '../api/api_exception.dart';

/// Pretvara gresku u lokalizovanu poruku. Serverske `message` vrijednosti
/// (`cannot_confirm`, `slot_unavailable`, ...) mapiraju se na prevedene tekstove.
String errorMessage(AppLocalizations l, Object e) {
  if (e is! ApiException) return l.errGeneric;
  switch (e.code) {
    case 'cannot_confirm':
      return l.errCannotConfirm;
    case 'no_engagement':
      return l.errNoEngagement;
    case 'slot_unavailable':
      return l.errSlotUnavailable;
    case 'cannot_cancel':
      return l.errCannotCancel;
  }
  return switch (e.kind) {
    ApiErrorKind.network => l.errNetwork,
    ApiErrorKind.server => l.errServer,
    ApiErrorKind.forbidden => l.errForbidden,
    ApiErrorKind.notFound => l.errNotFound,
    ApiErrorKind.tooManyRequests => l.errTooMany,
    ApiErrorKind.validation || ApiErrorKind.conflict => _validation(l, e),
    ApiErrorKind.unauthorized => l.sessionExpired,
    ApiErrorKind.unknown => l.errGeneric,
  };
}

String _validation(AppLocalizations l, ApiException e) {
  for (final msgs in e.fieldErrors.values) {
    if (msgs.isNotEmpty) return msgs.first;
  }
  return l.errValidation;
}
