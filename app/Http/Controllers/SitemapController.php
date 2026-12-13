<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Support\Cms;
use Illuminate\Http\Response;

/**
 * /sitemap.xml for search engines (published pages, and blog posts when the blog module is on),
 * and /robots.txt pointing to it. The admin path is never listed, so a custom admin URL stays private.
 */
class SitemapController extends Controller
{
    public function sitemap(): Response
    {
        $entries = [];
        $homePage = Page::query()->published()->where('is_home', true)->first();
        $entries[] = [route('home'), $homePage?->updated_at];

        foreach (Page::query()->published()->where('is_home', false)->orderBy('id')->get() as $page) {
            $entries[] = [$page->publicUrl(), $page->updated_at];
        }

        if (Cms::moduleEnabled('blog')) {
            $posts = Post::query()->published()->latest('published_at')->limit(5000)->get();
            $entries[] = [route('news.index'), $posts->first()?->updated_at];
            foreach ($posts as $post) {
                $entries[] = [$post->publicUrl(), $post->updated_at];
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($entries as [$loc, $lastmod]) {
            $xml .= '  <url><loc>'.htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc>'
                .($lastmod ? '<lastmod>'.$lastmod->toAtomString().'</lastmod>' : '')
                .'</url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function robots(): Response
    {
        $body = "User-agent: *\nDisallow:\n\nSitemap: ".route('sitemap')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
