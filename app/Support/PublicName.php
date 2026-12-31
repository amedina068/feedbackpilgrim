<?php

namespace App\Support;

/**
 * The name of a person for the public site, the embeds and the emails to
 * customers. A host app can send an email as the name, and a contact can have
 * no name, so this class never returns text that contains an email.
 */
final class PublicName
{
    public const ANONYMOUS = 'Anonymous';

    /** An `@` between the characters of an address. "Ana (@ana)" is not an email. */
    private const EMAIL = '/[\p{L}\p{M}\p{N}!#$%&\'*+\/=?^_`{|}~".-]@[\p{L}\p{N}\[]/u';

    /**
     * The first candidate that has text and no email.
     */
    public static function from(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            $candidate = trim((string) $candidate);

            // Text with bad UTF-8 gives false, so it does not pass.
            if ($candidate !== '' && preg_match(self::EMAIL, $candidate) === 0) {
                return $candidate;
            }
        }

        return self::ANONYMOUS;
    }
}
