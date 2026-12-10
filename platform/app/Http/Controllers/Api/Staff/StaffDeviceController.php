<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registracija push tokena uredjaja osoblja (spec 004 X21), iza `mobile.push_enabled`. Bez flaga 404 i
 * nista se ne pohranjuje. Token je sifrovan; poredi se preko SHA-256 otiska. Odjava tokena brise zapis.
 */
final class StaffDeviceController
{
    public function store(Request $request): JsonResponse
    {
        abort_unless((bool) config('mobile.push_enabled'), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'platform' => ['required', 'in:android,ios'],
            'token' => ['required', 'string', 'min:20', 'max:4096'],
        ]);
        $hash = hash('sha256', $data['token']);

        DB::table('staff_devices')->upsert(
            [['id' => (string) Str::uuid(), 'user_id' => $user->id, 'platform' => $data['platform'], 'token_hash' => $hash, 'token_enc' => Crypt::encryptString($data['token']), 'last_seen_at' => now()->utc()]],
            ['user_id', 'token_hash'],
            ['platform', 'last_seen_at'],
        );

        return response()->json(['data' => ['registered' => true]], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        abort_unless((bool) config('mobile.push_enabled'), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $token = $request->input('token');

        if (is_string($token) && $token !== '') {
            DB::table('staff_devices')->where('user_id', $user->id)->where('token_hash', hash('sha256', $token))->delete();
        }

        return response()->json(['data' => ['registered' => false]]);
    }
}
