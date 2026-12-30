<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_news_section_is_called_news_unless_the_owner_named_it(): void
    {
        $this->seed();
        Cms::flushMemoryCache();
        $this->get('/news')->assertOk()->assertSee(__('cms.nav.posts'))->assertDontSee('&amp; Blog', false);
        Cms::setSetting('blog_label', 'Nota Kedai', 'general');
        Cms::flushMemoryCache();
        foreach (['/', '/news'] as $url) {
            $this->get($url)->assertOk()->assertSee('Nota Kedai');
        }
        $this->actingAs(User::where('email', 'admin@example.com')->firstOrFail())->get(route('admin.media.index'))->assertSee('Nota Kedai');
    }
}
