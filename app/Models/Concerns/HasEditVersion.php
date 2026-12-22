<?php

namespace App\Models\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\ViewErrorBag;

/**
 * Notices when someone else saved the same page or post while it was open in an editor. The editor
 * sends back the version it opened; a different one means the content changed in the meantime.
 */
trait HasEditVersion
{
    public function editVersion(): string
    {
        return sha1((string) json_encode(Arr::except($this->getRawOriginal(), ['created_at', 'updated_at'])));
    }

    /**
     * The version the edit form sends back. A form that returns with a mistake in it still sends the
     * one first opened, or the check would miss a change made since. After the warning itself it
     * sends the new one, so saving again goes through.
     */
    public function formEditVersion(ViewErrorBag $errors): string
    {
        return $errors->has('edit_version') ? $this->editVersion() : (string) old('edit_version', $this->editVersion());
    }

    public function changedSinceOpened(Request $request): bool
    {
        $opened = $request->input('edit_version');

        return is_string($opened) && $opened !== '' && $opened !== $this->editVersion();
    }
}
