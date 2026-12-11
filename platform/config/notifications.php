<?php

declare(strict_types=1);

/**
 * Messaging kanali i kaskada (App\Domain\Notifications). Izdvojeno iz koda po istom obrascu kao
 * config/triage.php i config/scheduling.php: operativni tim mijenja redoslijed kanala i kredencijale
 * bez izmjene PHP koda.
 *
 * PRODUKTNA ODLUKA (2026-08-03): OTT kanali su PRIMARNI, SMS je fallback. U regionu messaging
 * aplikacije imaju vecu penetraciju od SMS-a, a cijena po poruci je drasticno niza — Telegram je
 * besplatan i bez odobrenja, Viber i WhatsApp se placaju po poruci ali su visestruko jeftiniji od
 * SMS-a, dok je SMS najskuplji ali radi bez interneta i bez aplikacije.
 *
 * SIGNAL JE RAZMATRAN I ODBACEN (ista odluka): nema zvanican business/bulk API i namjerno ga ne
 * nudi, jedini put je self-hostan `signal-cli` (npr. `signal-cli-rest-api` kontejner) sa dedicated
 * registrovanim brojem, a Signal ToS je restriktivan prema automatizovanom/komercijalnom slanju —
 * nije prihvatljiv rizik za produkciju. Zbog toga `signal` NEMA case u App\Enums\NotificationChannel
 * niti vrijednost u `notification_log.channel` CHECK constraintu; svaki upis bi pukao na bazi.
 * Ne dodavati bez pravnog pregleda.
 *
 * NIJEDAN KREDENCIJAL NIJE U KODU — sve iskljucivo kroz env(). Bez env varijabli kanal ostaje
 * NEKONFIGURISAN, a nekonfigurisan kanal po ugovoru interfejsa (App\Domain\Notifications\
 * MessagingChannel) NE SMIJE napraviti mrezni poziv; zato CI/test okruzenje ne salje nista vani.
 *
 * SVAKI ukljucen kanal je TRECI PROCESOR licnih podataka (broj telefona/chat_id pacijenta + cinjenica
 * da ima termin) i trazi potpisan DPA i zaseban unos u docs/security/DPIA.md § Records of Processing
 * PRIJE prve poruke — `enabled=true` bez tog unosa je povreda registra obrade, ne samo konfiguracija.
 */
$defaultCascadeOrder = 'telegram,viber,whatsapp,sms';
$cascadeOrder = env('NOTIFICATIONS_CASCADE_ORDER', $defaultCascadeOrder);

