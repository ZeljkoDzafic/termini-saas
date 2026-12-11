import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/intl.dart' as intl;

import 'app_localizations_bs.dart';
import 'app_localizations_en.dart';
import 'app_localizations_hr.dart';
import 'app_localizations_mk.dart';
import 'app_localizations_sl.dart';
import 'app_localizations_sr.dart';

// ignore_for_file: type=lint

/// Callers can lookup localized strings with an instance of AppLocalizations
/// returned by `AppLocalizations.of(context)`.
///
/// Applications need to include `AppLocalizations.delegate()` in their app's
/// `localizationDelegates` list, and the locales they support in the app's
/// `supportedLocales` list. For example:
///
/// ```dart
/// import 'l10n/app_localizations.dart';
///
/// return MaterialApp(
///   localizationsDelegates: AppLocalizations.localizationsDelegates,
///   supportedLocales: AppLocalizations.supportedLocales,
///   home: MyApplicationHome(),
/// );
/// ```
///
/// ## Update pubspec.yaml
///
/// Please make sure to update your pubspec.yaml to include the following
/// packages:
///
/// ```yaml
/// dependencies:
///   # Internationalization support.
///   flutter_localizations:
///     sdk: flutter
///   intl: any # Use the pinned version from flutter_localizations
///
///   # Rest of dependencies
/// ```
///
/// ## iOS Applications
///
/// iOS applications define key application metadata, including supported
/// locales, in an Info.plist file that is built into the application bundle.
/// To configure the locales supported by your app, you’ll need to edit this
/// file.
///
/// First, open your project’s ios/Runner.xcworkspace Xcode workspace file.
/// Then, in the Project Navigator, open the Info.plist file under the Runner
/// project’s Runner folder.
///
/// Next, select the Information Property List item, select Add Item from the
/// Editor menu, then select Localizations from the pop-up menu.
///
/// Select and expand the newly-created Localizations item then, for each
/// locale your application supports, add a new item and select the locale
/// you wish to add from the pop-up menu in the Value field. This list should
/// be consistent with the languages listed in the AppLocalizations.supportedLocales
/// property.
abstract class AppLocalizations {
  AppLocalizations(String locale)
      : localeName = intl.Intl.canonicalizedLocale(locale.toString());

  final String localeName;

  static AppLocalizations of(BuildContext context) {
    return Localizations.of<AppLocalizations>(context, AppLocalizations)!;
  }

  static const LocalizationsDelegate<AppLocalizations> delegate =
      _AppLocalizationsDelegate();

  /// A list of this localizations delegate along with the default localizations
  /// delegates.
  ///
  /// Returns a list of localizations delegates containing this delegate along with
  /// GlobalMaterialLocalizations.delegate, GlobalCupertinoLocalizations.delegate,
  /// and GlobalWidgetsLocalizations.delegate.
  ///
  /// Additional delegates can be added by appending to this list in
  /// MaterialApp. This list does not have to be used at all if a custom list
  /// of delegates is preferred or required.
  static const List<LocalizationsDelegate<dynamic>> localizationsDelegates =
      <LocalizationsDelegate<dynamic>>[
    delegate,
    GlobalMaterialLocalizations.delegate,
    GlobalCupertinoLocalizations.delegate,
    GlobalWidgetsLocalizations.delegate,
  ];

  /// A list of this localizations delegate's supported locales.
  static const List<Locale> supportedLocales = <Locale>[
    Locale('bs'),
    Locale('en'),
    Locale('hr'),
    Locale('mk'),
    Locale('sl'),
    Locale('sr')
  ];

  /// No description provided for @appName.
  ///
  /// In bs, this message translates to:
  /// **'NađiTermin Biznis'**
  String get appName;

  /// No description provided for @loginTitle.
  ///
  /// In bs, this message translates to:
  /// **'Prijava'**
  String get loginTitle;

  /// No description provided for @loginSubtitle.
  ///
  /// In bs, this message translates to:
  /// **'Prijavite se računom osoblja.'**
  String get loginSubtitle;

  /// No description provided for @email.
  ///
  /// In bs, this message translates to:
  /// **'E-mail'**
  String get email;

  /// No description provided for @password.
  ///
  /// In bs, this message translates to:
  /// **'Lozinka'**
  String get password;

