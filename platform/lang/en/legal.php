<?php

// STROJNI PRIJEVOD (machine translation) iz srpskog originala; nije pravno pregledan. Mjerodavan je pravni pregled srpskog teksta [ČEKA PRAVNI PREGLED].

return [
    'banner_title' => 'Draft document, not legally reviewed',
    'banner_text' => 'This text is a working draft and must not be treated as a final legal document. Parts marked :pending await a lawyer.',
    'nav_label' => 'Legal information',
    'nav' => [
        'terms' => 'Terms of use',
        'privacy' => 'Privacy policy',
        'cookies' => 'Cookie policy',
        'dpa' => 'Data processing',
        'imprint' => 'Legal information',
        'request' => 'Data request',
    ],
    'footer_label' => 'Legal',
    'languages' => 'Languages',
    'version_line' => 'Document version: :version (draft). Updated: :date.',
    'register_accept' => 'I accept the :terms and confirm that I have read the :privacy.',
    'register_accept_terms' => 'terms of use',
    'register_accept_privacy' => 'privacy policy',
    'register_required' => 'To continue you must accept the terms of use and the privacy policy.',
    'register_version' => 'Document version: :version.',
    'admin_warning' => 'The legal texts are a draft and have not been legally reviewed (LEGAL_REVIEWED=false). Do not launch publicly until a lawyer approves the texts.',
    'processors' => [
        'head' => ['Name', 'Purpose', 'Data categories', 'Processing location', 'Role'],
        'type_processor' => 'Sub-processor',
        'type_authority' => 'Recipient by law (public authority)',
        'none' => 'No additional services are enabled.',
        'note' => 'This list is generated from the services that are actually enabled and configured in this installation; disabled channels and providers are not listed. Processing locations are assumptions to be confirmed before publication and attached to the processing agreement :pending',
    ],
    'cookies' => [
        'head' => ['Name', 'Purpose', 'Duration', 'Type'],
        'session' => [
            'purpose' => 'Sign-in and session security; also remembers the selected display language.',
            'type' => 'Strictly necessary (session)',
        ],
        'xsrf' => [
            'purpose' => 'Protects forms from forged requests (CSRF).',
            'type' => 'Strictly necessary (security)',
        ],
        'locale' => [
            'purpose' => 'Selected display language (kept in the session, not as a separate cookie).',
            'type' => 'Functional (session)',
        ],
    ],
    'company' => [
        'legal_name' => 'Legal entity',
        'name' => 'Product name',
        'address' => 'Registered office',
        'country' => 'Country',
        'tax_id' => 'Company ID (JIB)',
        'email' => 'E-mail',
        'phone' => 'Phone',
        'privacy_email' => 'Data protection and requests contact',
    ],
    'request' => [
        'kind' => 'Type of request',
        'kinds' => [
            'access' => 'Access to my data',
            'rectification' => 'Rectification',
            'erasure' => 'Erasure',
            'objection' => 'Objection to processing',
            'other' => 'Other',
        ],
        'name' => 'Full name',
        'contact' => 'E-mail for the reply',
        'details' => 'Describe your request (no health data and no passwords)',
        'submit' => 'Send request',
        'sent' => 'Your request has been sent. The reply will arrive at the e-mail address you gave.',
        'no_email' => 'The contact address for requests is not configured yet (LEGAL_PRIVACY_EMAIL). Until then, contact the person named on the Legal information page :pending',
    ],
    'inventory' => [
        'head' => ['Data category', 'Purpose', 'Legal basis', 'Retention'],
        'rows' => [
            [
                'Client account: name, e-mail, phone, password (hash)',
                'Account, booking, portal',
                'Performance of a contract :pending',
                'Until the account is deleted; deletion runs :grace days after confirmation and can be cancelled until then',
            ],
            [
                'Appointments: service, time, business, status; messages and notes entered when booking',
                'Booking and delivery of the appointment',
                'Performance of a contract',
                'The appointment record is kept by the business; period per law and contract :pending',
            ],
            [
                'Service and history data about the client at a business (on the business\'s behalf)',
                'The business\'s records',
                'Determined by the business as controller :pending',
                'Determined by the business; for health practices, health-records law applies :pending',
            ],
            [
                'Pre-visit questionnaire: reason for visit, notes; optional health questions (only with explicit consent and a text version)',
                'Visit preparation',
                'Performance of a contract; explicit consent for health answers :pending',
                'Health answers are deleted when consent is withdrawn; the rest per the business\'s rules :pending',
            ],
            [
                'Consents: sharing between businesses, questionnaire, marketing (birthday greeting, recall), with text version and time',
                'Proof of consent and withdrawal',
                'Consent',
                'Until withdrawal; the withdrawal record is kept as proof :pending',
            ],
            [
                'Messaging channel identifiers (Telegram chat ID, Viber ID, WhatsApp number), phone and e-mail for reminders',
                'Appointment reminders and notifications',
                'Consent per channel (opt-in); SMS and e-mail to the contact given to the business :pending',
                'Until the channel is unlinked or the account deleted; the channel-linking link is valid :optin_hours h',
            ],
            [
                'Deposits, service packages, vouchers and transactions: amount, status, payment reference (never a card number)',
                'Billing and payment records',
                'Performance of a contract, legal obligations (accounting) :pending',
                'Accounting period per law :pending',
            ],
            [
                'Reviews: rating and text tied to a completed appointment',
                'Public reviews of confirmed visits',
                'Legitimate interest / consent :pending',
                'Until removal (moderation: pending, published, rejected, removed)',
            ],
            [
                'Access log (audit): who, when, purpose; never anamnesis or tokens',
                'Security and proof of access',
                'Legitimate interest, legal obligations :pending',
                'Period not defined in code :pending',
            ],
            [
                'Staff and business owner account: name, e-mail, role, second factor (e-mail code, optional TOTP)',
                'Access to the business panel',
                'Performance of a contract with the business, legitimate interest (security)',
                'Duration of the contract; afterwards :pending',
            ],
            [
                'Public business profile in the directory: name, address, contact, hours, services (the business itself switches public display on)',
                'Public directory and booking',
                'Performance of a contract with the business :pending',
                'While the business keeps the profile public',
            ],
            [
                'Technical data (IP, device) in logs and abuse protection',
                'Security, rate limiting',
                'Legitimate interest',
                'Period not defined in code :pending',
            ],
        ],
    ],
    'sub' => [
        'hetzner' => [
            'name' => 'Hetzner Online GmbH',
            'purpose' => 'Server and database hosting',
            'data' => 'All application data',
            'location' => 'Germany or Finland (depends on the deployment region) [VERIFY location]',
        ],
        'cloudflare' => [
            'name' => 'Cloudflare, Inc.',
            'purpose' => 'DNS, proxy and traffic protection',
            'data' => 'IP address, technical traffic data',
            'location' => 'Global network, USA [VERIFY location]',
        ],
        'brevo' => [
            'name' => 'Brevo (Sendinblue SAS)',
            'purpose' => 'E-mail delivery (sign-in codes, notifications)',
            'data' => 'E-mail address, message content',
            'location' => 'France, EU [VERIFY location]',
        ],
        'resend' => [
            'name' => 'Resend, Inc.',
            'purpose' => 'E-mail delivery',
            'data' => 'E-mail address, message content',
            'location' => 'USA (EU region possible) [VERIFY location]',
        ],
        'mailjet' => [
            'name' => 'Mailjet (Sinch)',
            'purpose' => 'E-mail delivery',
            'data' => 'E-mail address, message content',
            'location' => 'France, EU [VERIFY location]',
        ],
        'sendpulse' => [
            'name' => 'SendPulse',
            'purpose' => 'E-mail delivery',
            'data' => 'E-mail address, message content',
            'location' => 'Not confirmed [VERIFY location]',
        ],
        'mailtrap' => [
            'name' => 'Mailtrap',
            'purpose' => 'E-mail delivery (production account)',
            'data' => 'E-mail address, message content',
            'location' => 'Not confirmed [VERIFY location]',
        ],
        'smtp_other' => [
            'name' => 'SMTP provider (configured in the environment)',
            'purpose' => 'E-mail delivery',
            'data' => 'E-mail address, message content',
            'location' => 'Depends on the provider [VERIFY location]',
        ],
        'telegram' => [
            'name' => 'Telegram Messenger',
            'purpose' => 'Messages through the Telegram bot (only with a linked account)',
            'data' => 'Telegram ID, message content',
            'location' => 'Several regions [VERIFY location]',
        ],
        'viber' => [
            'name' => 'Viber Media S.à r.l. (Rakuten)',
            'purpose' => 'Messages through the Viber account (only with a linked account)',
            'data' => 'Viber ID, message content',
            'location' => 'Luxembourg, Japan [VERIFY location]',
        ],
        'whatsapp' => [
            'name' => 'Meta Platforms (WhatsApp Business)',
            'purpose' => 'WhatsApp messages (approved templates)',
            'data' => 'Phone number, message content',
            'location' => 'Ireland, USA [VERIFY location]',
        ],
        'infobip' => [
            'name' => 'Infobip',
            'purpose' => 'SMS messages',
            'data' => 'Phone number, message text',
            'location' => 'Not confirmed [VERIFY location]',
        ],
        'fcm' => [
            'name' => 'Google (Firebase Cloud Messaging)',
            'purpose' => 'Push notifications in the staff mobile app',
            'data' => 'Device token, notification text',
            'location' => 'USA, global [VERIFY location]',
        ],
        'anthropic' => [
            'name' => 'Anthropic, PBC',
            'purpose' => 'AI help from the guides in the panel (the model receives only the question and the guides, no business or client data)',
            'data' => 'Staff question text',
            'location' => 'USA [VERIFY location]',
        ],
        'payments' => [
            'name' => 'Payment provider (configured in the environment)',
            'purpose' => 'Card payments (deposits, packages)',
            'data' => 'Amount, order reference',
            'location' => 'Not confirmed [VERIFY location]',
        ],
        'fiscal_fbi' => [
            'name' => 'Tax Administration of FBiH (fiscalisation)',
            'purpose' => 'Receives fiscal receipts by law',
            'data' => 'Receipt data (neutral line-item names)',
            'location' => 'BiH',
        ],
        'fiscal_rs' => [
            'name' => 'Tax Administration of Republika Srpska (fiscalisation)',
            'purpose' => 'Receives fiscal receipts by law',
            'data' => 'Receipt data (neutral line-item names)',
            'location' => 'BiH',
        ],
        'fiscal_serbia' => [
            'name' => 'Tax Administration of Serbia (fiscalisation)',
            'purpose' => 'Receives fiscal receipts by law',
            'data' => 'Receipt data (neutral line-item names)',
            'location' => 'Serbia',
        ],
        'fiscal_mk' => [
            'name' => 'Public Revenue Office of North Macedonia (fiscalisation)',
            'purpose' => 'Receives fiscal receipts by law',
            'data' => 'Receipt data (neutral line-item names)',
            'location' => 'North Macedonia',
        ],
        'mailgun' => [
            'name' => 'Mailgun (Sinch)',
            'purpose' => 'E-mail delivery (confirmations, codes, notifications)',
            'data' => 'E-mail address, message content',
            'location' => 'EU or USA depending on the configured endpoint [VERIFY location]',
        ],
        'sendgrid' => [
            'name' => 'SendGrid (Twilio)',
            'purpose' => 'E-mail delivery (confirmations, codes, notifications)',
            'data' => 'E-mail address, message content',
            'location' => 'USA [VERIFY location]',
        ],
        'mailchimp' => [
            'name' => 'Mailchimp Transactional (Mandrill)',
            'purpose' => 'E-mail delivery (confirmations, codes, notifications)',
            'data' => 'E-mail address, message content',
            'location' => 'USA [VERIFY location]',
        ],
        'monri' => [
            'name' => 'Monri',
            'purpose' => 'Card payments of deposits and packages on the provider\'s page',
            'data' => 'Amount, payment reference (the card number never reaches us)',
            'location' => 'Not confirmed [VERIFY location]',
        ],
        'skrill' => [
            'name' => 'Skrill (Paysafe)',
            'purpose' => 'Digital wallet payments (fallback provider)',
            'data' => 'Amount, payment reference',
            'location' => 'Not confirmed [VERIFY location]',
        ],
        'sentry' => [
            'name' => 'Sentry',
            'purpose' => 'Application error tracking (no IP addresses or user context)',
            'data' => 'Technical error data',
            'location' => 'EU or USA depending on the account region [VERIFY location]',
        ],
        'google_calendar' => [
            'name' => 'Google (Calendar API)',
            'purpose' => 'Calendar sync for a business that connected its own account',
            'data' => 'Appointment data the business syncs',
            'location' => 'USA, global [VERIFY location]',
        ],
    ],
    'pages' => [
        'terms' => [
            'title' => 'Terms of use',
            'lead' => 'Terms for using the :brand platform (business directory, appointment booking, client portal and business panel). Working draft; clauses marked :pending are written and confirmed by a lawyer.',
            'sections' => [
                [
                    'h' => '1. What :brand is',
                    'p' => [
                        'A public directory of service businesses, appointment search, booking and a client portal operated by :company. By using it you accept these terms.',
                    ],
                ],
                [
                    'h' => '2. :brand is not the provider of the services you find on the platform',
                    'p' => [
                        'We do not provide the services of the businesses you find on the platform; the business you choose does. Information on the platform is general and is not professional advice. For emergencies contact the competent services. :brand is a technology platform and not a healthcare institution.',
                    ],
                ],
                [
                    'h' => '3. Account and accuracy of data',
                    'p' => [
                        'You are responsible for the accuracy of your data and for not sharing access to your device and e-mail. An account for a minor or ward is run by the legal representative within their authority. Conditions for minors and parental consent are determined with a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '4. Booking and cancellation',
                    'p' => [
                        ':brand is not a party to the service contract between you and the business. An appointment is concluded only when the business confirms it (except where instant confirmation is indicated). Cancellation and no-shows are governed by the business\'s rules shown when booking.',
                    ],
                ],
                [
                    'h' => '5. Your data and consents',
                    'p' => [
                        'The business keeps appointment and history records. Through the portal you can see your records, give and withdraw consent for sharing data with another business, export your data and see who accessed your data. Details are in the Privacy policy.',
                    ],
                ],
                [
                    'h' => '6. Reminders and communication',
                    'p' => [
                        'We send appointment reminders over the channels you enable (Telegram, Viber and WhatsApp with your explicit consent, only if those channels are enabled; SMS and e-mail to the contact you gave the business). You switch messaging channels off in the app itself or by asking the business.',
                    ],
                ],
                [
                    'h' => '7. Reviews',
                    'p' => [
                        'A review can be left only by a client whose appointment at the business was actually completed. False statements, hate speech and publishing other people\'s personal data are prohibited. Reviews are moderated. Public content rules and the reporting procedure await a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '8. Deposits, service packages and vouchers',
                    'p' => [
                        'Deposits, packages and vouchers exist only if the business enabled them, and online payment only if the payment page and a payment provider are enabled. Payment terms, cancellation, deposit refunds, validity periods, consumer rights (including the right of withdrawal) and fiscal receipts depend on the business and applicable law. :pending',
                    ],
                ],
                [
                    'h' => '9. Businesses (business users)',
                    'p' => [
                        'The business is the controller of its clients\' data and is responsible for lawful processing, accurate records, informing clients, cancellation rules and professional liability; the platform is the processor (see Data processing). Healthcare businesses are additionally responsible for health records. Subscription prices, trial period, cancellation, fiscalisation and liability are set by contract or offer. :pending',
                    ],
                ],
                [
                    'h' => '10. Prohibited use',
                    'p' => [
                        'Unauthorised access, circumventing protections, entering other people\'s data without authority, sending unsolicited messages and any use contrary to law are prohibited.',
                    ],
                ],
                [
                    'h' => '11. Liability',
                    'p' => [
                        'We are not liable for the quality of a business\'s service, the accuracy of the data businesses publish about themselves, or damage caused by not honouring an arrangement with a business. The platform is provided "as is"; we do not guarantee uninterrupted availability. Limits of liability are confirmed by a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '12. Final provisions',
                    'p' => [
                        'The governing law is the law of Bosnia and Herzegovina; for consumers in the EU the mandatory protective rules of their country of residence also apply. The competent court and consumer rules are determined with a lawyer. We publish changes in advance; the current version is :version. :pending',
                    ],
                ],
                [
                    'h' => '13. Contact',
                    'p' => [
                        'The publisher\'s details and contact are on the Legal information page.',
                    ],
                ],
            ],
        ],
        'privacy' => [
            'title' => 'Privacy policy',
            'lead' => 'How :brand processes personal data of clients, business staff and visitors. Working draft; clauses marked :pending are confirmed by a lawyer.',
            'sections' => [
                [
                    'h' => '1. Who we are',
                    'p' => [
                        ':company operates the :brand platform. Data protection contact: :email.',
                    ],
                ],
                [
                    'h' => '2. Two roles, read this first',
                    'p' => [
                        'For directory, account and booking data we decide on the processing (controller). For service and client history data, the business providing the service is responsible: we process it on the business\'s behalf under a data processing agreement (see Data processing), and you direct requests about that data to the business; we technically enable it to carry them out. The role boundary for the portal and public directory awaits a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '3. What we process and why',
                    'p' => [
                        'The table lists categories, purpose, legal basis and retention. Bases and periods are proposals awaiting a lawyer.',
                    ],
                    'block' => 'inventory',
                ],
                [
                    'h' => '4. Legal basis',
                    'p' => [
                        'The legal basis per purpose is in the table. As an assumption for the lawyer we name the new Law on Personal Data Protection of BiH (Official Gazette of BiH 12/25), aligned with the GDPR :verify. It is not confirmed whether it replaces the earlier law :pending',
                    ],
                ],
                [
                    'h' => '5. Health data and special categories',
                    'p' => [
                        'The platform is also used by healthcare businesses (e.g. practices). Their clients may receive optional health questions in the pre-visit questionnaire; those questions are shown only with explicit consent to a text version, and withdrawing consent deletes the health answers from the record.',
                        'For health data in a business\'s records the business (the institution) is the controller and the platform is the processor. Conditions for special categories and the institution\'s role await a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '6. What we do NOT do',
                    'ul' => [
                        'we do not sell personal data;',
                        'we do not use service-history data for advertising;',
                        'we do not train AI models on clients\' private data;',
                        'we do not store the geographic location from search.',
                    ],
                ],
                [
                    'h' => '7. Sharing between businesses',
                    'p' => [
                        'Your record at one business is not automatically visible to another, only with your explicit consent, which you give and withdraw in the portal. Every such access is logged in an access trail you can review.',
                    ],
                ],
                [
                    'h' => '8. Recipients and sub-processors',
                    'p' => [
                        'We share data only with the business where you use services, with sub-processors necessary to run the platform, and with competent authorities when the law requires. The list of sub-processors is generated from the services enabled and configured in this installation.',
                    ],
                    'block' => 'processors',
                ],
                [
                    'h' => '9. Transfers outside BiH',
                    'p' => [
                        'Some sub-processors operate outside BiH and the EEA (e.g. in the USA). The transfer mechanism and conditions are set with a lawyer and attached to the processing agreement. :pending',
                    ],
                ],
                [
                    'h' => '10. Retention',
                    'p' => [
                        'Periods are given in the table in section 3. Periods for business records, health records and accounting documents are set by law and are not confirmed in this version. :pending',
                    ],
                ],
                [
                    'h' => '11. Your rights',
                    'p' => [
                        'You have the right of access, rectification, erasure, restriction, objection, portability (export of your own data is available in the portal) and withdrawal of consent.',
                        'Account deletion: the /brisanje-naloga page sends a confirmation link (valid :confirm_minutes min); deletion runs after :grace days and can be cancelled until then. Records kept by a business stay with the business as required by law :pending',
                        'Send other requests through the Data request page or to :email. The internal response period is :days days :verify. You may lodge a complaint with the competent supervisory authority (Personal Data Protection Agency in BiH; for persons in the EU the authority of the member state) :verify.',
                    ],
                ],
                [
                    'h' => '12. Public directory, profiles and reviews',
                    'p' => [
                        'A business\'s public profile exists only after the business itself switches it on in the panel; the platform does not publish profiles of businesses that have not registered. A business can switch public display off at any time. If you believe data about you should not be in the directory or is inaccurate, write to :email (response period :days days :verify) or contact the business. :pending',
                        'Reviews are tied to a completed appointment and moderated. How the review author is displayed and the removal procedure await a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '13. Online meetings',
                    'p' => [
                        'A business may offer, with a service, a link to a video-meeting service (Jitsi, Zoom, Google Meet or other). The meeting itself takes place on that service under its rules; we store only the link.',
                    ],
                ],
                [
                    'h' => '14. Artificial intelligence',
                    'p' => [
                        'AI help in the staff panel is available only when a key is configured; the model receives only the question and the product documentation, no business or client data. The platform makes no automated decisions with legal effect.',
                    ],
                ],
                [
                    'h' => '15. Minors',
                    'p' => [
                        'An account for a minor is run by the legal representative. Conditions, age limit and parental consent await a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '16. Cookies',
                    'p' => [
                        'We use only necessary cookies, with no analytics or marketing. Details are in the Cookie policy.',
                    ],
                ],
                [
                    'h' => '17. Security',
                    'p' => [
                        'Measures include per-business data isolation at the database level, an access log for sensitive data that can be neither changed nor deleted, role- and purpose-based access control, a second factor for staff and encryption of sensitive fields. No measure guarantees complete security.',
                    ],
                ],
                [
                    'h' => '18. Changes and version',
                    'p' => [
                        'The current document version is :version. We notify users of material changes. :pending',
                    ],
                ],
            ],
        ],
        'cookies' => [
            'title' => 'Cookie policy',
            'lead' => ':brand uses only necessary cookies: no marketing, no third-party analytics and no profiling. That is why there is no consent banner.',
            'sections' => [
                [
                    'h' => '1. What we use',
                    'p' => [
                        'The table is generated from the application settings (session name and duration). The application\'s service worker deliberately caches nothing.',
                    ],
                    'block' => 'cookies',
                ],
                [
                    'h' => '2. Analytics and marketing',
                    'p' => [
                        'We do not use analytics or marketing cookies and do not embed third-party tracking tools. Necessary cookies are required for a service you requested yourself, so this information is enough, without a banner. If that changes, we will add a banner and consent log before introducing them. :pending',
                    ],
                ],
                [
                    'h' => '3. Third parties',
                    'p' => [
                        'Payment pages and messaging apps (Telegram, Viber, WhatsApp) set their own cookies on their own domains under their own policies; we have no influence over that.',
                    ],
                ],
                [
                    'h' => '4. How to manage',
                    'p' => [
                        'You can delete or block cookies in your browser; blocking necessary ones prevents sign-in.',
                    ],
                ],
            ],
        ],
        'dpa' => [
            'title' => 'Data processing (processor)',
            'lead' => 'Public notice of the processing relationship: the business is the controller, :company is the processor. This is not a signed contract; a signed data processing agreement (DPA) can be requested at :email. Working draft.',
            'sections' => [
                [
                    'h' => '1. Subject, duration, nature and purpose',
                    'p' => [
                        'The platform processes the business\'s data about clients (appointments, contacts, service history, questionnaires, consents, deposit payments) to keep records, schedule, bill and communicate, for the term of the contract with the business. :pending',
                    ],
                ],
                [
                    'h' => '2. Types of data and categories of data subjects',
                    'p' => [
                        'Categories of data and persons are in the table (clients, business staff). Healthcare businesses may also enter health data.',
                    ],
                    'block' => 'inventory',
                ],
                [
                    'h' => '3. Controller\'s instructions',
                    'p' => [
                        'The processor processes data only on the business\'s documented instructions and does not use it for its own purposes or for model training.',
                    ],
                ],
                [
                    'h' => '4. Confidentiality',
                    'p' => ['Staff with access are bound to confidentiality. :pending'],
                ],
                [
                    'h' => '5. Security measures',
                    'p' => [
                        'Per-business data isolation at the database level, roles and permissions, a second factor for staff, an access log that can be neither changed nor deleted, encryption of sensitive fields, antivirus scanning of uploaded documents (when enabled), request rate limiting. The full description of measures awaits a lawyer and technical review. :pending',
                    ],
                ],
                [
                    'h' => '6. Sub-processors',
                    'p' => [
                        'The list below is generated from the services enabled in this installation. Businesses are notified of changes and have a right to object. :pending',
                    ],
                    'block' => 'processors',
                ],
                [
                    'h' => '7. Transfers outside BiH',
                    'p' => [
                        'Conditions and the mechanism for transfers to sub-processors outside BiH and the EEA are set with a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '8. Assistance to the controller',
                    'p' => [
                        'The processor assists the business with data subject requests (business data export and the client portal exist), impact assessments and breaches.',
                    ],
                ],
                [
                    'h' => '9. Personal data breach',
                    'p' => [
                        'The processor notifies the business of a breach without undue delay and in time for the controller to notify the supervisory authority within the legal deadline (assumed 72 h :verify). :pending',
                    ],
                ],
                [
                    'h' => '10. Audit and inspection',
                    'p' => [
                        'The business may request information necessary to demonstrate compliance. The audit procedure awaits a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '11. Return and deletion on termination',
                    'p' => [
                        'On termination, data is returned or deleted under the contract; periods and legal retention await a lawyer. :pending',
                    ],
                ],
                [
                    'h' => '12. Liability and governing law',
                    'p' => ['Awaiting a lawyer. :pending'],
                ],
            ],
        ],
        'imprint' => [
            'title' => 'Legal information',
            'lead' => 'Publisher details for the :brand platform. Values come from environment settings (LEGAL_COMPANY_*); unfilled fields show [POPUNITI] (to be filled).',
            'sections' => [
                [
                    'h' => 'Publisher',
                    'block' => 'company',
                ],
                [
                    'h' => 'Note',
                    'p' => [
                        ':brand is a technology platform and not a healthcare institution. Healthcare services are provided by the registered businesses listed in the directory, each under its own licence and responsibility.',
                    ],
                ],
                [
                    'h' => 'Data protection supervisory authority',
                    'p' => ['Personal Data Protection Agency in BiH :verify. :pending'],
                ],
            ],
        ],
        'request' => [
            'title' => 'Data request',
            'lead' => 'Exercising your rights: access, rectification, erasure, objection. Requests go to the data protection contact.',
            'sections' => [
                [
                    'h' => 'Quick routes',
                    'ul' => [
                        'Account deletion: /brisanje-naloga (confirmed by a link sent by e-mail; runs after :grace days).',
                        'Export of your own data: in the client portal.',
                        'Marketing opt-out: the unsubscribe link in the message or withdrawing consent in the portal.',
                    ],
                ],
                [
                    'h' => 'Other requests',
                    'p' => [
                        'If your request concerns a record kept by a business, the business is the controller and may direct you to submit it to them; we will forward it when needed. Internal response period: :days days :verify.',
                    ],
                    'block' => 'request_form',
                ],
            ],
        ],
    ],
];
