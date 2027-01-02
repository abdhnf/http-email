<?php

namespace App\Routing;

use App\Models\Email;
use App\Models\Provider;
use App\Models\RoutingRule;
use App\Support\Address;
use Illuminate\Validation\ValidationException;

/**
 * The "Send via" field of the forms: '' follows the routing rules, 'route:ID' starts with that route, and
 * 'provider:ID' uses that provider and no other.
 */
final class SendVia
{
    /**
     * @param  string|null  $mailboxDomain  for mail from an inbox, to mark providers that replace the mailbox address by their default sender
     * @return array<string, string> value => label
     */
    public static function options(?string $mailboxDomain = null): array
    {
        $options = ['' => 'Automatic (routing rules)'];
        foreach (RoutingRule::where('is_active', true)->orderBy('priority')->orderBy('id')->get() as $rule) {
            $options["route:{$rule->id}"] = "Route: {$rule->name}";
        }
        foreach (Provider::where('is_active', true)->orderBy('priority')->orderBy('id')->get() as $provider) {
            $default = Address::domainOf((string) $provider->from_address);
            $other = $mailboxDomain !== null && $default !== '' && $default !== $mailboxDomain;
            $options["provider:{$provider->id}"] = "Provider: {$provider->name}".($other ? ' (sends as '.Address::emailOnly($provider->from_address).')' : '');
        }

        return $options;
    }

    /**
     * The fields EmailIntake::normalize() takes. A number is always an ID there, never a name.
     *
     * @return array{}|array{route: int}|array{provider: int}
     *
     * @throws ValidationException
     */
    public static function payload(string $choice): array
    {
        if ($choice === '') {
            return [];
        }
        if (! preg_match('/\A(route|provider):(\d{1,18})\z/', $choice, $m)) {
            throw ValidationException::withMessages(['provider' => 'Choose a route or provider from the list.']);
        }

        return [$m[1] => (int) $m[2]];
    }

    /** What was chosen for an email, or '' when that is gone. */
    public static function of(Email $email): string
    {
        $choice = match (true) {
            $email->forced_provider_id !== null => "provider:{$email->forced_provider_id}",
            ctype_digit((string) $email->forced_route) => "route:{$email->forced_route}",
            default => '',
        };

        return isset(self::options()[$choice]) ? $choice : '';
    }
}