  /// No description provided for @signIn.
  ///
  /// In bs, this message translates to:
  /// **'Prijavi se'**
  String get signIn;

  /// No description provided for @serverLabel.
  ///
  /// In bs, this message translates to:
  /// **'Server: {host}'**
  String serverLabel(String host);

  /// No description provided for @otpTitle.
  ///
  /// In bs, this message translates to:
  /// **'Potvrda prijave'**
  String get otpTitle;

  /// No description provided for @otpHint.
  ///
  /// In bs, this message translates to:
  /// **'Unesite kod koji ste dobili.'**
  String get otpHint;

  /// No description provided for @otpCode.
  ///
  /// In bs, this message translates to:
  /// **'Kod'**
  String get otpCode;

  /// No description provided for @verify.
  ///
  /// In bs, this message translates to:
  /// **'Potvrdi'**
  String get verify;

  /// No description provided for @back.
  ///
  /// In bs, this message translates to:
  /// **'Nazad'**
  String get back;

  /// No description provided for @invalidCredentials.
  ///
  /// In bs, this message translates to:
  /// **'Pogrešan e-mail ili lozinka.'**
  String get invalidCredentials;

  /// No description provided for @invalidCode.
  ///
  /// In bs, this message translates to:
  /// **'Pogrešan ili istekao kod.'**
  String get invalidCode;

  /// No description provided for @sessionExpired.
  ///
  /// In bs, this message translates to:
  /// **'Sesija je istekla. Prijavite se ponovo.'**
  String get sessionExpired;

  /// No description provided for @fieldRequired.
  ///
  /// In bs, this message translates to:
  /// **'Obavezno polje'**
  String get fieldRequired;

  /// No description provided for @chooseOrgTitle.
  ///
  /// In bs, this message translates to:
  /// **'Izaberite organizaciju'**
  String get chooseOrgTitle;

  /// No description provided for @chooseOrgEmpty.
  ///
  /// In bs, this message translates to:
  /// **'Vaš račun nema aktivnu organizaciju.'**
  String get chooseOrgEmpty;

  /// No description provided for @roleLabel.
  ///
  /// In bs, this message translates to:
  /// **'Uloga: {role}'**
  String roleLabel(String role);

  /// No description provided for @navSchedule.
  ///
  /// In bs, this message translates to:
  /// **'Raspored'**
  String get navSchedule;

  /// No description provided for @navClients.
  ///
  /// In bs, this message translates to:
  /// **'Klijenti'**
  String get navClients;

  /// No description provided for @navBlocks.
  ///
  /// In bs, this message translates to:
  /// **'Blokade'**
  String get navBlocks;

  /// No description provided for @navAccount.
  ///
  /// In bs, this message translates to:
  /// **'Račun'**
  String get navAccount;

  /// No description provided for @today.
  ///
  /// In bs, this message translates to:
  /// **'Danas'**
  String get today;

  /// No description provided for @pickDate.
  ///
  /// In bs, this message translates to:
  /// **'Odaberi datum'**
  String get pickDate;

  /// No description provided for @location.
  ///
  /// In bs, this message translates to:
  /// **'Lokacija'**
  String get location;

  /// No description provided for @onlyMine.
  ///
  /// In bs, this message translates to:
  /// **'Samo moji'**
  String get onlyMine;

  /// No description provided for @scheduleEmpty.
  ///
  /// In bs, this message translates to:
  /// **'Nema termina za ovaj dan.'**
  String get scheduleEmpty;

  /// No description provided for @noLocations.
  ///
  /// In bs, this message translates to:
  /// **'Nema dostupnih lokacija.'**
  String get noLocations;

  /// No description provided for @unnamedClient.
  ///
  /// In bs, this message translates to:
  /// **'Klijent bez imena'**
  String get unnamedClient;

  /// No description provided for @statusRequested.
  ///
  /// In bs, this message translates to:
  /// **'Zahtjev'**
  String get statusRequested;

  /// No description provided for @statusHeld.
  ///
  /// In bs, this message translates to:
  /// **'Zadržan'**
  String get statusHeld;

  /// No description provided for @statusConfirmed.
  ///
  /// In bs, this message translates to:
  /// **'Potvrđen'**
  String get statusConfirmed;

  /// No description provided for @statusCheckedIn.
  ///
  /// In bs, this message translates to:
  /// **'Prijavljen'**
  String get statusCheckedIn;

