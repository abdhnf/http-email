<?php

namespace App\Support;

use Symfony\Component\Mime\Address as MimeAddress;
use Throwable;

/**
 * Address parsing shared by the API intake, the contact importer and the broadcast wizard.
 */
final class Address
{
    /** Same rule as the API intake: an RFC 5322 address that also passes filter_var. */
    public static function isValid(string $address): bool
    {
        try {
            return filter_var(MimeAddress::create($address)->getAddress(), FILTER_VALIDATE_EMAIL) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The bare, lowercased address ("Name <A@B.test>" -> "a@b.test"), or '' when it cannot be parsed.
     */
    public static function emailOnly(string $address): string
    {
        try {
            return strtolower(MimeAddress::create(trim($address))->getAddress());
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Envelope recipient -> mailbox address: lowercase, without "+tag". '' when it is not an address.
     * workers/inbound normalises the same way; both are tested with tests/Fixtures/inbound/addresses.json.
     */
    public static function mailbox(string $address): string
    {
        $address = strtolower(trim($address, " \t\r\n<>"));
        $at = strrpos($address, '@');
        if ($at === false || $at === 0 || $at === strlen($address) - 1) {
            return '';
        }

        $local = substr($address, 0, $at);
        $plus = strpos($local, '+');

        return ($plus ? substr($local, 0, $plus) : $local).substr($address, $at);
    }

    public static function domainOf(string $address): string
    {
        if (preg_match('/<([^>]+)>/', $address, $m)) {
            $address = $m[1];
        }

        $at = strrchr($address, '@');

        return $at === false ? '' : strtolower(trim(substr($at, 1)));
    }

    /** The part before the @, used as a display-name fallback. */
    public static function localPart(string $address): string
    {
        $email = self::emailOnly($address);
        $at = strrpos($email, '@');

        return $at === false ? $email : substr($email, 0, $at);
    }

    /** "Name <a@b.c>" -> "Name" (may be empty). */
    public static function displayName(string $address): string
    {
        try {
            return MimeAddress::create(trim($address))->getName();
        } catch (Throwable) {
            return '';
        }
    }
}
