// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for English (`en`).
class AppLocalizationsEn extends AppLocalizations {
  AppLocalizationsEn([String locale = 'en']) : super(locale);

  @override
  String get appName => 'NađiTermin Business';

  @override
  String get loginTitle => 'Sign in';

  @override
  String get loginSubtitle => 'Sign in with your staff account.';

  @override
  String get email => 'Email';

  @override
  String get password => 'Password';

  @override
  String get signIn => 'Sign in';

  @override
  String serverLabel(String host) {
    return 'Server: $host';
  }

  @override
  String get otpTitle => 'Verify sign-in';

  @override
  String get otpHint => 'Enter the code you received.';

  @override
  String get otpCode => 'Code';

  @override
  String get verify => 'Verify';

  @override
  String get back => 'Back';

  @override
  String get invalidCredentials => 'Wrong email or password.';

  @override
  String get invalidCode => 'Wrong or expired code.';

  @override
  String get sessionExpired => 'Your session expired. Please sign in again.';

  @override
  String get fieldRequired => 'Required field';

  @override
  String get chooseOrgTitle => 'Choose organization';

  @override
  String get chooseOrgEmpty => 'Your account has no active organization.';

  @override
  String roleLabel(String role) {
    return 'Role: $role';
  }

  @override
  String get navSchedule => 'Schedule';

  @override
  String get navClients => 'Clients';

  @override
  String get navBlocks => 'Blocks';

  @override
  String get navAccount => 'Account';

  @override
  String get today => 'Today';

  @override
  String get pickDate => 'Pick a date';

  @override
  String get location => 'Location';

  @override
  String get onlyMine => 'Only mine';

  @override
  String get scheduleEmpty => 'No appointments for this day.';

  @override
  String get noLocations => 'No locations available.';

  @override
  String get unnamedClient => 'Unnamed client';

  @override
  String get statusRequested => 'Requested';

  @override
  String get statusHeld => 'Held';

  @override
  String get statusConfirmed => 'Confirmed';

  @override
  String get statusCheckedIn => 'Checked in';

  @override
  String get statusInProgress => 'In progress';

  @override
  String get statusCompleted => 'Completed';

  @override
  String get statusCancelled => 'Cancelled';

  @override
  String get appointmentDetail => 'Appointment details';

  @override
  String get time => 'Time';

  @override
  String get service => 'Service';

  @override
  String get provider => 'Provider';

  @override
  String get client => 'Client';

  @override
  String get status => 'Status';

  @override
  String alertsCount(int count) {
    return 'Notes: $count';
  }

  @override
  String get criticalAlert => 'Has a critical note';

  @override
  String get openClient => 'View client';

  @override
  String get confirmAppointment => 'Confirm appointment';

  @override
  String get cancelAppointment => 'Cancel appointment';

  @override
  String get confirmDialogTitle => 'Confirm this appointment?';

  @override
  String get confirmDialogBody => 'The appointment will be confirmed.';

  @override
  String get cancelDialogTitle => 'Cancel this appointment?';

  @override
  String get cancelDialogBody => 'This action cannot be undone.';

  @override
  String get dismiss => 'Dismiss';

  @override
  String get proceed => 'Yes, proceed';

  @override
  String get confirmedOk => 'Appointment confirmed.';

  @override
  String get cancelledOk => 'Appointment cancelled.';

  @override
  String get errCannotConfirm => 'This appointment cannot be confirmed.';

  @override
  String get errNoEngagement =>
      'The provider has no engagement at this location.';

  @override
  String get errSlotUnavailable => 'The time slot is no longer available.';

  @override
  String get errCannotCancel => 'This appointment cannot be cancelled.';

  @override
  String get errForbidden => 'You do not have permission for this action.';

  @override
  String get errNotFound => 'The requested item was not found.';

  @override
  String get errNetwork => 'Cannot reach the server. Check your connection.';

  @override
  String get errServer => 'Server error. Please try again later.';

  @override
  String get errValidation => 'The data is not valid.';

  @override
  String get errTooMany => 'Too many attempts. Please wait a moment.';

  @override
  String get errGeneric => 'Something went wrong.';

  @override
  String get retry => 'Retry';

  @override
  String get clientsTitle => 'Clients';

  @override
  String get searchHint => 'Search by record number';

  @override
  String get clientsEmpty => 'No results.';

  @override
  String recordNumber(String number) {
    return 'Record no.: $number';
  }

  @override
  String get clientDetail => 'Client overview';

  @override
  String get clientAlertsTitle => 'Notes summary';

  @override
  String get clientNoAlerts => 'No notes.';

  @override
  String get loadMore => 'Load more';

  @override
  String get blocksTitle => 'Time blocks';

  @override
  String get blocksEmpty => 'No upcoming blocks.';

  @override
  String get addBlock => 'New block';

  @override
  String get blockType => 'Type';

  @override
  String get typeAnnualLeave => 'Annual leave';

  @override
  String get typeSick => 'Sick leave';

  @override
  String get typeTraining => 'Training';

  @override
  String get typeOther => 'Other';

  @override
  String get startsAt => 'Start';

  @override
  String get endsAt => 'End';

  @override
  String get noteOptional => 'Note (optional)';

  @override
  String get save => 'Save';

  @override
  String get blockSaved => 'Block saved.';

  @override
  String get blockSavedClipped =>
      'Block saved, but adjusted to your engagement.';

  @override
  String get endBeforeStart => 'End must be after start.';

  @override
  String get settingsTitle => 'Account';

  @override
  String get organization => 'Organization';

  @override
  String get switchOrg => 'Switch organization';

  @override
  String get signOut => 'Sign out';

  @override
  String get signOutConfirm => 'Sign out?';

  @override
  String get deleteAccount => 'Delete account';

  @override
  String deleteAccountBody(int days, String phrase) {
    return 'Deleting your account is permanent. The account is anonymised after $days days, and you can cancel the request during that time. Type $phrase to confirm.';
  }

  @override
  String deleteAccountPhraseHint(String phrase) {
    return 'Type $phrase';
  }

  @override
  String deleteAccountScheduled(String date) {
    return 'Deletion is scheduled for $date.';
  }

  @override
  String get deleteAccountCancel => 'Cancel deletion';

  @override
  String get deleteAccountBlockedUpcoming =>
      'Deletion is not possible while you have upcoming appointments.';

  @override
  String get deleteAccountBlockedSubscription =>
      'Deletion is not possible while you have an active paid subscription.';

  @override
  String get deleteAccountWrongPhrase => 'The word you typed is not correct.';

  @override
  String get deleteAccountFailed =>
      'Could not delete the account. Please try again.';

  @override
  String get deleteAccountConfirmButton => 'Delete';
}