  /// No description provided for @statusInProgress.
  ///
  /// In bs, this message translates to:
  /// **'U toku'**
  String get statusInProgress;

  /// No description provided for @statusCompleted.
  ///
  /// In bs, this message translates to:
  /// **'Završen'**
  String get statusCompleted;

  /// No description provided for @statusCancelled.
  ///
  /// In bs, this message translates to:
  /// **'Otkazan'**
  String get statusCancelled;

  /// No description provided for @appointmentDetail.
  ///
  /// In bs, this message translates to:
  /// **'Detalji termina'**
  String get appointmentDetail;

  /// No description provided for @time.
  ///
  /// In bs, this message translates to:
  /// **'Vrijeme'**
  String get time;

  /// No description provided for @service.
  ///
  /// In bs, this message translates to:
  /// **'Usluga'**
  String get service;

  /// No description provided for @provider.
  ///
  /// In bs, this message translates to:
  /// **'Pružalac'**
  String get provider;

  /// No description provided for @client.
  ///
  /// In bs, this message translates to:
  /// **'Klijent'**
  String get client;

  /// No description provided for @status.
  ///
  /// In bs, this message translates to:
  /// **'Status'**
  String get status;

  /// No description provided for @alertsCount.
  ///
  /// In bs, this message translates to:
  /// **'Napomene: {count}'**
  String alertsCount(int count);

  /// No description provided for @criticalAlert.
  ///
  /// In bs, this message translates to:
  /// **'Ima kritičnu napomenu'**
  String get criticalAlert;

  /// No description provided for @openClient.
  ///
  /// In bs, this message translates to:
  /// **'Pregled klijenta'**
  String get openClient;

  /// No description provided for @confirmAppointment.
  ///
  /// In bs, this message translates to:
  /// **'Potvrdi termin'**
  String get confirmAppointment;

  /// No description provided for @cancelAppointment.
  ///
  /// In bs, this message translates to:
  /// **'Otkaži termin'**
  String get cancelAppointment;

  /// No description provided for @confirmDialogTitle.
  ///
  /// In bs, this message translates to:
  /// **'Potvrditi termin?'**
  String get confirmDialogTitle;

  /// No description provided for @confirmDialogBody.
  ///
  /// In bs, this message translates to:
  /// **'Termin će biti potvrđen.'**
  String get confirmDialogBody;

  /// No description provided for @cancelDialogTitle.
  ///
  /// In bs, this message translates to:
  /// **'Otkazati termin?'**
  String get cancelDialogTitle;

  /// No description provided for @cancelDialogBody.
  ///
  /// In bs, this message translates to:
  /// **'Ova radnja se ne može poništiti.'**
  String get cancelDialogBody;

  /// No description provided for @dismiss.
  ///
  /// In bs, this message translates to:
  /// **'Odustani'**
  String get dismiss;

  /// No description provided for @proceed.
  ///
  /// In bs, this message translates to:
  /// **'Da, nastavi'**
  String get proceed;

  /// No description provided for @confirmedOk.
  ///
  /// In bs, this message translates to:
  /// **'Termin je potvrđen.'**
  String get confirmedOk;

  /// No description provided for @cancelledOk.
  ///
  /// In bs, this message translates to:
  /// **'Termin je otkazan.'**
  String get cancelledOk;

  /// No description provided for @errCannotConfirm.
  ///
  /// In bs, this message translates to:
  /// **'Termin se ne može potvrditi.'**
  String get errCannotConfirm;

  /// No description provided for @errNoEngagement.
  ///
  /// In bs, this message translates to:
  /// **'Pružalac nema angažman na ovoj lokaciji.'**
  String get errNoEngagement;

  /// No description provided for @errSlotUnavailable.
  ///
  /// In bs, this message translates to:
  /// **'Termin više nije slobodan.'**
  String get errSlotUnavailable;

  /// No description provided for @errCannotCancel.
  ///
  /// In bs, this message translates to:
  /// **'Termin se ne može otkazati.'**
  String get errCannotCancel;

  /// No description provided for @errForbidden.
  ///
  /// In bs, this message translates to:
  /// **'Nemate pravo na ovu radnju.'**
  String get errForbidden;

  /// No description provided for @errNotFound.
  ///
  /// In bs, this message translates to:
  /// **'Traženi podatak nije pronađen.'**
  String get errNotFound;

