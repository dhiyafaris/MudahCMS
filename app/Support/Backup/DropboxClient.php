<?php

namespace App\Support\Backup;

use App\Support\LongTask;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The few Dropbox calls backups need. The app only sees its own folder in the owner's Dropbox. It signs in
 * without an app secret (PKCE), because Mudah CMS is open source and could not keep one.
 *
 * Every problem is a RuntimeException with a message for the owner.
 */
final class DropboxClient
{
    private const SCOPES = ['files.content.read', 'files.content.write', 'files.metadata.read'];

    /** Bigger files go up in pieces of this size, so one slow request can't take minutes. A multiple of 4 MB, as Dropbox asks. */
    private const PIECE = 8 * 1024 * 1024;

    /** The error code when Dropbox won't take or give this one file, while others are fine. */
    public const REFUSED = 409;

    private ?string $accessToken = null;

    public function __construct(private readonly string $refreshToken, private readonly int $pieceBytes = self::PIECE) {}

    // ---- Connecting ----

    public static function available(): bool
    {
        return self::appKey() !== '';
    }

    private static function appKey(): string
    {
        return trim((string) config('cms.dropbox_app_key'));
    }

    /** The page where the owner allows access. Dropbox then shows a code to copy, as no return address is given. */
    public static function authorizeUrl(string $verifier): string
    {
        return 'https://www.dropbox.com/oauth2/authorize?'.http_build_query([
            'client_id' => self::appKey(),
            'response_type' => 'code',
            'token_access_type' => 'offline',
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]);
    }

    /** Trades the code the owner pasted for a lasting token. */
    public static function exchange(string $code, string $verifier): string
    {
        $answer = self::token(['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier], __('cms.offsite.dropbox_bad_code'));
        if (array_diff(self::SCOPES, explode(' ', (string) ($answer['scope'] ?? ''))) !== []) {
            throw new RuntimeException(__('cms.offsite.dropbox_permissions', ['list' => implode(', ', self::SCOPES)]));
        }

        return is_string($answer['refresh_token'] ?? null) ? $answer['refresh_token'] : throw new RuntimeException(__('cms.offsite.dropbox_bad_code'));
    }

    /** @return array<string, mixed> */
    private static function token(array $fields, string $refused): array
    {
        try {
            $response = Http::connectTimeout(10)->timeout(20)->asForm()
                ->post('https://api.dropboxapi.com/oauth2/token', $fields + ['client_id' => self::appKey()]);
        } catch (ConnectionException $e) {
            throw self::unreachable($e);
        }
        if ($response->successful() && is_array($response->json())) {
            return $response->json();
        }
        // Dropbox's own words, such as "code has expired". They never repeat the code or token.
        Log::warning('Dropbox refused to sign in ('.$response->status().'): '.Str::limit((string) $response->json('error').' '.(string) $response->json('error_description'), 300));
        throw new RuntimeException($response->status() === 400 ? $refused : __('cms.offsite.dropbox_busy'));
    }

    public function revoke(): void
    {
        $this->call('auth/token/revoke', null);
    }

    // ---- Files ----

    /**
     * What is directly in a folder, or everything below it. A folder that doesn't exist is empty.
     *
     * @return list<array{tag: string, name: string, path: string, size: int, time: int}>
     */
    public function list(string $folder, bool $everythingBelow = false): array
    {
        $entries = [];
        $page = $this->call('files/list_folder', ['path' => $folder, 'recursive' => $everythingBelow], missing: ['entries' => []]);
        while (true) {
            foreach ((array) ($page['entries'] ?? []) as $entry) {
                $entries[] = [
                    'tag' => (string) ($entry['.tag'] ?? ''),
                    'name' => (string) ($entry['name'] ?? ''),
                    'path' => (string) ($entry['path_display'] ?? ''),
                    'size' => (int) ($entry['size'] ?? 0),
                    'time' => (int) strtotime((string) ($entry['server_modified'] ?? '')),
                ];
            }
            if (($page['has_more'] ?? false) !== true) {
                return $entries;
            }
            $page = $this->call('files/list_folder/continue', ['cursor' => $page['cursor']]);
        }
    }

    public function upload(string $from, string $to): void
    {
        $file = @fopen($from, 'rb');
        if (! $file) {
            throw new RuntimeException(__('cms.system.backup_failed'));
        }
        $commit = ['path' => $to, 'mode' => 'overwrite', 'mute' => true];
        try {
            $piece = (string) stream_get_contents($file, $this->pieceBytes);
            $left = (int) filesize($from) - strlen($piece);
            if ($left <= 0) {
                $this->sendContent('files/upload', $commit, $piece);

                return;
            }

            $session = $this->sendContent('files/upload_session/start', ['close' => false], $piece)['session_id'] ?? '';
            for ($sent = strlen($piece); $left > 0; $sent += strlen($piece)) {
                $piece = (string) stream_get_contents($file, $this->pieceBytes);
                if ($piece === '') {
                    // The file got shorter while it was being read.
                    throw new RuntimeException(__('cms.system.backup_failed'));
                }
                $left -= strlen($piece);
                $cursor = ['session_id' => $session, 'offset' => $sent];
                $left > 0
                    ? $this->sendContent('files/upload_session/append_v2', ['cursor' => $cursor, 'close' => false], $piece)
                    : $this->sendContent('files/upload_session/finish', ['cursor' => $cursor, 'commit' => $commit], $piece);
            }
        } finally {
            fclose($file);
        }
    }

    /** Writes the file only when all of it arrived. */
    public function download(string $path, string $to, int $size): void
    {
        BackupManager::requireSpace($size);
        LongTask::allow(600);
        try {
            $response = $this->send(fn (PendingRequest $http) => $http->timeout(540)->sink($to)
                ->withHeaders(['Dropbox-API-Arg' => json_encode(['path' => $path])])
                ->withBody('', 'application/octet-stream')
                ->post('https://content.dropboxapi.com/2/files/download'));
            if (! $response->successful()) {
                throw $this->problem($response->status(), (string) @file_get_contents($to, false, null, 0, 2000));
            }
            clearstatcache(true, $to);
            if (@filesize($to) !== $size) {
                throw new RuntimeException(__('cms.offsite.dropbox_unreachable'));
            }
        } catch (RuntimeException $e) {
            File::delete($to);
            throw $e;
        }
    }

    public function delete(string $path): void
    {
        $this->call('files/delete_v2', ['path' => $path]);
    }

    // ---- Requests ----

    /**
     * @param  array<string, mixed>|null  $missing  what to answer when the path doesn't exist
     * @return array<string, mixed>
     */
    private function call(string $name, ?array $data, ?array $missing = null): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http->timeout(30)
            ->withBody((string) json_encode($data), 'application/json')->post('https://api.dropboxapi.com/2/'.$name));
        if ($missing !== null && $response->status() === 409 && str_starts_with((string) $response->json('error_summary'), 'path/not_found')) {
            return $missing;
        }

        return $this->answer($response);
    }

