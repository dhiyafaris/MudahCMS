<?php

namespace App\Support\Security;

use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Throwable;

/** The values in the database that only a site's own APP_KEY can read, and moving them to another key. */
final class SavedSecrets
{
    /** Settings rows whose value is encrypted with APP_KEY. */
    public const SETTINGS = ['ai_api_key_enc', 'notify_smtp_password_enc', 'notify_telegram_token_enc', 'offsite_code_enc', 'offsite_dropbox_token_enc'];

    /** users columns encrypted with APP_KEY. */
    public const USER_COLUMNS = ['two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * Re-encrypts everything. A value the old key can't read stays as it is. Use inside a transaction.
     *
     * @return array{done: int, unreadable: int}
     */
    public static function moveToKey(Connection $db, string $oldKey, string $newKey): array
    {
        $cipher = (string) config('app.cipher', 'AES-256-CBC');
        $old = new Encrypter(self::keyBytes($oldKey), $cipher);
        $new = new Encrypter(self::keyBytes($newKey), $cipher);
        $count = ['done' => 0, 'unreadable' => 0];
        $recrypt = function (mixed $value) use ($old, $new, &$count): ?string {
            if (! is_string($value) || $value === '') {
                return null;
            }
            try {
                $value = $new->encryptString($old->decryptString($value));
                $count['done']++;

                return $value;
            } catch (Throwable) {
                $count['unreadable']++;

                return null;
            }
        };

        $schema = $db->getSchemaBuilder();
        if ($schema->hasTable('settings')) {
            foreach ($db->table('settings')->whereIn('key', self::SETTINGS)->get(['key', 'value']) as $row) {
                if (($value = $recrypt($row->value)) !== null) {
                    $db->table('settings')->where('key', $row->key)->update(['value' => $value]);
                }
            }
        }
        if ($schema->hasTable('users')) {
            $columns = array_values(array_filter(self::USER_COLUMNS, fn ($c) => $schema->hasColumn('users', $c)));
            foreach ($db->table('users')->get(['id', ...$columns]) as $user) {
                $changes = array_filter(array_map($recrypt, array_intersect_key((array) $user, array_flip($columns))), 'is_string');
                if ($changes !== []) {
                    $db->table('users')->where('id', $user->id)->update($changes);
                }
            }
        }

        return $count;
    }

    private static function keyBytes(string $key): string
    {
        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }
}