  /// No description provided for @errNetwork.
  ///
  /// In bs, this message translates to:
  /// **'Nema veze sa serverom. Provjerite internet.'**
  String get errNetwork;

  /// No description provided for @errServer.
  ///
  /// In bs, this message translates to:
  /// **'Greška na serveru. Pokušajte kasnije.'**
  String get errServer;

  /// No description provided for @errValidation.
  ///
  /// In bs, this message translates to:
  /// **'Podaci nisu ispravni.'**
  String get errValidation;

  /// No description provided for @errTooMany.
  ///
  /// In bs, this message translates to:
  /// **'Previše pokušaja. Sačekajte malo.'**
  String get errTooMany;

  /// No description provided for @errGeneric.
  ///
  /// In bs, this message translates to:
  /// **'Došlo je do greške.'**
  String get errGeneric;

  /// No description provided for @retry.
  ///
  /// In bs, this message translates to:
  /// **'Pokušaj ponovo'**
  String get retry;

  /// No description provided for @clientsTitle.
  ///
  /// In bs, this message translates to:
  /// **'Klijenti'**
  String get clientsTitle;

  /// No description provided for @searchHint.
  ///
  /// In bs, this message translates to:
  /// **'Pretraga po broju kartona'**
  String get searchHint;

  /// No description provided for @clientsEmpty.
  ///
  /// In bs, this message translates to:
  /// **'Nema rezultata.'**
  String get clientsEmpty;

  /// No description provided for @recordNumber.
  ///
  /// In bs, this message translates to:
  /// **'Broj kartona: {number}'**
  String recordNumber(String number);

  /// No description provided for @clientDetail.
  ///
  /// In bs, this message translates to:
  /// **'Pregled klijenta'**
  String get clientDetail;

  /// No description provided for @clientAlertsTitle.
  ///
  /// In bs, this message translates to:
  /// **'Sažetak napomena'**
  String get clientAlertsTitle;

  /// No description provided for @clientNoAlerts.
  ///
  /// In bs, this message translates to:
  /// **'Nema napomena.'**
  String get clientNoAlerts;

  /// No description provided for @loadMore.
  ///
  /// In bs, this message translates to:
  /// **'Učitaj još'**
  String get loadMore;

  /// No description provided for @blocksTitle.
  ///
  /// In bs, this message translates to:
  /// **'Blokade vremena'**
  String get blocksTitle;

  /// No description provided for @blocksEmpty.
  ///
  /// In bs, this message translates to:
  /// **'Nema nadolazećih blokada.'**
  String get blocksEmpty;

  /// No description provided for @addBlock.
  ///
  /// In bs, this message translates to:
  /// **'Nova blokada'**
  String get addBlock;

  /// No description provided for @blockType.
  ///
  /// In bs, this message translates to:
  /// **'Vrsta'**
  String get blockType;

  /// No description provided for @typeAnnualLeave.
  ///
  /// In bs, this message translates to:
  /// **'Godišnji odmor'**
  String get typeAnnualLeave;

  /// No description provided for @typeSick.
  ///
  /// In bs, this message translates to:
  /// **'Bolovanje'**
  String get typeSick;

  /// No description provided for @typeTraining.
  ///
  /// In bs, this message translates to:
  /// **'Edukacija'**
  String get typeTraining;

  /// No description provided for @typeOther.
  ///
  /// In bs, this message translates to:
  /// **'Ostalo'**
  String get typeOther;

  /// No description provided for @startsAt.
  ///
  /// In bs, this message translates to:
  /// **'Početak'**
  String get startsAt;

  /// No description provided for @endsAt.
  ///
  /// In bs, this message translates to:
  /// **'Kraj'**
  String get endsAt;

  /// No description provided for @noteOptional.
  ///
  /// In bs, this message translates to:
  /// **'Napomena (opcionalno)'**
  String get noteOptional;

  /// No description provided for @save.
  ///
  /// In bs, this message translates to:
  /// **'Sačuvaj'**
  String get save;

  /// No description provided for @blockSaved.
  ///
  /// In bs, this message translates to:
  /// **'Blokada je sačuvana.'**
  String get blockSaved;

