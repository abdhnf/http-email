<?php

namespace App\Routing;

use App\Models\Email;
use App\Models\Provider;
use App\Models\RoutingRule;
use App\Support\Address;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class EmailRouter
{
    /**
     * Pick the routing rule for an email: an explicitly forced rule (X-Route),
     * else the first active rule whose conditions all match, else the default.
     * An email that asked for one provider has no rule.
     */
    public function ruleFor(Email $email): ?RoutingRule
    {
        if ($email->forced_provider_id !== null) {
            return null;
        }

        $rules = RoutingRule::with('providers')
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        if ($email->forced_route) {
            $forced = $rules->first(fn (RoutingRule $r) => strcasecmp($r->name, $email->forced_route) === 0 || (string) $r->id === $email->forced_route);
            if ($forced) {
                return $forced;
            }
        }

        return $rules->first(fn (RoutingRule $r) => ! $r->is_default && $this->matches($r, $email))
            ?? $rules->first(fn (RoutingRule $r) => $r->is_default);
    }

    public function matches(RoutingRule $rule, Email $email): bool
    {
        $conditions = array_filter($rule->conditions ?? [], fn ($v) => $v !== null && $v !== '');
        if ($conditions === []) {
            return true;
        }

        foreach ($conditions as $key => $expected) {
            $ok = match ($key) {
                'from_domain' => $this->domainMatches($email->fromDomain(), $expected),
                'to_domain' => collect($email->recipientDomains())->contains(fn ($d) => $this->domainMatches($d, $expected)),
                'tag' => $this->tagMatches($email->tags ?? [], (string) $expected),
                'api_key_id' => (int) $email->api_key_id === (int) $expected,
                default => true,
            };

            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ordered list of providers to try for an email.
     *
     * Failover: by pivot priority. Weighted: one provider drawn by weight goes
     * first, the rest follow by priority as fallbacks. Providers that are
     * disabled or cooling down after repeated failures are skipped. When no
     * rule exists, every active provider is used in failover order.
     *
     * @return Collection<int, Provider>
     */
    public function candidates(Email $email, ?RoutingRule $rule = null): Collection
    {
        if ($email->forced_provider_id !== null) {
            return $this->allowed($email)->filter(fn (Provider $p) => $p->isAvailable())->values();
        }

        $rule ??= $this->ruleFor($email);

        if ($rule) {
            $providers = $rule->providers->filter(fn (Provider $p) => $p->isAvailable() && $this->canSend($p, $email))->values();
            $priority = fn (Provider $p) => [$p->pivot->priority, $p->id];
            $weight = fn (Provider $p) => (int) $p->pivot->weight;
            $strategy = $rule->strategy;
        } else {
            $providers = Provider::where('is_active', true)->get()->filter(fn (Provider $p) => $p->isAvailable() && $this->canSend($p, $email))->values();
            $priority = fn (Provider $p) => [$p->priority, $p->id];
            $weight = fn (Provider $p) => (int) $p->weight;
            $strategy = 'failover';
        }

        $ordered = $providers->sortBy($priority)->values();

        if ($strategy !== 'weighted' || $ordered->count() < 2) {
            return $ordered;
        }

        $first = $this->pickWeighted($ordered, $weight);
        if ($first === null) {
            return $ordered;
        }

        return $ordered->reject(fn (Provider $p) => $p->is($first))->prepend($first)->values();
    }

    /**
     * Every other usable provider, tried only after the providers of the route all failed or are out of quota.
     *
     * @param  Collection<int, Provider>  $already  the route's own candidates
     * @return Collection<int, Provider>
     */
    public function fallbackCandidates(Email $email, Collection $already): Collection
    {
        if ($email->forced_provider_id !== null) {
            return collect();
        }

        $taken = $already->pluck('id');

        return Provider::where('is_active', true)->get()
            ->filter(fn (Provider $p) => ! $taken->contains($p->id) && $p->isAvailable() && $this->canSend($p, $email))
            ->sortBy(fn (Provider $p) => [$p->priority, $p->id])
            ->values();
    }

    /**
     * Mail from an inbox has to leave with the address of its mailbox, so it skips every provider whose default
     * sender is on another domain, unless somebody chose that provider for it. Then it keeps its address all the
     * same, and the provider refuses it when the domain is not verified there. All other mail may use any provider.
     */
    public function canSend(Provider $provider, Email $email): bool
    {
        $default = trim((string) $provider->from_address);

        return $email->mailbox_id === null
            || $email->forced_provider_id === $provider->id
            || $default === ''
            || Address::domainOf($default) === $email->fromDomain();
    }

    /** True when there are active providers, but not one of them (resting ones included) may send this email. */
    public function senderIsRefused(Email $email): bool
    {
        $active = Provider::where('is_active', true)->get();

        return $active->isNotEmpty() && ! $active->contains(fn (Provider $p) => $this->canSend($p, $email));
    }

    /**
     * Active providers that may send this email, resting ones included. Only one for an email that asked for it,
     * and none once that provider is paused or deleted.
     *
     * @return Collection<int, Provider>
     */
    public function allowed(Email $email): Collection
    {
        return Provider::where('is_active', true)
            ->when($email->forced_provider_id, fn ($q, $id) => $q->whereKey($id))
            ->get()
            ->filter(fn (Provider $p) => $this->canSend($p, $email))
            ->values();
    }

    /** When the first resting (cooling down) provider that may send this email can be used again, or null. */
    public function nextAvailability(Email $email): ?CarbonImmutable
    {
        $at = $this->allowed($email)->filter(fn (Provider $p) => $p->isCoolingDown())->sortBy('cooldown_until')->first()?->cooldown_until;

        return $at ? CarbonImmutable::parse($at) : null;
    }

    /**
     * @param  Collection<int, Provider>  $providers
     */
    public function pickWeighted(Collection $providers, callable $weight): ?Provider
    {
        $total = $providers->sum(fn ($p) => max(0, $weight($p)));
        if ($total <= 0) {
            return null;
        }

        $roll = random_int(1, $total);
        foreach ($providers as $p) {
            $roll -= max(0, $weight($p));
            if ($roll <= 0) {
                return $p;
            }
        }

        return $providers->last();
    }

    /** "example.com" matches example.com; "*.example.com" also matches subdomains. */
    private function domainMatches(string $domain, string $pattern): bool
    {
        foreach (preg_split('/[\s,]+/', strtolower(trim($pattern))) as $p) {
            if ($p === '') {
                continue;
            }
            if (str_starts_with($p, '*.')) {
                $base = substr($p, 2);
                if ($domain === $base || str_ends_with($domain, '.'.$base)) {
                    return true;
                }
            } elseif ($domain === $p) {
                return true;
            }
        }

        return false;
    }

    /** "newsletter" matches a tag named newsletter; "category:promo" matches name and value. */
    private function tagMatches(array $tags, string $expected): bool
    {
        [$name, $value] = array_pad(explode(':', $expected, 2), 2, null);

        foreach ($tags as $t) {
            if (strcasecmp($t['name'] ?? '', $name) === 0 && ($value === null || (string) ($t['value'] ?? '') === $value)) {
                return true;
            }
        }

        return false;
    }
}
