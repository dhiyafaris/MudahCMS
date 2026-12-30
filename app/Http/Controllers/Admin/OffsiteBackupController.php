<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Support\Backup\DropboxPlace;
use App\Support\Backup\OffsiteBackup;
use App\Support\Backup\OffsitePhotos;
use App\Support\Security\PasswordCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** Locked copies of the site's data outside the hosting (System & Backup, Super Admin only). */
class OffsiteBackupController extends Controller
{
    /**
     * Shows the recovery code. Turning a place on starts here, so nobody has locked copies without
     * having seen the code. The code goes straight onto the page: never into the session or a URL.
     */
    public function code(Request $request): Response|RedirectResponse
    {
        if ($error = PasswordCheck::error($request->user(), (string) $request->input('current_password', ''))) {
            return $this->back()->withErrors(['offsite' => $error]);
        }

        $before = OffsiteBackup::code();
        $code = OffsiteBackup::makeCode($request->boolean('new_code') ? (string) $request->string('code_version') : null);
        $isNew = $code !== $before;
        SecurityLog::record('backup_code_shown', 'warning', $request->user(), $request->user()->email, $isNew ? 'Made a new backup recovery code.' : 'Viewed the backup recovery code.');

        return response()
            ->view('admin.system.recovery-code', [
                'code' => $code,
                'backup' => OffsiteBackup::all()[(string) $request->input('place')] ?? null,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function turnOn(Request $request, string $place): RedirectResponse
    {
        $backup = $this->find($place);
        $request->validate(['code_saved' => ['accepted']], ['code_saved.accepted' => __('cms.offsite.tick_first')]);
        if (OffsiteBackup::code() === null || ! $backup->place->connected()) {
            return $this->back()->withErrors(['offsite' => __('cms.offsite.not_connected', ['place' => $backup->place->label()])]);
        }

        $backup->turn(true);
        SecurityLog::record('backup_offsite_changed', 'info', $request->user(), $request->user()->email, 'Copies to '.$backup->place->label().' turned on.');

        return $this->send($place);
    }

    public function turnOff(Request $request, string $place): RedirectResponse
    {
        $backup = $this->find($place);
        $backup->turn(false);
        SecurityLog::record('backup_offsite_changed', 'warning', $request->user(), $request->user()->email, 'Copies to '.$backup->place->label().' turned off.');

        return $this->back()->with('success', __('cms.offsite.turned_off', ['place' => $backup->place->label()]));
    }

    public function send(string $place): RedirectResponse
    {
        $backup = $this->find($place);
        abort_unless($backup->isOnHere(), 404);

        try {
            $backup->sendNow();
        } catch (RuntimeException $e) {
            return $this->back()->withErrors(['offsite' => $e->getMessage()]);
        }

        $message = __('cms.offsite.sent', ['place' => $backup->place->label()]);
        if ($backup->place instanceof DropboxPlace) {
            OffsitePhotos::startOver();
            $message .= ' '.__('cms.offsite.sent_photos');
        }

        return $this->back()->with('success', $message);
    }

    private function find(string $place): OffsiteBackup
    {
        return OffsiteBackup::all()[$place] ?? abort(404);
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('admin.system.index').'#offsite');
    }
}