  /// No description provided for @blockSavedClipped.
  ///
  /// In bs, this message translates to:
  /// **'Blokada je sačuvana, ali je prilagođena angažmanu.'**
  String get blockSavedClipped;

  /// No description provided for @endBeforeStart.
  ///
  /// In bs, this message translates to:
  /// **'Kraj mora biti poslije početka.'**
  String get endBeforeStart;

  /// No description provided for @settingsTitle.
  ///
  /// In bs, this message translates to:
  /// **'Račun'**
  String get settingsTitle;

  /// No description provided for @organization.
  ///
  /// In bs, this message translates to:
  /// **'Organizacija'**
  String get organization;

  /// No description provided for @switchOrg.
  ///
  /// In bs, this message translates to:
  /// **'Promijeni organizaciju'**
  String get switchOrg;

  /// No description provided for @signOut.
  ///
  /// In bs, this message translates to:
  /// **'Odjavi se'**
  String get signOut;

  /// No description provided for @signOutConfirm.
  ///
  /// In bs, this message translates to:
  /// **'Odjaviti se?'**
  String get signOutConfirm;

  /// No description provided for @deleteAccount.
  ///
  /// In bs, this message translates to:
  /// **'Obriši račun'**
  String get deleteAccount;

  /// No description provided for @deleteAccountBody.
  ///
  /// In bs, this message translates to:
  /// **'Brisanje računa je trajno. Račun se anonimizira nakon {days} dana, a u tom roku zahtjev možete otkazati. Za potvrdu upišite {phrase}.'**
  String deleteAccountBody(int days, String phrase);

  /// No description provided for @deleteAccountPhraseHint.
  ///
  /// In bs, this message translates to:
  /// **'Upišite {phrase}'**
  String deleteAccountPhraseHint(String phrase);

  /// No description provided for @deleteAccountScheduled.
  ///
  /// In bs, this message translates to:
  /// **'Brisanje je zakazano za {date}.'**
  String deleteAccountScheduled(String date);

  /// No description provided for @deleteAccountCancel.
  ///
  /// In bs, this message translates to:
  /// **'Otkaži brisanje'**
  String get deleteAccountCancel;

  /// No description provided for @deleteAccountBlockedUpcoming.
  ///
  /// In bs, this message translates to:
  /// **'Brisanje nije moguće dok imate nadolazeće termine.'**
  String get deleteAccountBlockedUpcoming;

  /// No description provided for @deleteAccountBlockedSubscription.
  ///
  /// In bs, this message translates to:
  /// **'Brisanje nije moguće dok imate aktivnu plaćenu pretplatu.'**
  String get deleteAccountBlockedSubscription;

  /// No description provided for @deleteAccountWrongPhrase.
  ///
  /// In bs, this message translates to:
  /// **'Upisana riječ nije tačna.'**
  String get deleteAccountWrongPhrase;

  /// No description provided for @deleteAccountFailed.
  ///
  /// In bs, this message translates to:
  /// **'Brisanje računa nije uspjelo. Pokušajte ponovo.'**
  String get deleteAccountFailed;

  /// No description provided for @deleteAccountConfirmButton.
  ///
  /// In bs, this message translates to:
  /// **'Obriši'**
  String get deleteAccountConfirmButton;
}

class _AppLocalizationsDelegate
    extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  Future<AppLocalizations> load(Locale locale) {
    return SynchronousFuture<AppLocalizations>(lookupAppLocalizations(locale));
  }

  @override
  bool isSupported(Locale locale) => <String>[
        'bs',
        'en',
        'hr',
        'mk',
        'sl',
        'sr'
      ].contains(locale.languageCode);

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}

AppLocalizations lookupAppLocalizations(Locale locale) {
  // Lookup logic when only language code is specified.
  switch (locale.languageCode) {
    case 'bs':
      return AppLocalizationsBs();
    case 'en':
      return AppLocalizationsEn();
    case 'hr':
      return AppLocalizationsHr();
    case 'mk':
      return AppLocalizationsMk();
    case 'sl':
      return AppLocalizationsSl();
    case 'sr':
      return AppLocalizationsSr();
  }

  throw FlutterError(
      'AppLocalizations.delegate failed to load unsupported locale "$locale". This is likely '
      'an issue with the localizations generation tool. Please file an issue '
      'on GitHub with a reproducible sample app and the gen-l10n configuration '
      'that was used.');
}
