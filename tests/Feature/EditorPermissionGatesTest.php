<?php

namespace Tests\Feature;

use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Product;
use App\Models\Revision;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Cms;
use App\Support\PageBuilder\SectionCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditorPermissionGatesTest extends TestCase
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

    private function lockedPage(): Page
    {
        Cms::setSetting('lock_section_structure', '1', 'security');
        Cms::flushMemoryCache();

        return Page::create([
            'title' => 'Locked',
            'slug' => 'locked',
            'body' => '',
            'sections_json' => json_encode([
                SectionCatalog::make('hero', ['title' => 'Current Hero', 'bg' => 'dark']),
            ]),
            'status' => Page::STATUS_PUBLISHED,
            'show_in_nav' => true,
            'nav_order' => 3,
            'author_id' => $this->admin->id,
        ]);
    }

    public function test_editor_cannot_change_locked_structure_by_restoring_a_revision(): void
    {
        $page = $this->lockedPage();
        $oldLayout = json_encode([
            SectionCatalog::make('hero', ['title' => 'Old Hero', 'bg' => 'light']),
            SectionCatalog::make('products', ['title' => 'Shop']),
        ]);
        $rev = Revision::record(Revision::TYPE_PAGE, (string) $page->id, 'Old', [
            'title' => 'Locked', 'sections_json' => $oldLayout, 'show_in_nav' => false, 'nav_order' => 99,
        ], $this->admin->id);

        $this->actingAs($this->editor)->post(route('admin.revisions.restore', $rev))->assertRedirect();

        $page->refresh();
        $sections = $page->sections();
        $this->assertCount(1, $sections, 'the section list stays as the Super Admin locked it');
        $this->assertSame('Old Hero', $sections[0]['data']['title'], 'content may still be restored');
        $this->assertSame('dark', $sections[0]['data']['bg'], 'styling stays locked');
        $this->assertTrue((bool) $page->show_in_nav);
        $this->assertSame(3, (int) $page->nav_order);
    }

    public function test_restored_content_is_cleaned_like_a_normal_save(): void
    {
        $block = ContentBlock::create(['key' => 'hero.title', 'type' => ContentBlock::TYPE_RICHTEXT, 'label' => 'Hero', 'content' => 'Hi']);
        $rev = Revision::record(Revision::TYPE_BLOCK, $block->key, 'Hero', [
            'key' => $block->key, 'type' => ContentBlock::TYPE_RICHTEXT, 'label' => 'Hero',
            'content' => '<p>Hi</p><script>alert(1)</script><img src=x onerror=alert(1)>',
        ], $this->admin->id);

        $this->actingAs($this->editor)->post(route('admin.revisions.restore', $rev))->assertRedirect();

        $content = $block->fresh()->content;
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('onerror', $content);
    }

    public function test_editor_cannot_restore_theme_files(): void
    {
        $rev = Revision::record(Revision::TYPE_THEME_FILE, 'starter/templates/home.html', 'Theme', [
            'slug' => 'starter', 'file' => 'templates/home.html', 'content' => 'x',
        ], $this->admin->id);

        $this->actingAs($this->editor)->post(route('admin.revisions.restore', $rev))->assertForbidden();
    }

    public function test_editor_sections_do_not_switch_disabled_modules_on(): void
    {
        Cms::setSetting('module_shop', '0', 'modules');
        Cms::flushMemoryCache();

        $page = Page::create([
            'title' => 'Plain', 'slug' => 'plain', 'body' => '', 'sections_json' => '[]',
            'status' => Page::STATUS_PUBLISHED, 'author_id' => $this->admin->id,
        ]);

        $this->actingAs($this->editor)->putJson(route('admin.builder.save', $page), [
            'title' => 'Plain', 'status' => Page::STATUS_PUBLISHED,
            'sections' => [SectionCatalog::make('products', ['title' => 'Buy'])],
        ])->assertOk();

        Cms::flushMemoryCache();
        $this->assertFalse(Cms::moduleEnabled('shop'));
    }

    public function test_editor_blueprint_does_not_enable_modules_or_add_sample_data(): void
    {
        Cms::setSetting('module_shop', '0', 'modules');
        Cms::flushMemoryCache();
        Product::query()->delete();

        $page = Page::create([
            'title' => 'Plain', 'slug' => 'plain', 'body' => '', 'sections_json' => '[]',
            'status' => Page::STATUS_PUBLISHED, 'author_id' => $this->admin->id,
        ]);

        $this->actingAs($this->editor)
            ->postJson(route('admin.builder.blueprint', $page), ['blueprint' => 'ecommerce'])
            ->assertOk();

        Cms::flushMemoryCache();
        $this->assertFalse(Cms::moduleEnabled('shop'));
        $this->assertSame(0, Product::count());
    }

    public function test_payment_detail_changes_are_logged(): void
    {
        $this->actingAs($this->editor)->put(route('admin.settings.update'), [
            'site_title' => 'Kedai Kopi',
            'shop_settings_present' => '1',
            'shop_enable_duitnow' => '1',
            'shop_bank_name' => 'Maybank',
            'shop_bank_account' => '999988887777',
            'shop_bank_holder' => 'Someone Else',
        ])->assertRedirect();

        $log = SecurityLog::where('event', 'payment_details_changed')->firstOrFail();
        $this->assertStringContainsString('shop_bank_account', $log->details);
        $this->assertStringContainsString('999988887777', $log->details);
        $this->assertStringContainsString('client@example.com', $log->details);

        // Saving again with nothing changed adds no new entry.
        $this->actingAs($this->editor)->put(route('admin.settings.update'), [
            'site_title' => 'Kedai Kopi',
            'shop_settings_present' => '1',
            'shop_enable_duitnow' => '1',
            'shop_bank_name' => 'Maybank',
            'shop_bank_account' => '999988887777',
            'shop_bank_holder' => 'Someone Else',
        ]);
        $this->assertSame(1, SecurityLog::where('event', 'payment_details_changed')->count());
    }
}
