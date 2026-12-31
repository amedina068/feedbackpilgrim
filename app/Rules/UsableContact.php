<?php

namespace App\Rules;

use App\Models\Contact;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The contact is in the client, and the user can name it as an author: it is a
 * customer or the own admin contact. The admin contact of another user fails.
 * A record keeps the contact that it already has.
 */
class UsableContact implements ValidationRule
{
    public function __construct(
        private int $clientId,
        private ?int $userId,
        private ?int $currentContactId = null,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // MySQL rounds a decimal when it stores it, so 1.5 becomes contact 2.
        $id = filter_var($value, FILTER_VALIDATE_INT);
        $contact = $id === false
            ? null
            : Contact::query()->where('client_id', $this->clientId)->find($id);

        if ($contact === null) {
            $fail('validation.exists')->translate();

            return;
        }

        if ($contact->id !== $this->currentContactId && $contact->isIdentityOfAnotherUser($this->userId)) {
            $fail('This contact is another user of the project. Choose a customer or your own contact.');
        }
    }
}
