<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupManager;
use App\Support\Cms;
use App\Support\Installer;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Replace APP_KEY without losing saved secrets: every value encrypted with the old key
 * (AI key, SMTP password, Telegram token, 2FA secrets and recovery codes) is re-encrypted.
 */
class RotateAppKeyCommand extends Command
{
    protected $signature = 'cms:rotate-key
        {--if-missing : Only create a key when none is set (no re-encryption needed)}
        {--force : Skip the confirmation prompt}';

    protected $description = 'Give this site a new APP_KEY and re-encrypt saved secrets and 2FA data with it';

    /** Settings rows whose value is encrypted with APP_KEY. */
    public const ENCRYPTED_SETTINGS = ['ai_api_key_enc', 'notify_smtp_password_enc', 'notify_telegram_token_enc'];

    /** users columns encrypted with APP_KEY. */
    public const ENCRYPTED_USER_COLUMNS = ['two_factor_secret', 'two_factor_recovery_codes'];

    public function handle(): int
    {
        $oldKey = trim((string) config('app.key'));

        if ($this->option('if-missing')) {
            if ($oldKey !== '') {
                $this->info('APP_KEY is already set. Nothing to do.');

                return self::SUCCESS;
            }

            if (! Installer::ensureAppKey()) {
                $this->error('Could not write APP_KEY to '.Installer::envPath().'. Make the file writable and try again.');

                return self::FAILURE;
            }
            $this->info('Created a new APP_KEY.');

            return self::SUCCESS;
        }

        if ($oldKey === '') {
            $this->error('No APP_KEY is set. Run with --if-missing to create one.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Replace APP_KEY now? Everyone will be logged out once.', true)) {
            return self::FAILURE;
        }

        $cipher = (string) config('app.cipher', 'AES-256-CBC');
        $old = new Encrypter($this->keyBytes($oldKey), $cipher);
        $newKey = Installer::newKey();
        $new = new Encrypter($this->keyBytes($newKey), $cipher);

        $unreadable = 0;
        $reencrypted = 0;
        $keyWritten = false;

        try {
            DB::transaction(function () use ($old, $new, $newKey, &$unreadable, &$reencrypted, &$keyWritten): void {
                if (Schema::hasTable('settings')) {
                    foreach (DB::table('settings')->whereIn('key', self::ENCRYPTED_SETTINGS)->get(['key', 'value']) as $row) {
                        $value = $this->recrypt($old, $new, $row->value, $unreadable);
                        if ($value !== null) {
                            DB::table('settings')->where('key', $row->key)->update(['value' => $value]);
                            $reencrypted++;
                        }
                    }
                }

                if (Schema::hasTable('users')) {
                    $columns = array_values(array_filter(self::ENCRYPTED_USER_COLUMNS, fn ($c) => Schema::hasColumn('users', $c)));
                    foreach (DB::table('users')->get(array_merge(['id'], $columns)) as $user) {
                        $changes = [];
                        foreach ($columns as $column) {
                            $value = $this->recrypt($old, $new, $user->{$column}, $unreadable);
                            if ($value !== null) {
                                $changes[$column] = $value;
                                $reencrypted++;
                            }
                        }
                        if ($changes !== []) {
                            DB::table('users')->where('id', $user->id)->update($changes);
                        }
                    }
                }

                // Old sessions were tied to the old key; clear them so nobody is half signed in.
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->delete();
                }

                // Write the key last: if this fails, the transaction rolls back and nothing changes.
                if (! Installer::writeEnv(['APP_KEY' => $newKey], [Installer::PENDING_KEY_FLAG])) {
                    throw new RuntimeException('Could not write APP_KEY to '.Installer::envPath().'. Make the file writable and try again.');
                }
                $keyWritten = true;
            });
        } catch (Throwable $e) {
            // The database went back to the old key, so .env has to as well.
            if ($keyWritten && ! Installer::writeEnv(['APP_KEY' => $oldKey])) {
                $this->error('Put this line back in '.Installer::envPath().' yourself, or saved secrets stay unreadable: APP_KEY='.$oldKey);
            }
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        config(['app.key' => $newKey]);
        Cms::flushMemoryCache();
        Artisan::call('config:clear');

        $this->info("APP_KEY replaced. Re-encrypted {$reencrypted} saved value(s). Everyone needs to log in again.");
        // Backups saved before now hold data encrypted with the old key and can't be restored
        // (2FA would break), so start a new one right away.
        if (BackupManager::available()) {
            try {
                $this->info('Saved a new backup with the new key: '.BackupManager::create('manual').'. Backups from before this can no longer be restored.');
            } catch (Throwable $e) {
                $this->warn('Could not save a new backup: '.$e->getMessage().'. Save one from System & Backup.');
            }
        }
        if ($unreadable > 0) {
            $this->warn("{$unreadable} value(s) could not be read with the old key and were left as they were. Re-enter those secrets (or reset that 2FA) in the admin panel.");
        }

        return self::SUCCESS;
    }

    private function recrypt(Encrypter $old, Encrypter $new, mixed $value, int &$unreadable): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return $new->encryptString($old->decryptString($value));
        } catch (Throwable) {
            $unreadable++;

            return null;
        }
    }

    private function keyBytes(string $key): string
    {
        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;
    }
}
