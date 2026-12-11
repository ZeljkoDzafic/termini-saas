// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Macedonian (`mk`).
class AppLocalizationsMk extends AppLocalizations {
  AppLocalizationsMk([String locale = 'mk']) : super(locale);

  @override
  String get appName => 'Термини Бизнис';

  @override
  String get loginTitle => 'Најава';

  @override
  String get loginSubtitle => 'Најавете се со сметка на персоналот.';

  @override
  String get email => 'Е-пошта';

  @override
  String get password => 'Лозинка';

  @override
  String get signIn => 'Најави се';

  @override
  String serverLabel(String host) {
    return 'Сервер: $host';
  }

  @override
  String get otpTitle => 'Потврда на најавата';

  @override
  String get otpHint => 'Внесете го кодот што го добивте.';

  @override
  String get otpCode => 'Код';

  @override
  String get verify => 'Потврди';

  @override
  String get back => 'Назад';

  @override
  String get invalidCredentials => 'Погрешна е-пошта или лозинка.';

  @override
  String get invalidCode => 'Погрешен или истечен код.';

  @override
  String get sessionExpired => 'Сесијата истече. Најавете се повторно.';

  @override
  String get fieldRequired => 'Задолжително поле';

  @override
  String get chooseOrgTitle => 'Изберете организација';

  @override
  String get chooseOrgEmpty => 'Вашата сметка нема активна организација.';

  @override
  String roleLabel(String role) {
    return 'Улога: $role';
  }

  @override
  String get navSchedule => 'Распоред';

  @override
  String get navClients => 'Клиенти';

  @override
  String get navBlocks => 'Блокади';

  @override
  String get navAccount => 'Сметка';

  @override
  String get today => 'Денес';

  @override
  String get pickDate => 'Избери датум';

  @override
  String get location => 'Локација';

  @override
  String get onlyMine => 'Само мои';

  @override
  String get scheduleEmpty => 'Нема термини за овој ден.';

  @override
  String get noLocations => 'Нема достапни локации.';

  @override
  String get unnamedClient => 'Клиент без име';

  @override
  String get statusRequested => 'Барање';

  @override
  String get statusHeld => 'Задржан';

  @override
  String get statusConfirmed => 'Потврден';

  @override
  String get statusCheckedIn => 'Пријавен';

  @override
  String get statusInProgress => 'Во тек';

  @override
  String get statusCompleted => 'Завршен';

  @override
  String get statusCancelled => 'Откажан';

  @override
  String get appointmentDetail => 'Детали за терминот';

  @override
  String get time => 'Време';

  @override
  String get service => 'Услуга';

  @override
  String get provider => 'Давател';

  @override
  String get client => 'Клиент';

  @override
  String get status => 'Статус';

  @override
  String alertsCount(int count) {
    return 'Белешки: $count';
  }

  @override
  String get criticalAlert => 'Има критична белешка';

  @override
  String get openClient => 'Преглед на клиентот';

  @override
  String get confirmAppointment => 'Потврди термин';

  @override
  String get cancelAppointment => 'Откажи термин';

  @override
  String get confirmDialogTitle => 'Да се потврди терминот?';

  @override
  String get confirmDialogBody => 'Терминот ќе биде потврден.';

  @override
  String get cancelDialogTitle => 'Да се откаже терминот?';

  @override
  String get cancelDialogBody => 'Ова дејство не може да се поништи.';

  @override
  String get dismiss => 'Откажи се';

  @override
  String get proceed => 'Да, продолжи';

  @override
  String get confirmedOk => 'Терминот е потврден.';

  @override
  String get cancelledOk => 'Терминот е откажан.';

  @override
  String get errCannotConfirm => 'Терминот не може да се потврди.';

  @override
  String get errNoEngagement => 'Давателот нема ангажман на оваа локација.';

  @override
  String get errSlotUnavailable => 'Терминот повеќе не е слободен.';

  @override
  String get errCannotCancel => 'Терминот не може да се откаже.';

  @override
  String get errForbidden => 'Немате дозвола за ова дејство.';

  @override
  String get errNotFound => 'Бараниот податок не е пронајден.';

  @override
  String get errNetwork => 'Нема врска со серверот. Проверете го интернетот.';

  @override
  String get errServer => 'Грешка на серверот. Обидете се подоцна.';

  @override
  String get errValidation => 'Податоците не се исправни.';

  @override
  String get errTooMany => 'Премногу обиди. Почекајте малку.';

  @override
  String get errGeneric => 'Настана грешка.';

  @override
  String get retry => 'Обиди се повторно';

  @override
  String get clientsTitle => 'Клиенти';

  @override
  String get searchHint => 'Пребарување по број на картон';

  @override
  String get clientsEmpty => 'Нема резултати.';

  @override
  String recordNumber(String number) {
    return 'Број на картон: $number';
  }

  @override
  String get clientDetail => 'Преглед на клиентот';

  @override
  String get clientAlertsTitle => 'Резиме на белешки';

  @override
  String get clientNoAlerts => 'Нема белешки.';

  @override
  String get loadMore => 'Вчитај уште';

  @override
  String get blocksTitle => 'Блокади на време';

  @override
  String get blocksEmpty => 'Нема претстојни блокади.';

  @override
  String get addBlock => 'Нова блокада';

  @override
  String get blockType => 'Вид';

  @override
  String get typeAnnualLeave => 'Годишен одмор';

  @override
  String get typeSick => 'Боледување';

  @override
  String get typeTraining => 'Обука';

  @override
  String get typeOther => 'Друго';

  @override
  String get startsAt => 'Почеток';

  @override
  String get endsAt => 'Крај';

  @override
  String get noteOptional => 'Белешка (опционално)';

  @override
  String get save => 'Зачувај';

  @override
  String get blockSaved => 'Блокадата е зачувана.';

  @override
  String get blockSavedClipped =>
      'Блокадата е зачувана, но е прилагодена на ангажманот.';

  @override
  String get endBeforeStart => 'Крајот мора да биде по почетокот.';

  @override
  String get settingsTitle => 'Сметка';

  @override
  String get organization => 'Организација';

  @override
  String get switchOrg => 'Промени организација';

  @override
  String get signOut => 'Одјави се';

  @override
  String get signOutConfirm => 'Да се одјавите?';

  @override
  String get deleteAccount => 'Избриши сметка';

  @override
  String deleteAccountBody(int days, String phrase) {
    return 'Бришењето на сметката е трајно. Сметката се анонимизира по $days дена, а во тој рок барањето можете да го откажете. За потврда внесете $phrase.';
  }

  @override
  String deleteAccountPhraseHint(String phrase) {
    return 'Внесете $phrase';
  }

  @override
  String deleteAccountScheduled(String date) {
    return 'Бришењето е закажано за $date.';
  }

  @override
  String get deleteAccountCancel => 'Откажи бришење';

  @override
  String get deleteAccountBlockedUpcoming =>
      'Бришењето не е можно додека имате претстојни термини.';

  @override
  String get deleteAccountBlockedSubscription =>
      'Бришењето не е можно додека имате активна платена претплата.';

  @override
  String get deleteAccountWrongPhrase => 'Внесениот збор не е точен.';

  @override
  String get deleteAccountFailed =>
      'Бришењето на сметката не успеа. Обидете се повторно.';

  @override
  String get deleteAccountConfirmButton => 'Избриши';
}
