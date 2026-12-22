<?php

namespace App\Models\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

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

    public function changedSinceOpened(Request $request): bool
    {
        $opened = $request->input('edit_version');

        return is_string($opened) && $opened !== '' && $opened !== $this->editVersion();
    }
}
