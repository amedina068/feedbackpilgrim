<?php

use App\Support\PublicName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Before this version, a testimonial of a contact with no name stored the email
 * of the contact as its username. This replaces each username that is an email
 * with the public name of the contact. A testimonial with no contact, for
 * example an import, does not change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('testimonials')
            ->join('contacts', 'contacts.id', '=', 'testimonials.contact_id')
            ->where('testimonials.username', 'like', '%@%')
            ->select(['testimonials.id', 'testimonials.username', 'contacts.name', 'contacts.email'])
            ->chunkById(500, function (Collection $testimonials): void {
                foreach ($testimonials as $testimonial) {
                    $username = trim($testimonial->username);
                    // filter_var() refuses an address with an accent.
                    $isEmail = filter_var($username, FILTER_VALIDATE_EMAIL) !== false
                        || mb_strtolower($username) === mb_strtolower((string) $testimonial->email);

                    if (! $isEmail) {
                        continue;
                    }

                    DB::table('testimonials')
                        ->where('id', $testimonial->id)
                        ->update(['username' => PublicName::from($testimonial->name)]);
                }
            }, 'testimonials.id', 'id');
    }

    public function down(): void
    {
        // The old usernames are gone.
    }
};
