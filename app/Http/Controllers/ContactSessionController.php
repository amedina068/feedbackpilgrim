<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EndContactImpersonation;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ContactSessionController extends Controller
{
    /**
     * Sign in a contact from a link that Contact::generateAuthUrl() made. The
     * link must have a valid signature and an expiry. The contact must belong
     * to the client of this host. The redirect stays on this host.
     *
     * The link stops when the user who made it loses the access to the project.
     */
    public function store(Request $request, string $contactUuid): RedirectResponse
    {
        if (! $request->query('expires') || ! $request->hasValidRelativeSignature()) {
            return $this->refuse($request);
        }

        $contact = Contact::query()
            ->where('uuid', $contactUuid)
            ->where('client_id', $request->client->id)
            ->firstOrFail();

        // The admin contact acts as its user. A user without access cannot sign
        // in through this link.
        abort_if($contact->actsForUserWithoutAccess(), 404);

        $madeBy = $request->query('by') === null ? null : (int) $request->query('by');

        // Only the user of an admin contact can make a link for it.
        if ($contact->isIdentityOfAnotherUser($madeBy)
            || ($madeBy !== null && ! User::hasAccessToClient($madeBy, $contact->client_id))) {
            return $this->refuse($request);
        }

        $impersonated = $request->boolean('impersonated');

        // A user who acts as a contact gets no remember-me cookie. The session
        // ends when the user loses the access.
        Auth::guard('contact')->login($contact, ! $impersonated);

        EndContactImpersonation::mark($request->session(), $contact, $impersonated ? $madeBy : null);

        return redirect($this->relativeRedirect($request->query('redirect_url')));
    }

    private function refuse(Request $request): RedirectResponse
    {
        return redirect('/posts')->with('info', "This sign-in link is not valid or has expired. Open the board again from your {$request->client->name} account.");
    }

    /**
     * Only a path on this host. A URL with a scheme or a host goes to /posts.
     */
    private function relativeRedirect(mixed $redirect): string
    {
        if (! is_string($redirect)
            || ! str_starts_with($redirect, '/')
            || str_starts_with($redirect, '//')
            || str_contains($redirect, '\\')) {
            return '/posts';
        }

        return $redirect;
    }
}
