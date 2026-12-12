// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Croatian (`hr`).
class AppLocalizationsHr extends AppLocalizations {
  AppLocalizationsHr([String locale = 'hr']) : super(locale);

  @override
  String get appName => 'NađiTermin Biznis';

  @override
  String get loginTitle => 'Prijava';

  @override
  String get loginSubtitle => 'Prijavite se računom osoblja.';

  @override
  String get email => 'E-pošta';

  @override
  String get password => 'Lozinka';

  @override
  String get signIn => 'Prijavi se';

  @override
  String serverLabel(String host) {
    return 'Poslužitelj: $host';
  }

  @override
  String get otpTitle => 'Potvrda prijave';

  @override
  String get otpHint => 'Unesite kod koji ste primili.';

  @override
  String get otpCode => 'Kod';

  @override
  String get verify => 'Potvrdi';

  @override
  String get back => 'Natrag';

  @override
  String get invalidCredentials => 'Pogrešna e-pošta ili lozinka.';

  @override
  String get invalidCode => 'Pogrešan ili istekao kod.';

  @override
  String get sessionExpired => 'Sesija je istekla. Prijavite se ponovno.';

  @override
  String get fieldRequired => 'Obavezno polje';

  @override
  String get chooseOrgTitle => 'Odaberite organizaciju';

  @override
  String get chooseOrgEmpty => 'Vaš račun nema aktivnu organizaciju.';

  @override
  String roleLabel(String role) {
    return 'Uloga: $role';
  }

  @override
  String get navSchedule => 'Raspored';

  @override
  String get navClients => 'Klijenti';

  @override
  String get navBlocks => 'Blokade';

  @override
  String get navAccount => 'Račun';

  @override
  String get today => 'Danas';

  @override
  String get pickDate => 'Odaberi datum';

  @override
  String get location => 'Lokacija';

  @override
  String get onlyMine => 'Samo moji';

  @override
  String get scheduleEmpty => 'Nema termina za ovaj dan.';

  @override
  String get noLocations => 'Nema dostupnih lokacija.';

  @override
  String get unnamedClient => 'Klijent bez imena';

  @override
  String get statusRequested => 'Zahtjev';

  @override
  String get statusHeld => 'Zadržan';

  @override
  String get statusConfirmed => 'Potvrđen';

  @override
  String get statusCheckedIn => 'Prijavljen';

  @override
  String get statusInProgress => 'U tijeku';

  @override
  String get statusCompleted => 'Završen';

  @override
  String get statusCancelled => 'Otkazan';

  @override
  String get appointmentDetail => 'Detalji termina';

  @override
  String get time => 'Vrijeme';

  @override
  String get service => 'Usluga';

  @override
  String get provider => 'Pružatelj';

  @override
  String get client => 'Klijent';

  @override
  String get status => 'Status';

  @override
  String alertsCount(int count) {
    return 'Napomene: $count';
  }

  @override
  String get criticalAlert => 'Ima kritičnu napomenu';

  @override
  String get openClient => 'Pregled klijenta';

  @override
  String get confirmAppointment => 'Potvrdi termin';

  @override
  String get cancelAppointment => 'Otkaži termin';

  @override
  String get confirmDialogTitle => 'Potvrditi termin?';

  @override
  String get confirmDialogBody => 'Termin će biti potvrđen.';

  @override
  String get cancelDialogTitle => 'Otkazati termin?';

  @override
  String get cancelDialogBody => 'Ova se radnja ne može poništiti.';

  @override
  String get dismiss => 'Odustani';

  @override
  String get proceed => 'Da, nastavi';

  @override
  String get confirmedOk => 'Termin je potvrđen.';

  @override
  String get cancelledOk => 'Termin je otkazan.';

  @override
  String get errCannotConfirm => 'Termin se ne može potvrditi.';

  @override
  String get errNoEngagement => 'Pružatelj nema angažman na ovoj lokaciji.';

  @override
  String get errSlotUnavailable => 'Termin više nije slobodan.';

  @override
  String get errCannotCancel => 'Termin se ne može otkazati.';

  @override
  String get errForbidden => 'Nemate pravo na ovu radnju.';

  @override
  String get errNotFound => 'Traženi podatak nije pronađen.';

  @override
  String get errNetwork => 'Nema veze s poslužiteljem. Provjerite internet.';

  @override
  String get errServer => 'Pogreška na poslužitelju. Pokušajte kasnije.';

  @override
  String get errValidation => 'Podaci nisu ispravni.';

  @override
  String get errTooMany => 'Previše pokušaja. Pričekajte malo.';

  @override
  String get errGeneric => 'Došlo je do pogreške.';

  @override
  String get retry => 'Pokušaj ponovno';

  @override
  String get clientsTitle => 'Klijenti';

  @override
  String get searchHint => 'Pretraga po broju kartona';

  @override
  String get clientsEmpty => 'Nema rezultata.';

  @override
  String recordNumber(String number) {
    return 'Broj kartona: $number';
  }

  @override
  String get clientDetail => 'Pregled klijenta';

  @override
  String get clientAlertsTitle => 'Sažetak napomena';

  @override
  String get clientNoAlerts => 'Nema napomena.';

  @override
  String get loadMore => 'Učitaj još';

  @override
  String get blocksTitle => 'Blokade vremena';

  @override
  String get blocksEmpty => 'Nema nadolazećih blokada.';

  @override
  String get addBlock => 'Nova blokada';

  @override
  String get blockType => 'Vrsta';

  @override
  String get typeAnnualLeave => 'Godišnji odmor';

  @override
  String get typeSick => 'Bolovanje';

  @override
  String get typeTraining => 'Edukacija';

  @override
  String get typeOther => 'Ostalo';

  @override
  String get startsAt => 'Početak';

  @override
  String get endsAt => 'Kraj';

  @override
  String get noteOptional => 'Napomena (neobavezno)';

  @override
  String get save => 'Spremi';

  @override
  String get blockSaved => 'Blokada je spremljena.';

  @override
  String get blockSavedClipped =>
      'Blokada je spremljena, ali je prilagođena angažmanu.';

  @override
  String get endBeforeStart => 'Kraj mora biti nakon početka.';

  @override
  String get settingsTitle => 'Račun';

  @override
  String get organization => 'Organizacija';

  @override
  String get switchOrg => 'Promijeni organizaciju';

  @override
  String get signOut => 'Odjavi se';

  @override
  String get signOutConfirm => 'Odjaviti se?';

  @override
  String get deleteAccount => 'Izbriši račun';

  @override
  String deleteAccountBody(int days, String phrase) {
    return 'Brisanje računa je trajno. Račun se anonimizira nakon $days dana, a u tom roku zahtjev možete otkazati. Za potvrdu upišite $phrase.';
  }

  @override
  String deleteAccountPhraseHint(String phrase) {
    return 'Upišite $phrase';
  }

  @override
  String deleteAccountScheduled(String date) {
    return 'Brisanje je zakazano za $date.';
  }

  @override
  String get deleteAccountCancel => 'Otkaži brisanje';

  @override
  String get deleteAccountBlockedUpcoming =>
      'Brisanje nije moguće dok imate nadolazeće termine.';

  @override
  String get deleteAccountBlockedSubscription =>
      'Brisanje nije moguće dok imate aktivnu plaćenu pretplatu.';

  @override
  String get deleteAccountWrongPhrase => 'Upisana riječ nije točna.';

  @override
  String get deleteAccountFailed =>
      'Brisanje računa nije uspjelo. Pokušajte ponovno.';

  @override
  String get deleteAccountConfirmButton => 'Izbriši';
}
