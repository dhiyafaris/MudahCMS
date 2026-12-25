<?php

namespace App\Console\Commands;

use App\Http\Controllers\AuthController;
use App\Models\AiApiToken;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Security\PasswordPolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * For owners locked out while site email is off: run in cPanel Terminal or over SSH.
 */
class ResetPasswordCommand extends Command
{
    protected $signature = 'cms:reset-password {email : The account email}';

    protected $description = 'Set a new password for an account (signs out its other sessions; 2FA stays on)';

    public function handle(): int
    {
        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if (! $user) {
            $this->error('No account uses that email.');

            return self::FAILURE;
        }

        if ($this->input->isInteractive()) {
            $password = (string) $this->secret('New password (at least 8 characters, letters and numbers)');
            if ($password !== (string) $this->secret('Type it again')) {
                $this->error('The two passwords do not match. Nothing was changed.');

                return self::FAILURE;
            }
            if (PasswordPolicy::isWeak($password)) {
                $this->error(__('cms.security.password_too_weak'));

                return self::FAILURE;
            }
            $shown = null;
        } else {
            // No keyboard (e.g. run from a script): make a strong one and print it once.
            $password = Str::password(16, symbols: false);
            $shown = $password;
        }

        $user->forceFill(['password' => $password])->setRememberToken(Str::random(60));
        DB::transaction(function () use ($user): void {
            $user->save();
            AiApiToken::revokeAllFor($user);
        });
        AuthController::clearAccountLock($user->email);
        SecurityLog::record('password_reset', 'warning', $user, $user->email, 'Password changed with php artisan cms:reset-password.');

        $this->info("Password changed for {$user->email}. Other sessions are signed out and AI access tokens cancelled; 2FA (if on) is still required.");
        if ($shown !== null) {
            $this->line("New password: {$shown}");
            $this->warn('Sign in and change it from My Account.');
        }

        return self::SUCCESS;
    }
}
