<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Support\Backup\FullBackup;
use App\Support\Cms;
use App\Support\Update\UpdateChecker;
use App\Support\Update\Updater;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** One-click updates on System & Backup. Super Admin only (see routes/web.php). */
class UpdateController extends Controller
{
    public function check(): RedirectResponse
    {
        UpdateChecker::latest(refresh: true);

        return redirect()->to(route('admin.system.index').'#updates');
    }

    /** Sends a full backup ZIP. Downloading one is what unlocks the Update button for 30 minutes. */
    public function fullBackup(Request $request, Updater $updater): BinaryFileResponse|RedirectResponse
    {
        if (! $this->passwordOk($request)) {
            return redirect()->to(route('admin.system.index').'#updates')
                ->withErrors(['current_password' => __('cms.auth.invalid_credentials')]);
        }

        try {
            $path = FullBackup::build();
        } catch (RuntimeException $e) {
            return redirect()->to(route('admin.system.index').'#updates')->withErrors(['update' => $e->getMessage()]);
        }

        $updater->recordBackup((int) $request->user()->id);
        SecurityLog::record('full_backup_downloaded', 'warning', $request->user(), $request->user()?->email, 'Downloaded a full backup (database, uploads, themes, add-ons and .env).');

        $response = response()
            ->download($path, 'mudah-cms-full-backup-'.Cms::localNow()->format('Y-m-d-His').'.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);

        // Tells the open System page the download has started, so it reloads and unlocks Update.
        $ticket = (string) $request->input('download_token', '');
        if (preg_match('/^[a-z0-9]{8,40}$/', $ticket) === 1) {
            $response->headers->setCookie(cookie('mc_backup_ready', $ticket, 15, null, null, $request->isSecure(), false, false, 'lax'));
        }

        return $response;
    }

    public function start(Request $request, Updater $updater): JsonResponse
    {
        if (! $this->passwordOk($request)) {
            return response()->json(['error' => __('cms.auth.invalid_credentials')], 422);
        }
        if (! $request->boolean('backup_saved')) {
            return response()->json(['error' => __('cms.update.tick_backup')], 422);
        }
        $release = UpdateChecker::available();
        if ($release === null) {
            return response()->json(['error' => __('cms.update.none')], 422);
        }
        if ($problems = $updater->preflight((int) $release['zip_size'])) {
            return response()->json(['error' => implode(' ', $problems)], 422);
        }

        try {
            $updater->start($release, (int) $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        SecurityLog::record('update_started', 'warning', $request->user(), $request->user()?->email, 'Started the update from '.UpdateChecker::currentVersion().' to '.$release['version'].'.');

        return $this->progress($updater->state());
    }

    /** The page calls this again and again until the update is done or has failed. */
    public function step(Request $request, Updater $updater): JsonResponse
    {
        $state = $updater->step();
        if (in_array($state['status'] ?? '', ['done', 'failed'], true)) {
            SecurityLog::record(
                $state['status'] === 'done' ? 'update_finished' : 'update_failed',
                $state['status'] === 'done' ? 'info' : 'warning',
                $request->user(),
                $request->user()?->email,
                $state['status'] === 'done'
                    ? 'Updated Mudah CMS from '.($state['from'] ?? '?').' to '.($state['to'] ?? '?').'.'
                    : 'Update to '.($state['to'] ?? '?').' failed and was '.(empty($state['restore_pending']) ? '' : 'not fully ').'put back: '.($state['error'] ?? ''),
            );
        }

        return $this->progress($state);
    }

    public function undo(Request $request, Updater $updater): RedirectResponse
    {
        if (! $this->passwordOk($request)) {
            return redirect()->to(route('admin.system.index').'#updates')
                ->withErrors(['current_password' => __('cms.auth.invalid_credentials')]);
        }

        // The database put back may not know this sign-in. Saved as a new one, the owner stays signed in
        // and sees that Undo worked, instead of ending up on the sign-in page without a word.
        $request->session()->setExists(false);

        try {
            $state = $updater->undo();
        } catch (RuntimeException $e) {
            SecurityLog::record('update_undo_failed', 'warning', $request->user(), $request->user()?->email, 'Undo of the last update failed: '.$e->getMessage());

            return redirect()->to(route('admin.system.index').'#updates')->withErrors(['update' => $e->getMessage()]);
        }

        SecurityLog::record('update_undone', 'warning', $request->user(), $request->user()?->email, 'Undid the last update, back to '.($state['to'] ?? '?').'.');

        return redirect()->to(route('admin.system.index').'#updates')
            ->with('success', __('cms.update.undone', ['version' => $state['to'] ?? '']));
    }

    private function progress(array $state): JsonResponse
    {
        $status = (string) ($state['status'] ?? 'idle');
        $total = max(1, (int) ($state['total'] ?? 1));
        $percent = match ($status) {
            'ready' => 10,
            'staging' => 10 + (int) (70 * min(1, ((int) ($state['staged'] ?? 0)) / $total)),
            'staged' => 80,
            'swapping' => 85,
            'swapped' => 90,
            default => 100,
        };

        $response = response()->json([
            'status' => $status,
            'percent' => $percent,
            'message' => match ($status) {
                'ready', 'staging' => __('cms.update.progress_unpacking'),
                'staged', 'swapping' => __('cms.update.progress_installing'),
                'swapped' => __('cms.update.progress_database'),
                'done' => __('cms.update.done', ['version' => $state['to'] ?? '']),
                'failed' => empty($state['restore_pending'])
                    ? __('cms.update.failed', ['version' => $state['to'] ?? '']).' '.($state['error'] ?? '')
                    : __('cms.update.retry_needed', ['version' => $state['to'] ?? '', 'error' => $state['error'] ?? '']),
                default => '',
            },
        ]);

        // While the "Updating" page is up, this browser (and only this one) can still reach the site.
        if (! empty($state['secret'])) {
            $response->withCookie(MaintenanceModeBypassCookie::create((string) $state['secret']));
        }

        return $response;
    }

    private function passwordOk(Request $request): bool
    {
        $password = (string) $request->input('current_password', '');

        return $password !== '' && Hash::check($password, (string) $request->user()->password);
    }
}
