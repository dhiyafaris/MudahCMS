<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The long admin forms turn on the unsaved-changes bar (form[data-save-bar], handled in admin.js),
 * and the layout gives the script its words in the admin's language.
 */
class UnsavedChangesBarTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        return User::create([
            'name' => 'Owner',
            'email' => 'owner@example.com',
            'password' => Hash::make('Correct-Horse-9'),
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);
    }

    public function test_long_forms_turn_on_the_save_bar_once(): void
    {
        $admin = $this->superAdmin();

        foreach ([
            route('admin.design.customize'),
            route('admin.settings.edit'),
            route('admin.pages.create'),
            route('admin.posts.create'),
            route('admin.products.create'),
            route('admin.profile.edit'),
            route('admin.users.create'),
            route('admin.users.edit', $admin),
            route('admin.addons.settings', 'contact-form'),
        ] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'data-save-bar>'), "Expected exactly one save-bar form on $url");
        }
    }

    public function test_short_pages_leave_the_save_bar_off(): void
    {
        $admin = $this->superAdmin();

        foreach ([route('admin.dashboard'), route('admin.media.index'), route('admin.pages.index')] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('data-save-bar>', false);
        }
    }

    public function test_the_bar_text_follows_the_admin_language(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get(route('admin.settings.edit'))
            ->assertSee(json_encode(__('cms.common.unsaved_changes')), false)
            ->assertSee('cms-assets/admin.js?v=', false);

        app()->setLocale('ms');
        $this->assertSame('Ada perubahan yang belum disimpan.', __('cms.common.unsaved_changes'));
        $this->assertSame('Buang', __('cms.common.discard_changes'));
    }
}
