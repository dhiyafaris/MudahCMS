<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Revision;
use App\Models\User;
use App\Support\Cms;
use App\Support\Shop\StockKeeper;
use App\Support\Trash;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->owner = User::query()->where('role', User::ROLE_SUPER_ADMIN)->first() ?? User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->client = User::factory()->create(['role' => User::ROLE_EDITOR, 'is_active' => true]);
        foreach (['blog', 'shop'] as $module) {
            Cms::setSetting('module_'.$module, '1', 'modules');
        }
        Cms::setSetting('setup_completed', '1', 'technical');
    }

    private function page(string $slug = 'about-shop', array $more = []): Page
    {
        return Page::create(['title' => 'About Shop', 'slug' => $slug, 'body' => 'Hello', 'status' => 'published', 'show_in_nav' => true, ...$more]);
    }

    private function product(array $more = []): Product
    {
        return Product::create(['name' => 'Kopi Tarik', 'slug' => 'kopi-tarik', 'price_sen' => 500, 'stock_status' => 'in_stock', 'stock_qty' => 5, 'is_active' => true, ...$more]);
    }

    public function test_a_page_leaves_the_site_and_comes_back_as_a_draft(): void
    {
        $page = $this->page();
        $this->get('/about-shop')->assertOk();
        $this->get('/sitemap.xml')->assertSee('about-shop');

        $this->actingAs($this->client)->delete(route('admin.pages.destroy', $page))->assertSessionHasNoErrors();
        $this->get('/about-shop')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('about-shop');
        $this->assertFalse(Cms::navPages()->contains('id', $page->id));
        $this->get(route('admin.pages.index'))->assertDontSee('About Shop')->assertSee(__('cms.trash.title').' (1)');
        $this->get(route('admin.pages.edit', $page->id))->assertNotFound();
        $this->get(route('admin.builder.edit', $page->id))->assertNotFound();
        $this->get(route('admin.pages.trash'))->assertSee('About Shop')->assertSee('/about-shop')->assertDontSee('~')
            ->assertSee(trans_choice('cms.trash.days_left', 30));

        $this->patch(route('admin.pages.trash.put-back', $page->id))->assertSessionHasNoErrors();
        $page->refresh();
        $this->assertSame(['about-shop', 'draft', null, 'Hello'], [$page->slug, $page->status, $page->trashed_at, $page->body]);
        $this->patch(route('admin.pages.trash.put-back', $page->id))->assertSessionHasErrors('trash');
    }

    public function test_the_old_address_can_be_used_again_and_the_page_put_back_gets_another(): void
    {
        $old = $this->page();
        $this->actingAs($this->owner)->delete(route('admin.pages.destroy', $old));
        $this->post(route('admin.pages.store'), ['title' => 'New', 'slug' => 'about-shop', 'status' => 'published'])->assertSessionHasNoErrors();
        $new = Page::query()->where('slug', 'about-shop')->firstOrFail();

        $this->delete(route('admin.pages.destroy', $new))->assertSessionHasNoErrors();
        $this->patch(route('admin.pages.trash.put-back', $new->id));
        $this->patch(route('admin.pages.trash.put-back', $old->id))->assertSessionHas('success', __('cms.trash.put_back_pages', ['name' => 'About Shop', 'address' => 'about-shop-2']));
        $this->assertSame(['about-shop', 'about-shop-2'], [$new->fresh()->slug, $old->fresh()->slug]);
    }

    public function test_the_home_page_stays_and_an_extra_one_comes_back_as_an_ordinary_page(): void
    {
        $home = Page::home() ?? $this->page('home', ['is_home' => true]);
        $extra = $this->page('extra', ['is_home' => true]);
        $this->actingAs($this->owner)->delete(route('admin.pages.destroy', $home))->assertSessionHasErrors('page');
        $this->delete(route('admin.pages.destroy', $extra))->assertSessionHasNoErrors();
        $this->patch(route('admin.pages.trash.put-back', $extra->id));
        $this->assertFalse($extra->fresh()->is_home);
        $this->assertSame($home->id, Page::home()->id);
    }

    public function test_articles_and_products_go_and_come_back_hidden(): void
    {
        $post = Post::create(['title' => 'Raya Sale', 'slug' => 'raya-sale', 'body' => 'x', 'status' => 'published', 'published_at' => now()->subDay()]);
        $product = $this->product();
        $this->actingAs($this->client);
        $this->delete(route('admin.posts.destroy', $post))->assertSessionHasNoErrors();
        $this->delete(route('admin.products.destroy', $product))->assertSessionHasNoErrors();
        $this->get(Cms::blogUrl('raya-sale'))->assertNotFound();
        $this->get(route('admin.posts.trash'))->assertSee('Raya Sale');
        $this->get(route('admin.products.trash'))->assertSee('Kopi Tarik');
        $this->assertSame(0, Product::query()->whereKey($product->id)->count());

        $this->patch(route('admin.posts.trash.put-back', $post->id));
        $this->patch(route('admin.products.trash.put-back', $product->id));
        $this->assertSame(['raya-sale', 'draft'], [$post->fresh()->slug, $post->fresh()->status]);
        $this->assertNotNull($post->fresh()->published_at);
        $this->assertSame(['kopi-tarik', false], [$product->fresh()->slug, $product->fresh()->is_active]);
    }

    public function test_only_a_super_admin_deletes_forever_and_the_versions_go_too(): void
    {
        $page = $this->page();
        Revision::record(Revision::TYPE_PAGE, (string) $page->id, 'About', $page->revisionPayload());
        $kept = Revision::record(Revision::TYPE_POST, (string) $page->id, 'Same number, but an article', []);
        $this->actingAs($this->owner)->delete(route('admin.pages.trash.destroy', $page->id))->assertSessionHasErrors('trash');
        $this->assertNotNull($page->fresh());
        $page->moveToTrash();

        $this->actingAs($this->client)->get(route('admin.pages.trash'))->assertDontSee(__('cms.trash.delete_forever'));
        $this->delete(route('admin.pages.trash.destroy', $page->id))->assertForbidden();
        $this->actingAs($this->owner)->delete(route('admin.pages.trash.destroy', $page->id))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('pages', ['id' => $page->id]);
        $this->assertSame([$kept->id], Revision::query()->where('resource_key', (string) $page->id)->pluck('id')->all());
    }

    public function test_a_locked_client_can_not_reach_the_trash_for_pages(): void
    {
        $page = $this->page();
        $page->moveToTrash();
        Cms::setSetting('lock_section_structure', '1', 'general');
        $this->actingAs($this->client)->get(route('admin.pages.trash'))->assertForbidden();
        $this->patch(route('admin.pages.trash.put-back', $page->id))->assertForbidden();
        $this->get(route('admin.pages.index'))->assertOk()->assertDontSee(route('admin.pages.trash'));
        $this->get(route('admin.posts.trash'))->assertOk();
    }

    public function test_items_are_removed_after_30_days_from_an_ordinary_visit(): void
    {
        [$old, $recent, $live] = [$this->page('old'), $this->page('recent'), $this->page('live')];
        $old->moveToTrash();
        $this->travel(29)->days();
        $recent->moveToTrash();
        $this->get('/live')->assertOk();
        $this->assertSame(1, $old->fresh()->trashDaysLeft());

        $this->travel(26)->hours();
        $this->get('/live')->assertOk();
        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($live->fresh());
    }

    public function test_an_old_version_of_something_in_the_trash_says_where_it_is(): void
    {
        $page = $this->page();
        $revision = Revision::record(Revision::TYPE_PAGE, (string) $page->id, 'About', $page->revisionPayload());
        $page->moveToTrash();
        $this->actingAs($this->owner)->post(route('admin.revisions.restore', $revision))
            ->assertSessionHasErrors(['revision' => __('cms.revisions.target_in_trash')]);
        $this->assertNotNull($page->fresh()->trashed_at);
    }

    public function test_a_photo_used_by_something_in_the_trash_still_gives_a_warning(): void
    {
        $this->page('with-photo', ['body' => '<img src="/uploads/a.jpg">'])->moveToTrash();
        $photo = new Media(['path' => 'uploads/a.jpg']);
        $this->assertSame([__('cms.media.used_in_trash', ['place' => __('cms.media.used_page', ['name' => 'About Shop'])])], $photo->usedIn());
    }

    public function test_cancelling_an_order_returns_stock_to_a_product_in_the_trash(): void
    {
        $product = $this->product(['stock_qty' => 0, 'stock_status' => 'out_of_stock']);
        $product->moveToTrash();
        StockKeeper::giveBack([['product_id' => $product->id, 'qty' => 2, 'stock' => true]]);
        $this->assertSame(2, $product->fresh()->stock_qty);
        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_new_files_work_before_the_database_is_updated_and_nothing_is_deleted(): void
    {
        $page = $this->page();
        (require database_path('migrations/2026_12_27_000001_add_trash_to_pages_posts_and_products.php'))->down();
        $this->assertFalse(Schema::hasColumn('pages', 'trashed_at'));
        Once::flush();

        $this->get('/')->assertOk();
        $this->get('/about-shop')->assertOk();
        $this->actingAs($this->owner)->get(route('admin.pages.index'))->assertOk()->assertDontSee(route('admin.pages.trash'));
        foreach (array_keys(Trash::TYPES) as $type) {
            $this->get(route("admin.{$type}.trash"))->assertRedirect(route("admin.{$type}.index"));
        }
        $this->delete(route('admin.pages.destroy', $page))->assertSessionHasErrors('trash');
        $this->patch(route('admin.pages.trash.put-back', $page->id))->assertSessionHasErrors('trash');
        $this->assertSame('published', $page->fresh()->status);
    }

    public function test_saving_something_that_was_just_moved_to_the_trash_keeps_what_was_typed(): void
    {
        $page = $this->page();
        $post = Post::create(['title' => 'News', 'slug' => 'news-1', 'body' => 'Old', 'status' => 'published']);
        $product = $this->product();
        $this->actingAs($this->owner);
        $versions = [$page->fresh()->editVersion(), $post->fresh()->editVersion(), $product->fresh()->editVersion()];
        array_map(fn ($item) => $item->moveToTrash(), [$page, $post, $product]);

        $typed = ['title' => 'Typed title', 'name' => 'Typed title', 'status' => 'published', 'price' => '9', 'stock_status' => 'in_stock'];
        foreach ([[$page, 'pages'], [$post, 'posts'], [$product, 'products']] as $i => [$item, $type]) {
            $this->put(route("admin.{$type}.update", $item->id), $typed + ['edit_version' => $versions[$i]])
                ->assertStatus(409)->assertSee(__('cms.trash.cannot_save'))->assertSee('Typed title');
            $this->assertNotNull($item->fresh()->trashed_at);
            $this->assertStringContainsString('~', $item->fresh()->slug);
        }
        $this->putJson(route('admin.builder.save', $page->id), ['title' => 'Typed title', 'status' => 'published', 'sections' => []])
            ->assertStatus(409)->assertExactJson(['ok' => false, 'message' => __('cms.trash.cannot_save')]);
        $this->assertSame('About Shop', $page->fresh()->title);

        // Moved to the Trash after the page was found, before it was saved.
        $late = $this->page('late');
        $request = Request::create('/x', 'PUT', server: ['HTTP_ACCEPT' => 'application/json']);
        $late->moveToTrash();
        try {
            $late->saveUnlessChanged($request, fn () => $this->fail('Nothing may be saved.'));
        } catch (HttpResponseException $e) {
            $this->assertSame(409, $e->getResponse()->getStatusCode());
        }

        $this->put(route('admin.pages.update', 99999), $typed)->assertNotFound();
        $this->get(route('admin.pages.edit', $page->id))->assertNotFound();
        $this->patch(route('admin.pages.trash.put-back', $page->id))->assertSessionHasNoErrors();
        $this->put(route('admin.pages.update', $page->id), $typed + ['slug' => 'about-shop'])->assertSessionHasNoErrors();
        $this->assertSame('Typed title', $page->fresh()->title);
    }

    public function test_what_is_put_back_is_hidden_even_when_a_save_made_it_public_in_the_trash(): void
    {
        $page = $this->page();
        $product = $this->product();
        $page->moveToTrash();
        $product->moveToTrash();
        Page::withTrash()->whereKey($page->id)->update(['status' => 'published']);
        Product::withTrash()->whereKey($product->id)->update(['is_active' => true]);
        $this->assertSame('draft', Page::putBack($page->id)->fresh()->status);
        $this->assertFalse((bool) Product::putBack($product->id)->fresh()->is_active);
    }

    public function test_the_address_kept_in_the_trash_is_the_newest_one(): void
    {
        $page = $this->page();
        Page::query()->whereKey($page->id)->update(['slug' => 'renamed']);
        $page->moveToTrash();
        $this->assertSame('renamed', Page::putBack($page->id)->slug);
    }
}
