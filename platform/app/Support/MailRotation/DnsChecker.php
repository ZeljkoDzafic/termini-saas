<?php

namespace App\Support\MailRotation;

/**
 * Looks up the DNS records a provider needs on the sender domain (SPF include, DKIM selector,
 * DMARC). Read-only DNS queries; sends nothing. The resolver is injectable for tests.
 */
class DnsChecker
{
    /** @param (callable(string,string):list<string>)|null $resolver fn(host, 'TXT'|'CNAME') => values */
    public function __construct(private $resolver = null) {}

    /** @return list<array{check:string, status:'ok'|'missing'|'unknown', detail:string}> */
    public function check(ProviderConfig $p): array
    {
        $domain = $p->fromDomain();
        if ($domain === null) {
            return [['check' => 'from', 'status' => 'missing', 'detail' => 'from_address is not set or invalid']];
        }

        $rows = [];
        $spf = array_values(array_filter($this->lookup($domain, 'TXT'), fn ($t) => str_starts_with(strtolower($t), 'v=spf1')));
        if ($spf === []) {
            $rows[] = ['check' => 'spf', 'status' => 'missing', 'detail' => "no SPF (v=spf1) TXT record on {$domain}"];
        } elseif ($p->spfInclude === null) {
            $rows[] = ['check' => 'spf', 'status' => 'unknown', 'detail' => 'SPF exists; include for this provider is not configured (spf_include)'];
        } else {
            $has = str_contains(strtolower(implode(' ', $spf)), 'include:'.strtolower($p->spfInclude));
            $rows[] = ['check' => 'spf', 'status' => $has ? 'ok' : 'missing', 'detail' => $has ? "include:{$p->spfInclude} present" : "SPF lacks include:{$p->spfInclude}"];
        }

        if ($p->dkimSelectors === []) {
            $rows[] = ['check' => 'dkim', 'status' => 'unknown', 'detail' => 'DKIM selector unknown (set dns.dkim_selectors from the provider dashboard)'];
        }
        foreach ($p->dkimSelectors as $selector) {
            $host = "{$selector}._domainkey.{$domain}";
            $found = $this->lookup($host, 'TXT') !== [] || $this->lookup($host, 'CNAME') !== [];
            $rows[] = ['check' => "dkim:{$selector}", 'status' => $found ? 'ok' : 'missing', 'detail' => $found ? "{$host} resolves" : "no TXT/CNAME at {$host}"];
        }

        $dmarc = array_filter($this->lookup("_dmarc.{$domain}", 'TXT'), fn ($t) => str_starts_with(strtolower($t), 'v=dmarc1'));
        $rows[] = ['check' => 'dmarc', 'status' => $dmarc !== [] ? 'ok' : 'missing', 'detail' => $dmarc !== [] ? '_dmarc record present' : "no DMARC record at _dmarc.{$domain}"];

        return $rows;
    }

    /** @return list<string> */
    private function lookup(string $host, string $type): array
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($host, $type);
        }

        $records = @dns_get_record($host, $type === 'TXT' ? DNS_TXT : DNS_CNAME) ?: [];
        $values = [];
        foreach ($records as $r) {
            $values[] = Cast::string($type === 'TXT' ? ($r['txt'] ?? '') : ($r['target'] ?? ''));
        }

        return array_values(array_filter($values, fn ($v) => $v !== ''));
    }
}
