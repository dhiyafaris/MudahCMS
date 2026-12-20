<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Before v1.1.6 checkout offered DuitNow / bank transfer whenever a QR or bank account was saved,
 * whatever the tick said. The tick now decides, so shops that were offering it get the tick
 * switched on: buyers see the same ways to pay as before the upgrade.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $hasDetails = DB::table('settings')
            ->whereIn('key', ['shop_duitnow_qr', 'shop_bank_account'])
            ->where('value', '!=', '')
            ->whereNotNull('value')
            ->exists();
        if (! $hasDetails) {
            return;
        }

        DB::table('settings')->updateOrInsert(
            ['key' => 'shop_enable_duitnow'],
            ['value' => '1', 'group' => 'shop', 'updated_at' => now()],
        );
    }

    public function down(): void
    {
        // Nothing to undo: the tick keeps whatever the owner sets from here on.
    }
};
