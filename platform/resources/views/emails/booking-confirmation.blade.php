<!doctype html><html><body style="font-family:Arial,sans-serif;color:#1f2937;line-height:1.5">
  <h2 style="margin-bottom:8px">Vaš termin je potvrđen</h2>
  <p>Poštovani {{ $booking->client?->first_name }},</p>
  <p>Rezervacija je uspješno zaprimljena.</p>
  <table cellpadding="6" cellspacing="0" style="border-collapse:collapse">
    <tr><td><strong>Biznis</strong></td><td>{{ $booking->organization?->name }}</td></tr>
    <tr><td><strong>Usluga</strong></td><td>{{ $booking->service?->name }}</td></tr>
    <tr><td><strong>Zaposleni</strong></td><td>{{ $booking->staffProfile?->display_name ?? 'Bilo koji slobodan zaposlenik' }}</td></tr>
    <tr><td><strong>Vrijeme</strong></td><td>{{ optional($booking->starts_at)->format('d.m.Y H:i') }} - {{ optional($booking->ends_at)->format('H:i') }}</td></tr>
    <tr><td><strong>Status</strong></td><td>{{ $booking->status }}</td></tr>
  </table>
  <p style="color:#6b7280;font-size:13px">Ako trebate otkazati ili pomjeriti termin, kontaktirajte biznis.</p>
</body></html>
