<?php

namespace Tests\Feature;

use App\Models\AiApiToken;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\Security\SessionList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountsAndTokenScopeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->editor = User::where('email', 'client@example.com')->firstOrFail();
    }

    private function giveEditorTwoFactor(): void
    {
        $this->editor->forceFill([
            'two_factor_method' => 'totp',
            'two_factor_secret' => Crypt::encryptString('JBSWY3DPEHPK3PXP'),
            'two_factor_confirmed_at' => now(),
        ]);
        $this->editor->storeRecoveryCodes(['AAAA-BBBB']);
        $this->editor->save();
    }

    private function fakeSession(User $user, string $id, string $agent): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '203.0.113.7',
            'user_agent' => $agent,
            'payload' => base64_encode(serialize([])),
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_super_admin_can_reset_another_users_two_factor_with_their_password(): void
    {
        config(['session.driver' => 'database']);
        $this->giveEditorTwoFactor();
        $this->fakeSession($this->editor, str_repeat('a', 40), 'Mozilla/5.0 (iPhone) Safari/604.1');

        $this->actingAs($this->admin)
            ->get(route('admin.users.edit', $this->editor))
            ->assertOk()
            ->assertSee(route('admin.users.reset-2fa', $this->editor), false);

        $this->actingAs($this->admin)
            ->post(route('admin.users.reset-2fa', $this->editor), ['admin_password' => 'wrong'])
            ->assertSessionHasErrors('admin_password');
        $this->assertTrue($this->editor->fresh()->hasTwoFactorEnabled());

        $this->actingAs($this->admin)
            ->post(route('admin.users.reset-2fa', $this->editor), ['admin_password' => 'password'])
            ->assertRedirect(route('admin.users.edit', $this->editor));

        $fresh = $this->editor->fresh();
        $this->assertFalse($fresh->hasTwoFactorEnabled());
        $this->assertNull($fresh->two_factor_secret);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $this->editor->id)->count());
        $this->assertTrue(SecurityLog::where('event', '2fa_reset_by_admin')->exists());
    }

    public function test_editors_cannot_reset_two_factor_and_admins_cannot_reset_their_own(): void
    {
        $this->giveEditorTwoFactor();

        $this->actingAs($this->editor)
            ->post(route('admin.users.reset-2fa', $this->admin), ['admin_password' => 'password'])
            ->assertForbidden();

        $this->admin->forceFill(['two_factor_method' => 'totp', 'two_factor_secret' => Crypt::encryptString('X'), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->admin)
            ->post(route('admin.users.reset-2fa', $this->admin), ['admin_password' => 'password'])
            ->assertSessionHasErrors('admin_password');
        $this->assertTrue($this->admin->fresh()->hasTwoFactorEnabled());
    }

    public function test_profile_lists_devices_and_signs_out_only_your_own_other_ones(): void
    {
        config(['session.driver' => 'database']);
        $mine = str_repeat('b', 40);
        $theirs = str_repeat('c', 40);
        $this->fakeSession($this->editor, $mine, 'Mozilla/5.0 (Windows NT 10.0) Chrome/130.0 Safari/537.36');
        $this->fakeSession($this->admin, $theirs, 'Mozilla/5.0 (Macintosh; Mac OS X) Firefox/130.0');

        $this->actingAs($this->editor)
            ->get(route('admin.profile.edit'))
            ->assertOk()
            ->assertSee('Chrome / Windows')
            ->assertDontSee('Firefox / macOS');

        // Someone else's session id is ignored.
        $this->actingAs($this->editor)->delete(route('admin.profile.sessions.destroy', $theirs))->assertRedirect();
        $this->assertTrue(DB::table('sessions')->where('id', $theirs)->exists());

        $this->actingAs($this->editor)->delete(route('admin.profile.sessions.destroy', $mine))->assertRedirect();
        $this->assertFalse(DB::table('sessions')->where('id', $mine)->exists());
    }

    public function test_device_labels_never_show_the_raw_user_agent(): void
    {
        $this->assertSame('Edge / Windows', SessionList::describe('Mozilla/5.0 (Windows NT 10.0) Chrome/130 Safari/537 Edg/130'));
        $this->assertSame('Safari / iOS', SessionList::describe('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Safari/604.1'));
        $this->assertSame(__('cms.security.device_unknown'), SessionList::describe('curl/8.0'));
    }

    public function test_token_limited_to_slugs_cannot_touch_other_themes(): void
    {
        $plain = AiApiToken::issue($this->admin, 'Scoped', ['themes:read', 'themes:write', 'themes:publish'], null, ['client-acme'])['plain_text'];
        $headers = ['Authorization' => 'Bearer '.$plain];

        $this->postJson('/api/ai/v1/themes', ['slug' => 'other-theme', 'files' => ['theme.json' => '{}']], $headers)
            ->assertForbidden();
        $this->postJson('/api/ai/v1/themes/starter/publish', [], $headers)->assertForbidden();
        $this->getJson('/api/ai/v1/themes/starter', $headers)->assertForbidden();
        $this->assertSame('starter', Cms::activeTheme());

        $mcp = $this->postJson('/api/ai/v1/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'publish_theme', 'arguments' => ['slug' => 'starter']],
        ], $headers)->assertOk();
        $this->assertTrue($mcp->json('result.isError'));
    }

    public function test_token_form_saves_slug_list_and_rejects_bad_slugs(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.ai-themes.tokens.create'), ['token_name' => 'Bad', 'current_password' => 'password', 'theme_slugs' => '../vendor'])
            ->assertSessionHasErrors('theme_slugs');

        $this->actingAs($this->admin)
            ->post(route('admin.ai-themes.tokens.create'), ['token_name' => 'Good', 'current_password' => 'password', 'theme_slugs' => 'client-acme, client-b client-acme'])
            ->assertSessionHasNoErrors();

        $token = AiApiToken::where('name', 'Good')->firstOrFail();
        $this->assertSame(['client-acme', 'client-b'], $token->theme_slugs);
        $this->assertTrue($token->allowsSlug('client-b'));
        $this->assertFalse($token->allowsSlug('starter'));
    }
}