return [

    'cascade' => [

        /*
         * Redoslijed probavanja. Prvi uspjeh zaustavlja kaskadu; kanal koji je iskljucen,
         * nekonfigurisan ili za koji pacijent nema identifikator/opt-in se preskace BEZ pokusaja.
         * Kljucevi su vrijednosti App\Enums\NotificationChannel.
         */
        'order' => array_values(array_filter(
            array_map('trim', explode(',', is_string($cascadeOrder) ? $cascadeOrder : $defaultCascadeOrder)),
            static fn (string $key): bool => $key !== '',
        )),

        /*
         * Zahtjev za KOJIM kanalom pokrece cijelu kaskadu (App\Domain\Notifications\
         * CascadingReminderChannel). AppointmentReminderService trazi slanje po kanalu (sms + email
         * obavezno, whatsapp opcion); da kaskada ne bi odgovorila na svaki od tih zahtjeva i poslala
         * pacijentu dvije-tri poruke za isti termin, kaskadu pokrece SAMO `sms` — jedini kanal koji
         * FR-008 ne dozvoljava iskljuciti, dakle jedina garantovana ulazna tacka. Ostali zahtjevi
         * (email, push) idu na delegata (NullReminderChannel po defaultu).
         */
        'trigger_channels' => ['sms'],
    ],

    /*
     * Vrijednosti koje kanal koristi kad nema svoj per-kanal override.
     *
     * retry_attempts je UKUPAN broj pokusaja (1 = bez ponavljanja), namjerno konzervativan: kaskada
     * vec ima svoj fallback (sljedeci kanal), pa agresivno ponavljanje na istom kanalu samo dodaje
     * latenciju i rizik duple poruke ako je provajder primio zahtjev a odgovor se izgubio.
     */
    'defaults' => [
        'timeout_seconds' => (int) env('NOTIFICATIONS_TIMEOUT_SECONDS', 10),
        'retry_attempts' => (int) env('NOTIFICATIONS_RETRY_ATTEMPTS', 1),
        'retry_delay_ms' => (int) env('NOTIFICATIONS_RETRY_DELAY_MS', 250),
    ],

    /*
     * Opt-in tok (App\Domain\Notifications\OptIn\ChannelOptInService): jednokratni deep-link
     * token kojim se pacijentov Telegram chat_id / Viber subscriber ID vezuje za pacijenta.
     * TTL od 3 dana: dovoljno da pacijent klikne link iz poruke/emaila kad stigne do njega,
     * dovoljno kratko da zaboravljen link ne ostane trajna ulazna tacka.
     */
    'opt_in' => [
        'token_ttl_minutes' => (int) env('NOTIFICATIONS_OPTIN_TTL_MINUTES', 4320),
    ],

    'channels' => [

        /*
         * TELEGRAM — Bot API, `POST {base_url}/bot{token}/sendMessage`.
         *
         * Besplatan i bez odobrenja platforme: dovoljno je registrovati bota kod @BotFather.
         *
         * OGRANICENJE: bot NE MOZE inicirati razgovor. Pacijent mora prvi poslati `/start`, tek tada
         * dobijamo `chat_id` — jedini adresabilan identifikator, koji NIJE broj telefona i ne moze se
         * iz njega izvesti. Cita se isključivo iz `patient_channel_identities` (channel='telegram').
         * To je GDPR-povoljan opt-in mehanizam, ne bug.
         */
        'telegram' => [
            'enabled' => (bool) env('TELEGRAM_ENABLED', false),
            'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
            'base_url' => env('TELEGRAM_BASE_URL', 'https://api.telegram.org'),
            'parse_mode' => env('TELEGRAM_PARSE_MODE', 'HTML'),

            /*
             * Opt-in webhook (App\Http\Controllers\Webhooks\TelegramWebhookController).
             * webhook_secret se ZADAJE pri setWebhook registraciji (parametar `secret_token`) i
             * Telegram ga od tada salje u X-Telegram-Bot-Api-Secret-Token zaglavlju — bez njega
             * je endpoint iskljucen (404, fail-closed). bot_username treba za deep-link
             * t.me/<bot_username>?start=<token> (ChannelOptInService::telegramDeepLink).
             */
            'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),
            'bot_username' => env('TELEGRAM_BOT_USERNAME', ''),
        ],

        /*
         * VIBER — Business Messages, `POST {base_url}/pa/send_message`, header `X-Viber-Auth-Token`.
         *
         * TRAZI VIBER PARTNER/BUSINESS RACUN (odobren Public Account ili ovlasceni partner/aggregator
         * u regionu) — tudje odobrenje, ne konfiguracija. `sender_name` mora odgovarati odobrenom
         * imenu, inace Viber odbija poruku. Naplata je po poruci.
         *
         * `receiver` na `chatapi.viber.com/pa/*` je Viber subscriber ID (iz webhook-a), NE telefon —
         * zato Viber identifikator ide isključivo u `patient_channel_identities`, bez izvodjenja iz
         * `patient_identities.contact_enc`.
         */
        'viber' => [
            'enabled' => (bool) env('VIBER_ENABLED', false),
            'auth_token' => env('VIBER_AUTH_TOKEN', ''),
            'sender_name' => env('VIBER_SENDER_NAME', ''),
            'base_url' => env('VIBER_BASE_URL', 'https://chatapi.viber.com'),

            /*
             * chat_uri je URI odobrenog business naloga (Viber admin panel) — treba samo za
             * opt-in deep-link viber://pa?chatURI=<chat_uri>&context=<token>
             * (ChannelOptInService::viberDeepLink). Webhook (ViberWebhookController) se
             * autentikuje postojecim auth_token-om (HMAC potpis tijela), bez posebnog secreta.
             */
            'chat_uri' => env('VIBER_CHAT_URI', ''),
        ],

        /*
         * WHATSAPP — Cloud API (Meta Graph), `POST {base_url}/{graph_version}/{phone_number_id}/messages`,
         * header `Authorization: Bearer {access_token}`.
         *
         * SABLON MORA BITI UNAPRIJED ODOBREN OD META (ime + jezik + tekst); poruku koju MI iniciramo
         * nije moguce poslati kao slobodan tekst. Slobodan tekst radi samo unutar 24h prozora nakon
         * zadnje poruke KORISNIKA, a podsjetnik 24h prije termina po pravilu pada van njega.
         * `template_names` mapira notification_log.template_key => ime odobrenog sablona.
         *
         * `phone_number_id` je broj registrovan u Meta Business racunu i NE SMIJE biti aktivan u
         * obicnoj WhatsApp/Business aplikaciji. `access_token` je dugotrajni System User token.
         */
        'whatsapp' => [
            'enabled' => (bool) env('WHATSAPP_ENABLED', false),
            'access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
            // Dolazni webhook (odgovor "STOP" kao odjava): bez ova dva podesavanja endpoint je iskljucen (404).
            // Broj koji klijent vidi (E.164 bez +): za wa.me link opt-ina.
            'display_number' => env('WHATSAPP_DISPLAY_NUMBER', ''),
            'app_secret' => env('WHATSAPP_APP_SECRET', ''),
            'verify_token' => env('WHATSAPP_VERIFY_TOKEN', ''),
            'base_url' => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),
            'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
            'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'bs'),
            // true tek kad Meta odobri sablon sa {{3}} = link za potvrdu/otkaz (spec 002 PX-14).
            'template_has_response_link' => (bool) env('WHATSAPP_TEMPLATE_HAS_RESPONSE_LINK', false),
            'template_names' => [
                'appointment_reminder_24h' => env('WHATSAPP_TEMPLATE_APPOINTMENT_REMINDER', 'appointment_reminder_24h'),
            ],
        ],

        /*
         * SMS — Infobip, `POST {base_url}/sms/2/text/advanced`, header `Authorization: App {api_key}`.
         *
         * `base_url` je SPECIFICAN ZA RACUN (npr. `https://xyz123.api.infobip.com`, dobija se u
         * Infobip portalu) — nema univerzalnog hosta, pa bez njega kanal ostaje nekonfigurisan.
         * Autorizaciona shema je `App {api_key}`, NE `Bearer`. `sender_id` (alfanumericki posiljalac)
         * mora biti registrovan kod operatera u zemljama regiona.
         *
         * `driver='null'` daje App\Domain\Notifications\Channels\NullMessagingChannel — lokalno i
         * staging okruzenje time dobija kaskadu koja se uredno zavrsi bez ijednog stvarnog SMS-a.
         */
        'sms' => [
            'enabled' => (bool) env('SMS_ENABLED', false),
            'driver' => env('SMS_DRIVER', 'infobip'),
            'api_key' => env('INFOBIP_API_KEY', ''),
            'base_url' => env('INFOBIP_BASE_URL', ''),
            'sender_id' => env('INFOBIP_SENDER_ID', ''),

            /*
             * Dijeljena tajna za DLR webhook (App\Http\Controllers\Webhooks\
             * InfobipDeliveryReportController). Bez nje je endpoint iskljucen (404, fail-closed).
             * Salje se kao `X-Callback-Secret` zaglavlje — konfigurise se pri registraciji
             * notifyUrl-a kod Infobipa (vidi docs/operations/NOTIFICATIONS-SETUP.md).
             */
            'callback_secret' => env('INFOBIP_CALLBACK_SECRET', ''),
        ],
    ],
];
