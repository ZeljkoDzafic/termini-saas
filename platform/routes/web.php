<?php

use App\Domain\Scheduling\BookingService;
use App\Models\Booking;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

Route::get('/', function () {
    $orgs = Organization::query()->where('status', 'active')->get(['name', 'slug']);

    return view('landing', compact('orgs'));
});

Route::get('/b/{slug}', function (string $slug, Request $request, BookingService $bookingService) {
    $org = Organization::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();
    $services = $org->services()->where('is_active', true)->where('is_public', true)->get();
    $locations = $org->locations()->where('is_public', true)->get();
    $staff = $org->staffProfiles()->where('is_active', true)->where('is_bookable', true)->get();

    $slots = [];
    if ($request->filled(['service_id', 'location_id', 'date'])) {
        $slots = $bookingService->availableSlots($org->id, (int) $request->integer('location_id'), (int) $request->integer('service_id'), $request->string('date')->toString(), $request->integer('staff_profile_id') ?: null);
    }

    return view('public-booking', compact('org', 'services', 'locations', 'staff', 'slots'));
})->name('public.booking');

Route::get('/booking/{booking}/manage', function (Booking $booking) {
    $booking->load(['organization', 'service', 'staffProfile', 'client', 'location']);

    return view('booking-manage', compact('booking'));
})->middleware('signed')->name('public.booking.manage');

Route::post('/booking/{booking}/cancel', function (Booking $booking, Request $request, BookingService $bookingService) {
    try {
        $bookingService->cancel($booking, null, $request->string('reason')->toString() ?: null, true);

        return back()->with('ok', 'Termin je otkazan.');
    } catch (ValidationException $e) {
        $message = collect($e->errors())->flatten()->first() ?: 'Otkazivanje nije moguće.';

        return back()->with('err', $message);
    }
})->middleware('signed')->name('public.booking.cancel');
