<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityLog;
use App\Support\Backup\DropboxClient;
use App\Support\Backup\DropboxPlace;
use App\Support\Backup\OffsitePhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/** Connecting the owner's Dropbox and getting copies and photos back from it (Super Admin only). */
class DropboxController extends Controller
{
    private const VERIFIER = 'dropbox_verifier';

    public function connectForm(Request $request): View
    {
        abort_unless(DropboxClient::available(), 404);
        // Kept while the person is on Dropbox's page: the code they bring back only works with this.
        $verifier = $request->session()->get(self::VERIFIER) ?? Str::random(64);
        $request->session()->put(self::VERIFIER, $verifier);

        return view('admin.system.dropbox-connect', ['url' => DropboxClient::authorizeUrl($verifier)]);
    }

    public function connect(Request $request): RedirectResponse
    {
        $code = trim((string) $request->validate(['code' => ['required', 'string', 'max:300']])['code']);
        $verifier = $request->session()->get(self::VERIFIER);

        try {
            if (! is_string($verifier)) {
                throw new RuntimeException(__('cms.offsite.dropbox_bad_code'));
            }
            DropboxPlace::connect(DropboxClient::exchange($code, $verifier));
            // Kept until it worked: after a cut connection the same code is still good.
            $request->session()->forget(self::VERIFIER);
        } catch (RuntimeException $e) {
            return redirect()->route('admin.system.dropbox.connect')->withErrors(['code' => $e->getMessage()]);
        }
        SecurityLog::record('backup_offsite_changed', 'warning', $request->user(), $request->user()->email, 'Dropbox connected.');

        return $this->card()->with('success', __('cms.offsite.dropbox_connected'));
    }

    public function disconnect(Request $request, DropboxPlace $dropbox): RedirectResponse
    {
        $dropbox->disconnect();
        SecurityLog::record('backup_offsite_changed', 'warning', $request->user(), $request->user()->email, 'Dropbox disconnected.');

        return $this->card()->with('success', __('cms.offsite.dropbox_disconnected'));
    }

    /** What is in the Dropbox, one site at a time. */
    public function copies(Request $request, DropboxPlace $dropbox): View|RedirectResponse
    {
        try {
            $sites = $dropbox->sites();
            $site = (string) $request->query('site', count($sites) === 1 ? $sites[0] : '');
            $copies = in_array($site, $sites, true) ? $dropbox->copies($site) : null;
        } catch (RuntimeException $e) {
            return $this->card()->withErrors(['offsite' => $e->getMessage()]);
        }

        return view('admin.system.dropbox-copies', compact('sites', 'site', 'copies'));
    }

    public function fetch(Request $request, DropboxPlace $dropbox): RedirectResponse
    {
        $data = $request->validate(['site' => ['required', 'string', 'max:255'], 'name' => ['required', 'string', 'max:200']]);
        try {
            $dropbox->fetch($this->site($data['site'], $dropbox), $data['name']);
        } catch (RuntimeException $e) {
            return $this->card()->withErrors(['offsite' => $e->getMessage()]);
        }

        return redirect()->to(route('admin.system.index').'#restore')->with('success', __('cms.offsite.fetched', ['name' => $data['name']]));
    }

    /** Downloads some of the missing photos. The page asks again until none are left. */
    public function fetchPhotos(Request $request, DropboxPlace $dropbox): JsonResponse
    {
        $data = $request->validate(['site' => ['required', 'string', 'max:255']]);
        try {
            return response()->json((new OffsitePhotos($dropbox))->fetch($this->site($data['site'], $dropbox), 15));
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** Only a folder that is really there, never a path typed by hand. */
    private function site(string $name, DropboxPlace $dropbox): string
    {
        return in_array($name, $dropbox->sites(), true) ? $name : throw new RuntimeException(__('cms.offsite.copy_gone'));
    }

    private function card(): RedirectResponse
    {
        return redirect()->to(route('admin.system.index').'#offsite');
    }
}
