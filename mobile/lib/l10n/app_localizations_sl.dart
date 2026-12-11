// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Slovenian (`sl`).
class AppLocalizationsSl extends AppLocalizations {
  AppLocalizationsSl([String locale = 'sl']) : super(locale);

  @override
  String get appName => 'NađiTermin Biznis';

  @override
  String get loginTitle => 'Prijava';

  @override
  String get loginSubtitle => 'Prijavite se z računom osebja.';

  @override
  String get email => 'E-pošta';

  @override
  String get password => 'Geslo';

  @override
  String get signIn => 'Prijava';

  @override
  String serverLabel(String host) {
    return 'Strežnik: $host';
  }

  @override
  String get otpTitle => 'Potrditev prijave';

  @override
  String get otpHint => 'Vnesite prejeto kodo.';

  @override
  String get otpCode => 'Koda';

  @override
  String get verify => 'Potrdi';

  @override
  String get back => 'Nazaj';

  @override
  String get invalidCredentials => 'Napačna e-pošta ali geslo.';

  @override
  String get invalidCode => 'Napačna ali potekla koda.';

  @override
  String get sessionExpired => 'Seja je potekla. Prijavite se znova.';

  @override
  String get fieldRequired => 'Obvezno polje';

  @override
  String get chooseOrgTitle => 'Izberite organizacijo';

  @override
  String get chooseOrgEmpty => 'Vaš račun nima aktivne organizacije.';

  @override
  String roleLabel(String role) {
    return 'Vloga: $role';
  }

  @override
  String get navSchedule => 'Urnik';

  @override
  String get navClients => 'Stranke';

  @override
  String get navBlocks => 'Blokade';

  @override
  String get navAccount => 'Račun';

  @override
  String get today => 'Danes';

  @override
  String get pickDate => 'Izberi datum';

  @override
  String get location => 'Lokacija';

  @override
  String get onlyMine => 'Samo moji';

  @override
  String get scheduleEmpty => 'Za ta dan ni terminov.';

  @override
  String get noLocations => 'Ni razpoložljivih lokacij.';

  @override
  String get unnamedClient => 'Stranka brez imena';

  @override
  String get statusRequested => 'Zahteva';

  @override
  String get statusHeld => 'Zadržan';

  @override
  String get statusConfirmed => 'Potrjen';

  @override
  String get statusCheckedIn => 'Prijavljen';

  @override
  String get statusInProgress => 'V teku';

  @override
  String get statusCompleted => 'Zaključen';

  @override
  String get statusCancelled => 'Preklican';

  @override
  String get appointmentDetail => 'Podrobnosti termina';

  @override
  String get time => 'Čas';

  @override
  String get service => 'Storitev';

  @override
  String get provider => 'Izvajalec';

  @override
  String get client => 'Stranka';

  @override
  String get status => 'Stanje';

  @override
  String alertsCount(int count) {
    return 'Opombe: $count';
  }

  @override
  String get criticalAlert => 'Ima kritično opombo';

  @override
  String get openClient => 'Pregled stranke';

  @override
  String get confirmAppointment => 'Potrdi termin';

  @override
  String get cancelAppointment => 'Prekliči termin';

  @override
  String get confirmDialogTitle => 'Potrdim termin?';

  @override
  String get confirmDialogBody => 'Termin bo potrjen.';

  @override
  String get cancelDialogTitle => 'Prekličem termin?';

  @override
  String get cancelDialogBody => 'Tega dejanja ni mogoče razveljaviti.';

  @override
  String get dismiss => 'Prekliči';

  @override
  String get proceed => 'Da, nadaljuj';

  @override
  String get confirmedOk => 'Termin je potrjen.';

  @override
  String get cancelledOk => 'Termin je preklican.';

  @override
  String get errCannotConfirm => 'Termina ni mogoče potrditi.';

  @override
  String get errNoEngagement => 'Izvajalec nima angažmaja na tej lokaciji.';

  @override
  String get errSlotUnavailable => 'Termin ni več prost.';

  @override
  String get errCannotCancel => 'Termina ni mogoče preklicati.';

  @override
  String get errForbidden => 'Za to dejanje nimate pravice.';

  @override
  String get errNotFound => 'Iskanega podatka ni mogoče najti.';

  @override
  String get errNetwork => 'Ni povezave s strežnikom. Preverite internet.';

  @override
  String get errServer => 'Napaka strežnika. Poskusite pozneje.';

  @override
  String get errValidation => 'Podatki niso veljavni.';

  @override
  String get errTooMany => 'Preveč poskusov. Počakajte.';

  @override
  String get errGeneric => 'Prišlo je do napake.';

  @override
  String get retry => 'Poskusi znova';

  @override
  String get clientsTitle => 'Stranke';

  @override
  String get searchHint => 'Iskanje po številki kartona';

  @override
  String get clientsEmpty => 'Ni rezultatov.';

  @override
  String recordNumber(String number) {
    return 'Številka kartona: $number';
  }

  @override
  String get clientDetail => 'Pregled stranke';

  @override
  String get clientAlertsTitle => 'Povzetek opomb';

  @override
  String get clientNoAlerts => 'Ni opomb.';

  @override
  String get loadMore => 'Naloži več';

  @override
  String get blocksTitle => 'Blokade časa';

  @override
  String get blocksEmpty => 'Ni prihajajočih blokad.';

  @override
  String get addBlock => 'Nova blokada';

  @override
  String get blockType => 'Vrsta';

  @override
  String get typeAnnualLeave => 'Letni dopust';

  @override
  String get typeSick => 'Bolniška';

  @override
  String get typeTraining => 'Izobraževanje';

  @override
  String get typeOther => 'Drugo';

  @override
  String get startsAt => 'Začetek';

  @override
  String get endsAt => 'Konec';

  @override
  String get noteOptional => 'Opomba (neobvezno)';

  @override
  String get save => 'Shrani';

  @override
  String get blockSaved => 'Blokada je shranjena.';

  @override
  String get blockSavedClipped =>
      'Blokada je shranjena, vendar prilagojena angažmaju.';

  @override
  String get endBeforeStart => 'Konec mora biti po začetku.';

  @override
  String get settingsTitle => 'Račun';

  @override
  String get organization => 'Organizacija';

  @override
  String get switchOrg => 'Zamenjaj organizacijo';

  @override
  String get signOut => 'Odjava';

  @override
  String get signOutConfirm => 'Se odjavim?';

  @override
  String get deleteAccount => 'Izbriši račun';

  @override
  String deleteAccountBody(int days, String phrase) {
    return 'Brisanje računa je trajno. Račun se anonimizira po $days dneh, v tem roku pa zahtevek lahko prekličete. Za potrditev vnesite $phrase.';
  }

  @override
  String deleteAccountPhraseHint(String phrase) {
    return 'Vnesite $phrase';
  }

  @override
  String deleteAccountScheduled(String date) {
    return 'Brisanje je načrtovano za $date.';
  }

  @override
  String get deleteAccountCancel => 'Prekliči brisanje';

  @override
  String get deleteAccountBlockedUpcoming =>
      'Brisanje ni mogoče, dokler imate prihajajoče termine.';

  @override
  String get deleteAccountBlockedSubscription =>
      'Brisanje ni mogoče, dokler imate aktivno plačljivo naročnino.';

  @override
  String get deleteAccountWrongPhrase => 'Vnesena beseda ni pravilna.';

  @override
  String get deleteAccountFailed =>
      'Brisanje računa ni uspelo. Poskusite znova.';

  @override
  String get deleteAccountConfirmButton => 'Izbriši';
}
