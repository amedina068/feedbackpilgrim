<?php

namespace App\Models;

use App\Support\PublicName;
use Carbon\Carbon;
use DateTime;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LasseRafn\InitialAvatarGenerator\InitialAvatar;

class Contact extends Authenticatable
{
    use HasFactory, Notifiable;

    public const AUTH_LINK_LIFETIME_HOURS = 24;

    public const EMAIL_AUTH_LINK_LIFETIME_DAYS = 7;

    /** The fields that show who a contact is. */
    private const IDENTITY_FIELDS = ['name', 'email', 'avatar'];

    const PILGRIM_METADATA_FIELDS = [
        'pilgrim_last_login',
        'pilgrim_last_release_note',
    ];

    protected $guarded = [];

    protected $hidden = [
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (Contact $contact) {
            $contact->uuid = (string) Str::uuid();
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function tags(): MorphToMany
    {
        return $this->morphToMany(Tag::class, 'taggable');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class);
    }

    public function getPilgrimField($pilgrimField, $default = null)
    {
        return Arr::get($this->pilgrimFields, $pilgrimField, $default);
    }

    public function setPilgrimField($pilgrimField, $value)
    {
        $pilgrimFields = $this->pilgrimFields;

        $pilgrimFields[$pilgrimField] = $value;

        $this->update([
            'metadata' => json_encode([
                ...$this->metadataArray,
                ...$pilgrimFields,
            ]),
        ]);
    }

    public function getLastLoginAttribute(): ?DateTime
    {
        $dateTime = $this->getPilgrimField('pilgrim_last_login');

        if (! $dateTime) {
            return null;
        }

        return new Carbon($dateTime);
    }

    public function getMetadataArrayAttribute(): array
    {
        if (! $this->metadata) {
            return [];
        }

        $metadata = $this->metadata;

        if (! is_array($metadata)) {
            $metadata = json_decode($this->metadata, true);
        }

        unset($metadata['pilgrim_last_login']);
        unset($metadata['pilgrim_last_release_note']);

        return $metadata;
    }

    public function getPilgrimFieldsAttribute()
    {
        $metadata = $this->metadata;

        if (! is_array($metadata)) {
            $metadata = json_decode($this->metadata, true);
        }

        return collect($metadata)
            ->filter(fn ($value, $key) => in_array($key, self::PILGRIM_METADATA_FIELDS))
            ->toArray();
    }

    /** The name for the public site. It never shows the email. */
    public function getPublicNameAttribute(): string
    {
        return PublicName::from($this->name);
    }

    public function getAvatarAttribute($value)
    {
        if (! $value) {
            return $this->generateInitialsImage();
        }

        return $value;
    }

    /**
     * An admin contact acts as its user on the public site. When that user is
     * deactivated, deleted or removed from the project, the contact cannot
     * sign in either.
     */
    public function actsForUserWithoutAccess(): bool
    {
        return $this->user_id !== null
            && ! User::hasAccessToClient((int) $this->user_id, (int) $this->client_id);
    }

    /**
     * An admin contact is the public identity of one user, so only that user
     * acts as it. Everyone in the project can act for a customer contact.
     */
    public function isIdentityOfAnotherUser(?int $userId): bool
    {
        return $this->user_id !== null && (int) $this->user_id !== $userId;
    }

    /**
     * The contacts that the user can name as the author of a post, a vote or a
     * testimonial: the customers and the own admin contact.
     *
     * @param  Builder<Contact>  $query
     * @return Builder<Contact>
     */
    public function scopeUsableBy(Builder $query, ?int $userId): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereNull('user_id')
            ->when($userId !== null, fn (Builder $query) => $query->orWhere('user_id', $userId)));
    }

    /**
     * Refuse a new name, email or avatar for the admin contact of another user.
     * A sign-in link goes to the email, so a new email gives the identity away.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function guardIdentity(array $input, ?int $userId): void
    {
        if (! $this->isIdentityOfAnotherUser($userId)) {
            return;
        }

        $changed = array_filter(
            self::IDENTITY_FIELDS,
            fn (string $field): bool => array_key_exists($field, $input)
                && (string) $input[$field] !== (string) $this->getRawOriginal($field),
        );

        if ($changed !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                $changed,
                'This contact is a user of the project. Only that user can change the name, the email and the avatar.',
            ));
        }
    }

    /**
     * The input of an upsert, without the identity fields when the contact is
     * the admin contact of another user. A host app can send all its users, so
     * the upsert keeps the other fields and gives no error.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function withoutForeignIdentity(array $input, ?int $userId): array
    {
        return $this->isIdentityOfAnotherUser($userId)
            ? Arr::except($input, self::IDENTITY_FIELDS)
            : $input;
    }

    /**
     * A signed sign-in link on the public site of the client. A link for a
     * page view (the widget, the admin) expires after AUTH_LINK_LIFETIME_HOURS.
     * The redirect must be a path on the public site.
     *
     * `by` is the id of the user who made the link. The link stops when that
     * user loses the access to the project. A link for an admin contact always
     * has the id of its own user. A link that the app sends to a customer, for
     * example in an email, has no user.
     */
    public function generateAuthUrl(?string $redirect = null, ?DateTimeInterface $expiresAt = null, ?User $madeBy = null): string
    {
        return $this->signedAuthUrl($expiresAt ?? now()->addHours(self::AUTH_LINK_LIFETIME_HOURS), [
            'redirect_url' => $redirect,
            'by' => $madeBy->id ?? $this->user_id,
        ]);
    }

    /**
     * A link that opens the public site for a user, signed in as this contact.
     * The session also ends when the user loses the access to the project.
     */
    public function generateImpersonationUrl(User $user): string
    {
        return $this->signedAuthUrl(now()->addHours(self::AUTH_LINK_LIFETIME_HOURS), [
            'by' => $user->id,
            'impersonated' => 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function signedAuthUrl(DateTimeInterface $expiresAt, array $parameters): string
    {
        $path = URL::temporarySignedRoute('authenticate-contact', $expiresAt, [
            'contactUuid' => $this->uuid,
            ...$parameters,
        ], absolute: false);

        return $this->client->public_site.$path;
    }

    /**
     * A signed sign-in link for an email. It expires after EMAIL_AUTH_LINK_LIFETIME_DAYS.
     */
    public function generateEmailAuthUrl(?string $redirect = null): string
    {
        return $this->generateAuthUrl($redirect, now()->addDays(self::EMAIL_AUTH_LINK_LIFETIME_DAYS));
    }

    private function generateInitialsImage()
    {
        $avatar = (new InitialAvatar)->name($this->public_name)->generate()->stream('png');
        Storage::disk('public')->put("avatars/{$this->id}/avatar.png", $avatar);

        return Storage::disk('public')->url("/avatars/{$this->id}/avatar.png");
    }
}
