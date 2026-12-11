// ignore: unused_import
import 'package:intl/intl.dart' as intl;
import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Serbian (`sr`).
class AppLocalizationsSr extends AppLocalizations {
  AppLocalizationsSr([String locale = 'sr']) : super(locale);

  @override
  String get appName => 'NađiTermin Biznis';

  @override
  String get loginTitle => 'Prijava';

  @override
  String get loginSubtitle => 'Prijavite se nalogom osoblja.';

  @override
  String get email => 'E-pošta';

  @override
  String get password => 'Lozinka';

  @override
  String get signIn => 'Prijavi se';

  @override
  String serverLabel(String host) {
    return 'Server: $host';
  }

  @override
  String get otpTitle => 'Potvrda prijave';

  @override
  String get otpHint => 'Unesite kod koji ste dobili.';

  @override
  String get otpCode => 'Kod';

  @override
  String get verify => 'Potvrdi';

  @override
  String get back => 'Nazad';

  @override
  String get invalidCredentials => 'Pogrešna e-pošta ili lozinka.';

  @override
  String get invalidCode => 'Pogrešan ili istekao kod.';

  @override
  String get sessionExpired => 'Sesija je istekla. Prijavite se ponovo.';

  @override
  String get fieldRequired => 'Obavezno polje';

  @override
  String get chooseOrgTitle => 'Izaberite organizaciju';

  @override
  String get chooseOrgEmpty => 'Vaš nalog nema aktivnu organizaciju.';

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
  String get navAccount => 'Nalog';

  @override
  String get today => 'Danas';

  @override
  String get pickDate => 'Izaberi datum';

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
  String get statusRequested => 'Zahtev';

  @override
  String get statusHeld => 'Zadržan';

  @override
  String get statusConfirmed => 'Potvrđen';

  @override
  String get statusCheckedIn => 'Prijavljen';

  @override
  String get statusInProgress => 'U toku';

  @override
  String get statusCompleted => 'Završen';

  @override
  String get statusCancelled => 'Otkazan';

  @override
  String get appointmentDetail => 'Detalji termina';

  @override
  String get time => 'Vreme';

  @override
  String get service => 'Usluga';

  @override
  String get provider => 'Pružalac';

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
  String get cancelDialogBody => 'Ova radnja se ne može poništiti.';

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
  String get errNoEngagement => 'Pružalac nema angažman na ovoj lokaciji.';

  @override
  String get errSlotUnavailable => 'Termin više nije slobodan.';

  @override
  String get errCannotCancel => 'Termin se ne može otkazati.';

  @override
  String get errForbidden => 'Nemate pravo na ovu radnju.';

  @override
  String get errNotFound => 'Traženi podatak nije pronađen.';

  @override
  String get errNetwork => 'Nema veze sa serverom. Proverite internet.';

  @override
  String get errServer => 'Greška na serveru. Pokušajte kasnije.';

  @override
  String get errValidation => 'Podaci nisu ispravni.';

  @override
  String get errTooMany => 'Previše pokušaja. Sačekajte malo.';

  @override
  String get errGeneric => 'Došlo je do greške.';

  @override
  String get retry => 'Pokušaj ponovo';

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
  String get clientAlertsTitle => 'Rezime napomena';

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
  String get noteOptional => 'Napomena (opciono)';

  @override
  String get save => 'Sačuvaj';

  @override
  String get blockSaved => 'Blokada je sačuvana.';

  @override
  String get blockSavedClipped =>
      'Blokada je sačuvana, ali je prilagođena angažmanu.';

  @override
  String get endBeforeStart => 'Kraj mora biti posle početka.';

  @override
  String get settingsTitle => 'Nalog';

  @override
  String get organization => 'Organizacija';

  @override
  String get switchOrg => 'Promeni organizaciju';

  @override
  String get signOut => 'Odjavi se';

  @override
  String get signOutConfirm => 'Odjaviti se?';

  @override
  String get deleteAccount => 'Obriši nalog';

  @override
  String deleteAccountBody(int days, String phrase) {
    return 'Brisanje naloga je trajno. Nalog se anonimizuje nakon $days dana, a u tom roku zahtev možete otkazati. Za potvrdu upišite $phrase.';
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
  String get deleteAccountWrongPhrase => 'Upisana reč nije tačna.';

  @override
  String get deleteAccountFailed =>
      'Brisanje naloga nije uspelo. Pokušajte ponovo.';

  @override
  String get deleteAccountConfirmButton => 'Obriši';
}
