<?php

namespace App\Http\Middleware;

use App\Models\Contact;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * End a public site session in which a user acts as a contact, when that user
 * has no right to it.
 *
 * Each login of the `contact` guard calls `mark()`. The session of a team
 * contact must have the mark of its own user. A session from before the marks
 * has none, so it ends. The session of a customer has a mark only when a user
 * opened it with "View site as contact". It ends when that user loses the
 * access to the project.
 *
 * The other sessions of the contact do not change.
 */
class EndContactImpersonation
{
    /** The session key with the id of the user who acts as the contact. */
    public const SESSION_KEY = 'contact_acting_user_id';

    /**
     * Store who acts as the contact of this session. For a customer who signs
     * in as themself, `$actingUserId` is null.
     */
    public static function mark(Session $session, Contact $contact, ?int $actingUserId = null): void
    {
        $userId = $contact->user_id ?? $actingUserId;

        $userId === null
            ? $session->forget(self::SESSION_KEY)
            : $session->put(self::SESSION_KEY, (int) $userId);
    }

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('contact');
        $contact = $guard->user();
        $session = $request->session();

        if (! $contact instanceof Contact) {
            $session->forget(self::SESSION_KEY);

            return $next($request);
        }

        if (! $this->isAllowed($contact, $session->get(self::SESSION_KEY))) {
            $guard->logoutCurrentDevice();
            $session->forget(self::SESSION_KEY);
        }

        return $next($request);
    }

    private function isAllowed(Contact $contact, ?int $actingUserId): bool
    {
        // The user provider refuses the team contact of a user without access.
        if ($contact->user_id !== null) {
            return $actingUserId === (int) $contact->user_id;
        }

        return $actingUserId === null || User::hasAccessToClient($actingUserId, (int) $contact->client_id);
    }
}
