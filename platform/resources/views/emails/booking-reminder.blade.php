<!doctype html><html><body style="font-family:Arial,sans-serif;color:#1f2937">
  <h2>Podsjetnik za termin</h2>
  <p>Poštovani {{ $booking->client?->first_name }},</p>
  <p>Podsjećamo vas na termin:</p>
  <ul>
    <li><strong>Biznis:</strong> {{ $booking->organization?->name }}</li>
    <li><strong>Usluga:</strong> {{ $booking->service?->name }}</li>
    <li><strong>Vrijeme:</strong> {{ optional($booking->starts_at)->format('d.m.Y H:i') }}</li>
  </ul>
  <p>Ako trebate promjenu, kontaktirajte biznis direktno.</p>
</body></html>