    /** @return array<string, mixed> */
    private function sendContent(string $name, array $about, string $content): array
    {
        LongTask::allow(180);

        return $this->answer($this->send(fn (PendingRequest $http) => $http->timeout(120)
            ->withHeaders(['Dropbox-API-Arg' => json_encode($about)])
            ->withBody($content, 'application/octet-stream')->post('https://content.dropboxapi.com/2/'.$name)));
    }

    /** @param callable(PendingRequest): Response $request */
    private function send(callable $request): Response
    {
        $this->accessToken ??= (string) (self::token(['grant_type' => 'refresh_token', 'refresh_token' => $this->refreshToken], __('cms.offsite.dropbox_reconnect'))['access_token'] ?? '');
        try {
            return $request(Http::connectTimeout(10)->withToken($this->accessToken));
        } catch (ConnectionException $e) {
            throw self::unreachable($e);
        }
    }

    private static function unreachable(ConnectionException $e): RuntimeException
    {
        // The reason (a timeout, or a host without security certificates) is for whoever looks after the hosting.
        Log::warning('Dropbox could not be reached: '.$e->getMessage());

        return new RuntimeException(__('cms.offsite.dropbox_unreachable'));
    }

    /** @return array<string, mixed> */
    private function answer(Response $response): array
    {
        return $response->successful() ? (array) $response->json() : throw $this->problem($response->status(), $response->body());
    }

    private function problem(int $status, string $body): RuntimeException
    {
        $says = json_decode($body, true);
        $says = is_array($says) && is_string($says['error_summary'] ?? null) ? $says['error_summary'] : 'HTTP '.$status;
        Log::warning("Dropbox refused a backup request ({$status}): {$says}");

        return match (true) {
            $status === 401 => new RuntimeException(__('cms.offsite.dropbox_reconnect')),
            str_contains($says, 'insufficient_space') => new RuntimeException(__('cms.offsite.dropbox_full')),
            $status === 429, $status >= 500, str_contains($says, 'too_many_write_operations') => new RuntimeException(__('cms.offsite.dropbox_busy')),
            default => new RuntimeException(__('cms.offsite.dropbox_error', ['error' => $says]), $status === 409 ? self::REFUSED : 0),
        };
    }
}
