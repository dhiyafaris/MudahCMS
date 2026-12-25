<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\User;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EditClashAndRestoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        $this->admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->actingAs($this->admin);
    }

    /** The version a form holds, read from its page like a browser does. */
    private function opened(string $url): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/name="edit_version" value="([0-9a-f]+)"/', $html, $m), $url);

        return $m[1];
    }

    public function test_settings_warn_when_someone_else_saved_first(): void
    {
        $url = route('admin.settings.edit');
        $form = ['active_theme' => Cms::activeTheme(), 'site_locale' => 'en'];
        $opened = $this->opened($url);
        Cms::setSetting('phone', '03-1111', 'contact');

        $this->from($url)->put(route('admin.settings.update'), $form + ['site_title' => 'Typed by me', 'phone' => '', 'edit_version' => $opened])
            ->assertRedirect($url);
        $this->assertSame('03-1111', Cms::setting('phone'));

        // The form keeps what was typed and carries the new version, so saving again goes through.
        $html = $this->get($url)->assertSee('Typed by me')->assertSee(__('cms.common.edit_clash_no_history'))->getContent();
        preg_match('/name="edit_version" value="([0-9a-f]+)"/', $html, $m);
        $this->assertNotSame($opened, $m[1]);
        $this->put(route('admin.settings.update'), $form + ['site_title' => 'Typed by me', 'phone' => '03-2222', 'edit_version' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame('03-2222', Cms::setting('phone'));
    }

    public function test_settings_that_change_by_themselves_do_not_count_as_a_clash(): void
    {
        $opened = $this->opened(route('admin.settings.edit'));
        Cms::setSetting('backup_auto_failed_at', (string) now(), 'technical');
        Cms::setSetting('update_next_check', '123', 'updates');
        $this->assertSame($opened, $this->opened(route('admin.settings.edit')));
    }

    public function test_design_warns_and_keeps_what_was_typed(): void
    {
        $url = route('admin.design.customize');
        $opened = $this->opened($url);
        Cms::setSetting('footer_description', 'Theirs', 'design');

        $form = ['typo_layout_present' => '1', 'footer_config_present' => '1', 'footer_description' => 'Mine', 'card_style' => 'flat', 'footer_show_contact' => '1', 'footer_link_labels' => ['Promo'], 'footer_link_urls' => ['/promo'], 'edit_version' => $opened];
        $before = Revision::count();
        $this->from($url)->put(route('admin.design.update'), $form)->assertSessionHasErrors('edit_version');
        $this->assertSame('Theirs', Cms::setting('footer_description'));
        $this->assertSame($before, Revision::count());
        $html = $this->get($url)->assertSee('Mine')->assertDontSee('Theirs')->assertSee('value="/promo"', false)->getContent();
        $this->assertMatchesRegularExpression('/name="footer_show_contact" value="1" checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="footer_show_socials" value="1" checked/', $html);
        $this->put(route('admin.design.update'), ['edit_version' => $this->opened(route('admin.design.customize'))] + $form)->assertSessionHasNoErrors();
        $this->assertSame('Mine', Cms::setting('footer_description'));
    }

    public function test_products_warn_about_edits_but_not_about_orders(): void
    {
        $product = Product::create(['name' => 'Kopi', 'slug' => 'kopi', 'price_sen' => 100, 'stock_status' => 'in_stock', 'stock_qty' => 5, 'is_active' => true]);
        $url = route('admin.products.edit', $product);
        $form = ['name' => 'Kopi O', 'price' => '2.00', 'stock_status' => 'in_stock', 'stock_status_was' => 'in_stock', 'stock_qty' => '5', 'stock_qty_was' => '5', 'is_active' => '1'];
        $opened = $this->opened($url);

        $product->update(['stock_qty' => 3]); // an order
        $this->put(route('admin.products.update', $product), $form + ['edit_version' => $opened])->assertSessionHasNoErrors();
        $this->assertSame([3, 200], [$product->refresh()->stock_qty, $product->price_sen]);

        $opened = $this->opened($url);
        $product->update(['price_sen' => 900]); // another person
        $this->from($url)->put(route('admin.products.update', $product), $form + ['edit_version' => $opened])->assertSessionHasErrors('edit_version');
        $this->assertSame(900, $product->refresh()->price_sen);
    }

    /** The other save lands after this request read the page but before it writes: the moment the old check missed. */
    public function test_a_save_that_lands_in_between_is_noticed(): void
    {
        $page = Page::create(['title' => 'Info', 'slug' => 'info', 'body' => 'Old', 'status' => 'published']);
        $post = Post::create(['title' => 'News', 'slug' => 'news-1', 'body' => 'Old', 'status' => 'draft']);
        foreach ([[$page, 'admin.pages'], [$post, 'admin.posts']] as [$model, $route]) {
            $opened = $this->opened(route($route.'.edit', $model));
            $done = false;
            $model::retrieved(function ($loaded) use (&$done, $model): void {
                if (! $done && $loaded->is($model)) {
                    $done = true;
                    DB::table($model->getTable())->where('id', $model->id)->update(['body' => 'Theirs']);
                }
            });
            $this->put(route($route.'.update', $model), ['title' => 'Mine', 'body' => 'Mine', 'status' => 'draft', 'edit_version' => $opened])
                ->assertSessionHasErrors('edit_version');
            $this->assertTrue($done);
            $this->assertSame('Theirs', $model->refresh()->body);
        }
    }

    public function test_restoring_brings_back_empty_fields_and_an_ordinary_page(): void
    {
        $page = Page::create(['title' => 'Info', 'slug' => 'info', 'body' => 'First', 'status' => 'published']);
        Revision::record(Revision::TYPE_PAGE, (string) $page->id, 'x', $page->fresh()->revisionPayload());
        $page->update(['meta_title' => 'New', 'featured_image' => '/uploads/a.jpg', 'hide_header' => true, 'sections_json' => json_encode([['id' => 'a', 'type' => 'rich_text', 'props' => []]])]);

        $this->post(route('admin.revisions.restore', Revision::latest('id')->first()))->assertSessionHasNoErrors();
        $page->refresh();
        $this->assertNull($page->meta_title);
        $this->assertNull($page->featured_image);
        $this->assertNull($page->sections_json);
        $this->assertFalse((bool) $page->hide_header);
        $this->assertSame('First', $page->body);

        // A version kept by an older release has no such field: it stays as it is.
        $page->update(['meta_title' => 'Stays']);
        $old = Revision::record(Revision::TYPE_PAGE, (string) $page->id, 'x', ['title' => 'Info', 'body' => 'First']);
        $this->post(route('admin.revisions.restore', $old));
        $this->assertSame('Stays', $page->refresh()->meta_title);
    }

    public function test_the_page_form_sends_builder_pages_to_the_builder(): void
    {
        $page = Page::create(['title' => 'Info', 'slug' => 'info', 'body' => 'Kept', 'status' => 'published', 'sections_json' => json_encode([['id' => 'a', 'type' => 'rich_text', 'props' => []]])]);
        $this->assertTrue($page->hasSections());
        $this->get(route('admin.pages.edit', $page))->assertOk()->assertDontSee('name="body"', false)->assertSee(route('admin.builder.edit', $page), false);
        $this->put(route('admin.pages.update', $page), ['title' => 'Info 2', 'status' => 'published'])->assertSessionHasNoErrors();
        $this->assertSame(['Info 2', 'Kept'], [$page->refresh()->title, $page->body]);

        $plain = Page::create(['title' => 'Plain', 'slug' => 'plain', 'body' => 'x', 'status' => 'published']);
        $this->get(route('admin.pages.edit', $plain))->assertSee('name="body"', false);
    }
}
