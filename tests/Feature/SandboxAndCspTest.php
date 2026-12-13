<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\ExtensionSecurityScanner;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SandboxAndCspTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cms::flushMemoryCache();
        AddonManager::flushCache();
    }

    public function test_addon_output_allowlist_blocks_known_bypasses(): void
    {
        $out = HtmlSanitizer::sanitizeAddonHtml(implode('', [
            '<a href="jav&#x61;script:alert(1)">a</a>',
            '<a href="javascript&colon;alert(1)">b</a>',
            '<a href="/\\evil.com">c</a>',
            '<meta http-equiv="refresh" content="0;url=https://evil.test">',
            '<base href="https://evil.test/">',
            '<form action="https://evil.test/steal"><input name="p"></form>',
            '<svg><animate attributeName="href" values="javascript:alert(1)"/></svg>',
            '<style>@import url(https://evil.test/x.css)</style>',
            '<div style="background:url(https://evil.test/t.png)">d</div>',
            '<img src="x.png" onerror="alert(1)">',
        ]));

        foreach (['javascript', 'evil', '<meta', '<base', '<animate', '<style', 'onerror', 'url('] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $out, $needle);
        }
    }

    public function test_addon_output_keeps_forms_icons_and_safe_styles(): void
    {
        $html = '<form method="POST" action="/addons/contact-form/submit"><input type="hidden" name="_token" value="t">'
            .'<label for="n">Name</label><input id="n" type="email" name="n" required>'
            .'<button type="submit">Send</button></form>'
            .'<a href="https://wa.me/60123" target="_blank" style="background:#25d366;" aria-label="Chat">'
            .'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M1 1h2"/></svg></a>';

        $out = HtmlSanitizer::sanitizeAddonHtml($html);

        foreach (['action="/addons/contact-form/submit"', 'type="hidden"', 'required', 'href="https://wa.me/60123"', 'rel="noopener noreferrer"', 'style="background:#25d366;"', 'aria-label="Chat"', '<path d="M1 1h2"'] as $needle) {
            $this->assertStringContainsString($needle, $out, $needle);
        }
    }

    public function test_css_escapes_cannot_hide_import_or_javascript(): void
    {
        $this->assertSame('', ExtensionSecurityScanner::sanitizeCss('@\\69mport url(https://evil.test/x.css); body{color:red}'));
        $this->assertSame('', ExtensionSecurityScanner::sanitizeCss('a{background:url("\\6a avascript:alert(1)")}'));
        $this->assertSame('', ExtensionSecurityScanner::sanitizeCss('a{color:red}/* x */</st/**/yle><script>'));
        $this->assertSame('.x { content: "\\2014"; color: red; }', ExtensionSecurityScanner::sanitizeCss('.x { content: "\\2014"; color: red; }'));
    }

    public function test_svg_and_addon_scanner_decode_entities(): void
    {
        $svg = ExtensionSecurityScanner::validateSingleFile('theme', 'assets/images/i.svg', '<svg><a href="jav&#x61;script:alert(1)"><text>x</text></a></svg>');
        $this->assertNotSame([], $svg);

        $tpl = ExtensionSecurityScanner::validateSingleFile('addon', 'template.html', '<meta http-equiv="refresh" content="0;url=https://evil.test">');
        $this->assertNotSame([], $tpl);
    }

    public function test_shortcodes_inside_attributes_are_not_expanded(): void
    {
        $slug = 'sc-probe';
        $dir = AddonManager::addonsPath().'/'.$slug;
        File::ensureDirectoryExists($dir);
        File::put($dir.'/addon.json', json_encode(['name' => 'Probe', 'version' => '1.0.0', 'description' => 'x', 'slots' => ['shortcode']]));
        File::put($dir.'/template.html', '<div class="probe">"><b>PROBE</b></div>');
        File::put($dir.'/style.css', '');
        AddonManager::flushCache();
        AddonManager::setEnabled($slug, true);

        try {
            $out = AddonManager::expandShortcodes('<p><a href="/x" title="[addon:sc-probe]">link</a></p><p>[addon:sc-probe]</p>');

            $this->assertStringContainsString('title="[addon:sc-probe]"', $out);
            $this->assertSame(1, substr_count($out, 'PROBE'));
            $this->assertStringNotContainsString('<p><div', $out, 'a shortcode alone in its paragraph replaces the <p>');
        } finally {
            File::deleteDirectory($dir);
            AddonManager::flushCache();
        }
    }

    public function test_pages_send_a_nonce_based_csp_and_theme_scripts_carry_the_nonce(): void
    {
        $response = $this->get('/')->assertOk();
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9]{32})'/", $csp);
        preg_match('/script-src [^;]+/', $csp, $scriptSrc);
        $this->assertStringNotContainsString('unsafe-inline', $scriptSrc[0]);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);

        preg_match("/'nonce-([A-Za-z0-9]{32})'/", $csp, $m);
        // Every inline <script> on the page carries this response's nonce.
        preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*application\/json)[^>]*>/i', $response->getContent(), $inline);
        foreach ($inline[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$m[1].'"', $tag);
        }
    }

    public function test_injected_script_in_post_content_gets_no_nonce(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $post = Post::query()->where('status', Post::STATUS_PUBLISHED)->firstOrFail();
        $post->forceFill(['body' => '<p>Hi</p><script>alert(1)</script>'])->save();

        $html = $this->actingAs($admin)->get($post->publicUrl())->assertOk()->getContent();
        $this->assertStringNotContainsString('alert(1)', $html);
    }

    public function test_admin_views_have_no_inline_event_handlers(): void
    {
        $offenders = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (preg_match('/\son[a-z]+\s*=\s*"/i', $file->getContents())) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'Inline handlers are blocked by the CSP; use data-confirm / data-copy / data-fill.');
    }
}
