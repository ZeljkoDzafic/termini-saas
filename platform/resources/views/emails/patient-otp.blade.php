{{-- T401: pacijentski OTP e-mail. Namjerno prost tekst bez layout komponente — transakciona
     poruka kratkog vijeka, ne marketinski sadrzaj (docs/product jezik: bs je default lokal). --}}
<p>Vas verifikacioni kod za prijavu je:</p>

<p style="font-size: 24px; font-weight: bold; letter-spacing: 4px;">{{ $code }}</p>

<p>Kod vazi 5 minuta i moze se iskoristiti samo jednom. Ako niste vi trazili prijavu, zanemarite ovu poruku.</p>
