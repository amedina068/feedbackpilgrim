<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Before this version, a user could sign in to the public site as the contact
 * of another user, and the browser remembered it. This ends those logins. The
 * dashboard signs each user in to the public site again as the own contact.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('contacts')->whereNotNull('user_id')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        // The old tokens are gone.
    }
};
