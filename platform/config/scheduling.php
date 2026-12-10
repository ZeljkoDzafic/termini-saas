<?php

declare(strict_types=1);

/**
 * T306 — parametri podsjetnika za termine (FR-008). Izdvojeno iz koda po istom obrascu kao
 * config/triage.php: operativni tim mijenja prozor/kanale bez izmjene PHP koda.
 */
return [

    'reminders' => [

        /*
         * Prozor unaprijed u minutama: potvrdjeni termini ciji pocetak pada unutar
         * [sada, sada + window_minutes) dobijaju podsjetnik pri sljedecem pokretanju
         * komande `appointments:send-reminders`. Default 1440 = 24h.
         */
        'window_minutes' => (int) env('SCHEDULING_REMINDER_WINDOW_MINUTES', 1440),

        /*
         * Identifikator sablona poruke koji se upisuje u notification_log.template_key.
         * NIKAD sadrzaj poruke — notification_log cuva samo metapodatke (T1204, AGENTS.md
         * pravilo 7); sam tekst poruke zivi kod provajdera/template sistema, ne u bazi.
         */
        'template_key' => 'appointment_reminder_24h',

        /*
         * FR-008: SMS i email su obavezni kanali (uvijek ukljuceni, nisu podesivi ovdje);
         * WhatsApp je opcion kanal i ukljucuje se ovim flagom.
         */
        'whatsapp_enabled' => (bool) env('SCHEDULING_REMINDER_WHATSAPP_ENABLED', false),
    ],

    'waitlist' => [

        /*
         * Koliko minuta klijent sa liste cekanja ima da prihvati ponudu oslobodjenog termina
         * (ili do pocetka termina, sto je ranije). Po isteku se termin nudi sljedecem.
         */
        'offer_minutes' => (int) env('SCHEDULING_WAITLIST_OFFER_MINUTES', 120),
    ],
];
