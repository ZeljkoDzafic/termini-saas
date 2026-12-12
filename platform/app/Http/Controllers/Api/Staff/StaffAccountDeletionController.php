<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Domain\Privacy\AccountDeletionBlockedException;
use App\Domain\Privacy\AccountDeletionService;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Brisanje naloga iz mobilne aplikacije (Google Play zahtijeva opciju unutar aplikacije). Isti tok kao
 * portal i panel: zahtjev zakazuje brisanje uz grace period (otkazivo), uz upisanu frazu potvrde; brisanje
 * ne prelazi preko nadolazecih termina ni aktivne placene pretplate (422 sa razlogom).
 */
final class StaffAccountDeletionController
{
    public function show(Request $request, AccountDeletionService $service): JsonResponse
    {
        $user = $this->user($request);

        return response()->json(['data' => $this->payload($service->open($user), $user)]);
    }

    public function store(Request $request, AccountDeletionService $service): JsonResponse
    {
        $user = $this->user($request);
        $request->validate(['confirmation' => ['required', 'string', 'max:32']]);

        if (trim($request->string('confirmation')->toString()) !== AccountDeletionService::CONFIRMATION_PHRASE) {
            return response()->json(['message' => 'wrong_confirmation', 'phrase' => AccountDeletionService::CONFIRMATION_PHRASE], 422);
        }

        try {
            $deletion = $service->scheduleForUser($user, 'mobile_app');
        } catch (AccountDeletionBlockedException $blocked) {
            return response()->json(['message' => 'blocked_'.$blocked->reason, 'reason' => $blocked->reason, 'count' => $blocked->count], 422);
        }

        return response()->json(['data' => $this->payload($deletion, $user)], 201);
    }

    public function destroy(Request $request, AccountDeletionService $service): JsonResponse
    {
        $user = $this->user($request);
        $open = $service->open($user);

        if ($open instanceof AccountDeletionRequest && $open->status === AccountDeletionRequest::SCHEDULED) {
            $service->cancel($open->id);
        }

        return response()->json(['data' => $this->payload($service->open($user), $user)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?AccountDeletionRequest $deletion, User $user): array
    {
        $scheduled = $deletion instanceof AccountDeletionRequest && $deletion->status === AccountDeletionRequest::SCHEDULED;

        return [
            'scheduled' => $scheduled,
            'scheduled_for' => $scheduled ? $deletion->scheduled_for?->toIso8601String() : null,
            'grace_days' => AccountDeletionService::graceDays(),
            'phrase' => AccountDeletionService::CONFIRMATION_PHRASE,
        ];
    }
}
