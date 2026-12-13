<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts saved with capital letters in the email could not sign in or use password reset, which
 * look emails up in lowercase. Lowercase them, skipping any that would clash with another account.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        foreach (DB::table('users')->get(['id', 'email']) as $user) {
            $lower = strtolower(trim((string) $user->email));
            if ($lower === $user->email) {
                continue;
            }
            $taken = DB::table('users')->where('email', $lower)->where('id', '!=', $user->id)->exists();
            if (! $taken) {
                DB::table('users')->where('id', $user->id)->update(['email' => $lower]);
            }
        }
    }

    public function down(): void
    {
        // Nothing to undo: the original capitalisation was not kept.
    }
};
