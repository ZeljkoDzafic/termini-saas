<?php

declare(strict_types=1);

/**
 * Tekst poruka koje idu PACIJENTU (SMS/Telegram/Viber/WhatsApp). Odvojeno od `ui.php` jer ovo
 * nije tekst interfejsa nego sadrzaj poruke koja izlazi kroz treceg procesora.
 *
 * SKUP KLJUCEVA MORA BITI IDENTICAN U SVIH 7 FAJLOVA (bs, sr, sr-Cyrl, hr, sl, mk, en) —
 * dokazuje tests/Feature/Notifications/ReminderLocalizationTest.
 *
 * STA OVDJE NE SMIJE UCI (AGENTS.md pravilo 7, komentar u ReminderMessageComposer): ime
 * pacijenta, opis simptoma, trijazni sazetak, naziv usluge ili procedure. SMS se vidi na
 * zakljucanom ekranu i moze ga procitati bilo ko sa telefonom u ruci — poruka nosi samo vrijeme
 * i naziv ordinacije (javan podatak iz direktorijuma).
 *
 * `:time` i `:practice` su Laravel placeholderi; njihov REDOSLIJED u tekstu je slobodan, ali kod
 * WhatsApp-a pozicioni parametri sablona ({{1}} = vrijeme, {{2}} = ordinacija) moraju ostati
 * kako su odobreni kod Mete — vidi ReminderMessageComposer.
 */
return [
    'appointment_reminder' => 'Podsjetnik: imate stomatološki termin :time. Ako ne možete doći, molimo otkažite na vrijeme.',
    'appointment_reminder_with_practice' => 'Podsjetnik: imate stomatološki termin :time (:practice). Ako ne možete doći, molimo otkažite na vrijeme.',

    // Link za potvrdu/otkaz u podsjetniku (spec 002 PX-14)
    'appointment_respond' => 'Potvrdite ili otkažite: :url',

    // Poziv na kontrolu (spec 002 PX-20): samo ordinacija i link na javni profil, bez klinickih podataka.
    'recall_invite' => 'Vrijeme je za kontrolu u ordinaciji :practice. Zakažite termin: :url',
    // Poslije posjete: zahvalnica i link za ocjenu (bez vrste zahvata, pravilo 7).
    'post_visit' => 'Hvala što ste bili u ordinaciji :practice. Kako je prošlo? Ocjena za 10 sekundi: :url',
];
