<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Messaging\MessageThreadService;
use App\Models\MessageThread;
use App\Models\Organization;
use App\Support\Tenancy\SetsPostgresTenantVariable;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stranica razgovora sa biznisom iza potpisanog linka (organizacija + razgovor), bez prijave. Link
 * stize u obavijesti kroz kanale koje je klijent odobrio; tekst poruka se nikad ne salje kroz kanal.
 */
final class MessageThreadController
{
    public function __construct(
        private readonly MessageThreadService $threads,
        private readonly TenantContext $tenant,
        private readonly SetsPostgresTenantVariable $variable,
    ) {}

    public function show(string $organization, string $thread): View
    {
        return $this->within($organization, $thread, fn (MessageThread $t, Organization $o): View => view('public.message-thread', [
            'organization' => $o,
            'thread' => $t,
            'messages' => $t->messages()->get(),
            'state' => session('thread_state'),
        ]));
    }

    public function reply(Request $request, string $organization, string $thread): RedirectResponse
    {
        $request->validate(['body' => ['required', 'string', 'max:'.MessageThreadService::MAX_LENGTH]]);
        $body = $request->string('body')->toString();

        $state = $this->within($organization, $thread, function (MessageThread $t) use ($body): string {
            try {
                $this->threads->clientReply($t, $body);

                return 'sent';
            } catch (InvalidArgumentException) {
                return 'closed';
            }
        });

        return back()->with('thread_state', $state);
    }

    /**
     * @template T
     *
     * @param  Closure(MessageThread, Organization): T  $callback
     * @return T
     */
    private function within(string $organizationId, string $threadId, Closure $callback): mixed
    {
        $organization = Organization::query()->whereKey($organizationId)->firstOrFail();

        return DB::transaction(function () use ($organization, $threadId, $callback): mixed {
            $this->variable->set($organization->id);

            return $this->tenant->runFor($organization->id, function () use ($organization, $threadId, $callback): mixed {
                $thread = MessageThread::query()->whereKey($threadId)->firstOrFail();

                return $callback($thread, $organization);
            });
        });
    }
}
