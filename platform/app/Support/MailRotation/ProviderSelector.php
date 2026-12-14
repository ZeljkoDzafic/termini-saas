<?php

namespace App\Support\MailRotation;

use Illuminate\Contracts\Cache\Factory as CacheFactory;

/**
 * Orders eligible providers for one send. 'priority': ascending priority number, first available
 * wins. 'weighted': a shared counter walks the weight slots (weight 3 + weight 1 = A,A,A,B,...),
 * the slot owner goes first and the rest follow by priority as fallbacks.
 */
class ProviderSelector
{
    public function __construct(private readonly CacheFactory $cache) {}

    /**
     * @param  list<ProviderConfig>  $providers
     * @return list<ProviderConfig>
     */
    public function order(array $providers): array
    {
        usort($providers, fn (ProviderConfig $a, ProviderConfig $b) => $a->priority <=> $b->priority);

        if (config('mail_rotation.strategy', 'priority') !== 'weighted') {
            return $providers;
        }

        $slots = [];
        foreach ($providers as $p) {
            for ($i = 0; $i < $p->weight; $i++) {
                $slots[] = $p->name;
            }
        }
        if ($slots === []) {
            return $providers;
        }

        $store = $this->cache->store(Cast::nullableString(config('mail_rotation.cache_store')));
        $store->add('mailrot:rr_seq', 0, 86400 * 30);
        $seq = (int) $store->increment('mailrot:rr_seq');
        $first = $slots[($seq - 1) % count($slots)];

        usort($providers, fn (ProviderConfig $a, ProviderConfig $b) => [$a->name !== $first, $a->priority] <=> [$b->name !== $first, $b->priority]);

        return $providers;
    }
}
