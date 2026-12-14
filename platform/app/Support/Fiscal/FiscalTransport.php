<?php

declare(strict_types=1);

namespace App\Support\Fiscal;

enum FiscalTransport: string
{
    /** HTTP direktno na uredjaj/ESIR (OFS: http://<adresa>:3566), Bearer kljuc. */
    case Local = 'local';

    /** OFS Cloud: isti API plus zaglavlje X-Teron-SerialNumber. Bazni URL NIJE u dokumentaciji. */
    case Cloud = 'cloud';
}
