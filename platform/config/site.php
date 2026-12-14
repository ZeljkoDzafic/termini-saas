<?php

/*
| Public site settings. `contact_email` receives the messages from the /kontakt form; when it is empty
| the address from config/legal.php (LEGAL_COMPANY_EMAIL, the imprint address) is used. If neither is
| set the form is not offered. Nothing is ever invented.
*/

return [
    'contact_email' => env('CONTACT_EMAIL'),
];
