<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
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

    private string $addonManifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addonManifest = (string) file_get_contents(base_path('addons/contact-form/addon.json'));
    }

    protected function tearDown(): void
    {
        // Saving an add-on's settings writes to its real addon.json.
        file_put_contents(base_path('addons/contact-form/addon.json'), $this->addonManifest);
        parent::tearDown();
    }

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

    /**
     * admin.js knows a save worked when the next page has an .alert-success. Without it, pressing Back
     * after a good save would bring the old form back as unsaved.
     */
    public function test_every_save_bar_form_shows_the_success_message_the_script_looks_for(): void
    {
        $this->assertStringContainsString(
            "querySelector('.alert-success')",
            (string) file_get_contents(public_path('cms-assets/admin.js'))
        );

        $admin = $this->superAdmin();
        $password = 'Another-Horse-7';
        foreach ([
            [route('admin.pages.create'), ['title' => 'Saved page']],
            [route('admin.posts.create'), ['title' => 'Saved post']],
            [route('admin.products.create'), ['name' => 'Saved product', 'price' => '10']],
            [route('admin.users.create'), ['name' => 'Saved', 'email' => 'saved@example.com', 'password' => $password, 'password_confirmation' => $password]],
            [route('admin.users.edit', $admin), []],
            [route('admin.profile.edit'), []],
            [route('admin.settings.edit'), ['site_title' => 'Saved site']],
            [route('admin.design.customize'), []],
            [route('admin.addons.settings', 'contact-form'), []],
        ] as [$url, $typed]) {
            $this->flushSession();
            $html = $this->actingAs($admin->fresh())->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('alert-success', $html, $url);

            [$action, $fields] = $this->saveBarForm($html);
            $page = $this->from($url)->followingRedirects()->post($action, array_merge($fields, $typed))->assertOk()->getContent();
            $this->assertTrue(str_contains($page, 'class="alert alert-success"'), $url);
        }
    }

    public function test_a_save_that_was_turned_back_shows_no_success_message(): void
    {
        $url = route('admin.pages.create');
        $html = $this->actingAs($this->superAdmin())->get($url)->getContent();
        [$action, $fields] = $this->saveBarForm($html);

        $this->from($url)->followingRedirects()->post($action, ['title' => ''] + $fields)
            ->assertOk()->assertDontSee('alert-success', false)->assertSee('alert-danger', false);
    }

    /**
     * What the browser would send for the untouched form.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function saveBarForm(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new DOMXPath($dom);
        $form = $xpath->query('//form[@data-save-bar]')->item(0);
        $pairs = [];
        foreach ($xpath->query('.//input[@name]|.//textarea[@name]|.//select[@name]', $form) as $field) {
            $type = $field->getAttribute('type');
            if ($field->hasAttribute('disabled') || in_array($type, ['file', 'submit', 'button'], true)
                || (in_array($type, ['checkbox', 'radio'], true) && ! $field->hasAttribute('checked'))) {
                continue;
            }
            $value = match ($field->nodeName) {
                'textarea' => $field->textContent,
                'select' => ($xpath->query('.//option[@selected]', $field)->item(0) ?? $xpath->query('.//option', $field)->item(0))?->getAttribute('value'),
                default => $field->hasAttribute('value') ? $field->getAttribute('value') : ($type === 'checkbox' ? 'on' : ''),
            };
            $pairs[] = urlencode($field->getAttribute('name')).'='.urlencode((string) $value);
        }
        parse_str(implode('&', $pairs), $fields);

        return [$form->getAttribute('action'), $fields];
    }
}
