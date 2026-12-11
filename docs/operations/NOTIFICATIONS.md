# Notifikacije (Telegram / Viber / WhatsApp / SMS)

## Status u repo-u

Starter kod je kopiran i očišćen iz `dental-saas`:
- adapteri kanala i provider response parsing
- webhook kontroleri (Telegram, Viber, Infobip DLR)
- config `platform/config/notifications.php`

Nije još spojeno na Booking/Client modele jer `platform/` Laravel skeleton nije bootstrapovan u ovom koraku.

## Kanali

- **Telegram** — besplatan bot API; zahtijeva opt-in (/start). Dobro za podsjetnike.
- **Viber** — zahtijeva business/partner odobrenje i opt-in.
- **WhatsApp** — Meta Cloud API, odobreni template-i, najviše administracije.
- **SMS (Infobip)** — fallback; skuplji ali univerzalan.

## ENV (osnovno)

```env
NOTIFICATIONS_CASCADE_ORDER=telegram,viber,whatsapp,sms

TELEGRAM_ENABLED=false
TELEGRAM_BOT_TOKEN=
TELEGRAM_WEBHOOK_SECRET=
TELEGRAM_BOT_USERNAME=

VIBER_ENABLED=false
VIBER_AUTH_TOKEN=
VIBER_SENDER_NAME=
VIBER_CHAT_URI=

WHATSAPP_ENABLED=false
WHATSAPP_ACCESS_TOKEN=
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_TEMPLATE_LANGUAGE=bs
WHATSAPP_APP_SECRET=
WHATSAPP_VERIFY_TOKEN=
WHATSAPP_DISPLAY_NUMBER=

SMS_ENABLED=false
SMS_DRIVER=infobip
INFOBIP_API_KEY=
INFOBIP_BASE_URL=
INFOBIP_SENDER_ID=
INFOBIP_CALLBACK_SECRET=
```

## Sigurnost / pravila

- Bez kredencijala kanal mora biti fail-closed (bez vanjskog HTTP poziva).
- Webhook endpointi moraju verifikovati secret/signature.
- Ne logovati tokene, potpune brojeve telefona, chat_id, signed URL.
- Prije produkcije: DPA za svakog procesora i opt-in evidencija.

## WhatsApp dolazni webhook (X41, T304)

`GET/POST /api/webhooks/whatsapp` (Meta Cloud API). Bez `WHATSAPP_APP_SECRET` (POST) i `WHATSAPP_VERIFY_TOKEN` (GET) endpoint je isključen (404).
POST se potpisuje zaglavljem `X-Hub-Signature-256`; provjera ide prije izmjene stanja. Poruka "STOP" (i `odjava`, `unsubscribe`, ...) povlači opt-in WhatsApp
kanala za taj broj i opoziva marketinške pristanke kod svih biznisa klijenta; poruka sa jednokratnim tokenom iz linka `wa.me/<WHATSAPP_DISPLAY_NUMBER>?text=<token>`
upisuje opt-in. Oblik tijela je iz javne dokumentacije Cloud API-ja i NIJE proban protiv živog Meta naloga (treća strana: Meta app, webhook pretplata, verifikacija).
