<?php

// One person saving something, in a PHP process of its own: loads the app, waits for the start signal,
// then sends one request. Prints the status and the problems it reported, or with a fourth value (a pattern)
// what the pattern finds on the page. Guests send to /login. Used by SavesAtTheSameMomentTest.
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

require __DIR__.'/../../vendor/autoload.php';
// Windows drops the empty DB_URL the test passes, and one in .env would win over the test's own database.
$_ENV['DB_URL'] = $_SERVER['DB_URL'] = '';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$method, $url, $data, $find] = json_decode((string) getenv('TEST_REQUEST'), true) + [3 => null];
if (! str_ends_with($url, '/login')) {
    Auth::setUser(User::query()->where('role', User::ROLE_SUPER_ADMIN)->firstOrFail());
}
echo "ready\n";
fgets(STDIN);
$response = $app->make(Kernel::class)->handle(Request::create($url, $method, $data, server: ['HTTP_ACCEPT' => str_contains($url, 'checkout') ? 'application/json' : 'text/html']));
if ($find !== null) {
    preg_match($find, (string) $response->getContent(), $found);
    exit(json_encode([$response->getStatusCode(), [], $found[1] ?? null]));
}
$errors = session('errors');
$errors = is_array($errors) ? ($errors['default']['messages'] ?? []) : ($errors?->getBag('default')->messages() ?? []);
echo json_encode([$response->getStatusCode(), array_keys($errors), $response->exception?->getMessage() ?? ($response->isClientError() ? $response->getContent() : null)]);
