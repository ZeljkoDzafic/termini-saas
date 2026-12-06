<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->current_organization_id) {
            $orgId = $user->organizations()->value('organizations.id');
            if ($orgId) {
                $user->forceFill(['current_organization_id' => $orgId])->save();
            }
        }

        return $next($request);
    }
}
