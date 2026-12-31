<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ContactImpersonationController extends Controller
{
    /**
     * Log the current admin into the client's public site as the given contact by
     * redirecting to that contact's signed authentication URL. The contact is scoped
     * to the admin's active client, so an admin can only impersonate their own
     * client's contacts. The admin contact of another user is the identity of that
     * user, so nobody else can act as it.
     *
     * The route is a POST: a link from another site must not start this.
     */
    public function store(Request $request, int $contactId): RedirectResponse
    {
        $contact = Contact::query()
            ->where('client_id', $request->attributes->get('fp_client_id'))
            ->findOrFail($contactId);

        abort_if(
            $contact->isIdentityOfAnotherUser($request->user()->id),
            403,
            'This contact is another user of the project. You cannot act as that user.',
        );

        return redirect()->away($contact->generateImpersonationUrl($request->user()));
    }
}
