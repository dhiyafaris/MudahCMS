<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Product;
use App\Models\User;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProductsShownOnTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Page::withTrash()->where('sections_json', 'like', '%products%')->update(['sections_json' => null]);
        Cms::setSetting('module_shop', '1', 'general');
        $this->admin = User::where('role', User::ROLE_SUPER_ADMIN)->firstOrFail();
        $this->editor = User::where('role', '!=', User::ROLE_SUPER_ADMIN)->firstOrFail();
        Product::query()->update(['is_active' => false]);
        $this->product();
    }

    private function product(): Product
    {
        return Product::create(['name' => 'Kopi', 'slug' => 'kopi-'.uniqid(), 'price_sen' => 1500, 'stock_status' => Product::STOCK_IN_STOCK, 'is_active' => true]);
    }

    private function page(string $title, string $status, mixed $sections, bool $home = false): Page
    {
        $page = new Page;
        $page->forceFill(['title' => $title, 'slug' => 'p-'.uniqid(), 'status' => $status, 'is_home' => $home, 'sections_json' => is_string($sections) ? $sections : json_encode($sections)])->save();

        return $page;
    }

    private function screen(?User $user = null)
    {
        Cms::flushMemoryCache();

        return $this->actingAs($user ?? $this->admin)->get(route('admin.products.index'))->assertOk();
    }

    public function test_the_steps_show_until_a_public_page_has_the_products(): void
    {
        $this->screen()->assertSee(__('cms.products.not_shown'))->assertSee(__('cms.products.not_shown_steps')[1])->assertSee(route('admin.builder.home'));

        $page = $this->page('Our <b>shop</b>', 'draft', [['type' => 'hero', 'data' => []], ['type' => 'products', 'data' => []]]);
        $this->screen()->assertSee(__('cms.products.not_shown_draft', ['page' => 'Our <b>shop</b>']))->assertSee(route('admin.builder.edit', $page))
            ->assertDontSee('Our <b>shop</b>', false)->assertDontSee(__('cms.products.not_shown_steps')[1]);

        $page->update(['status' => 'published']);
        $this->screen()->assertSee(__('cms.products.shown_on'))->assertSee($page->publicUrl())->assertDontSee(__('cms.products.not_shown'));

        $page->moveToTrash();
        $this->screen()->assertSee(__('cms.products.not_shown'));
    }

    public function test_nothing_is_said_without_an_active_product_or_with_the_shop_off(): void
    {
        Product::query()->update(['is_active' => false]);
        $this->screen()->assertDontSee(__('cms.products.not_shown'))->assertDontSee(__('cms.products.shown_on'));

        $this->product();
        Cms::setSetting('module_shop', '0', 'general');
        $this->screen()->assertDontSee(__('cms.products.not_shown'))->assertDontSee(__('cms.products.shown_on'));
    }

    public function test_pages_that_only_mention_products_or_are_broken_do_not_count(): void
    {
        $this->page('Words', 'published', [['type' => 'richtext', 'data' => ['body' => 'Our "products" are great', 'type' => 'products']]]);
        foreach (['{"products"', '"products"', '["products",{"type":["products"]},null]'] as $broken) {
            $this->page('Broken', 'published', $broken);
        }
        $this->screen()->assertSee(__('cms.products.not_shown'));
    }

    public function test_an_editor_who_cannot_add_sections_is_told_who_can(): void
    {
        $this->screen($this->editor)->assertSee(route('admin.builder.home'));
        Cms::setSetting('lock_section_structure', '1', 'general');
        $this->screen($this->editor)->assertSee(__('cms.products.not_shown_locked'))->assertDontSee(__('cms.products.not_shown_steps')[1]);
        $this->screen()->assertSee(__('cms.products.not_shown_steps')[1]);
    }

    public function test_a_theme_homepage_with_the_products_counts_until_a_built_homepage_replaces_it(): void
    {
        $themes = storage_path('framework/testing/themes-'.uniqid());
        File::copyDirectory(base_path('themes/starter'), $themes.'/starter');
        File::append($themes.'/starter/templates/home.html', '{{#each products}}{{ name }}{{/each}}');
        config(['cms.themes_path' => $themes]);
        Cms::setSetting('active_theme', 'starter', 'general');
        try {
            $this->screen()->assertSee(__('cms.products.shown_on'))->assertSee(__('cms.products.theme_home'));

            Page::withTrash()->where('is_home', true)->update(['is_home' => false]);
            $this->page('Home', 'published', [['type' => 'hero', 'data' => []]], true);
            $this->screen()->assertSee(__('cms.products.not_shown'));
        } finally {
            File::deleteDirectory($themes);
        }
    }
}
