<?php

use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Models\NotificationLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('bookings:send-reminders', function () {
    $from = now()->addHours(23);
    $to = now()->addHours(25);

    $bookings = Booking::query()
        ->with(['client', 'organization', 'service'])
        ->whereIn('status', ['confirmed', 'requested'])
        ->whereBetween('starts_at', [$from, $to])
        ->get();

    $count = 0;
    foreach ($bookings as $booking) {
        if (! $booking->client?->email) {
            continue;
        }

        $already = NotificationLog::query()
            ->where('booking_id', $booking->id)
            ->where('template_key', 'booking_reminder_24h')
            ->whereIn('status', ['queued', 'sent', 'delivered'])
            ->exists();
        if ($already) {
            continue;
        }

        Mail::to($booking->client->email)->send(new BookingReminderMail($booking));

        NotificationLog::create([
            'organization_id' => $booking->organization_id,
            'booking_id' => $booking->id,
            'channel' => 'email',
            'status' => 'sent',
            'recipient_masked' => preg_replace('/(^.).*(@.*$)/', '$1***$2', (string) $booking->client->email),
            'template_key' => 'booking_reminder_24h',
            'sent_at' => now(),
        ]);
        $count++;
    }

    $this->info("Poslano podsjetnika: {$count}");
})->purpose('Send 24h booking reminders');

Schedule::command('bookings:send-reminders')->hourly();
