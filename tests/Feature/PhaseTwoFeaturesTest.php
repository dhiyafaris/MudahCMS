<?php

namespace Tests\Feature;

use App\Models\AddonState;
use App\Models\FormSubmission;
use App\Models\GalleryItem;
use App\Models\Page;
use App\Models\User;
use App\Support\AddonManager;
use App\Support\Cms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PhaseTwoFeaturesTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $cleanupDirs = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupDirs as $dir) {
            if (File::isDirectory($dir)) {
                File::deleteDirectory($dir);
            }
        }
        AddonManager::flushCache();
        parent::tearDown();
    }

    private function makeUser(string $role = User::ROLE_SUPER_ADMIN): User
    {
        return User::create([
            'name' => $role === User::ROLE_SUPER_ADMIN ? 'Super Admin' : 'Client Editor',
            'email' => $role.'-'.uniqid().'@example.com',
            'password' => Hash::make('Secret123!'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_faq_accordion_redundant_addon_has_been_removed(): void
    {
        $this->assertFalse(File::isDirectory(base_path('addons/faq-accordion')));
        $this->assertArrayNotHasKey('faq-accordion', AddonManager::all());
    }

    public function test_client_editor_can_customize_contact_form_fields_and_visitors_can_submit(): void
    {
        $editor = $this->makeUser(User::ROLE_EDITOR);
        AddonState::updateOrCreate(['slug' => 'contact-form'], ['is_enabled' => true]);
        AddonManager::flushCache();

        $this->actingAs($editor)
            ->get(route('admin.addons.settings', 'contact-form'))
            ->assertOk()
            ->assertSee('Custom Form Fields Builder');

        // Save custom fields (Text + Dropdown + Required Checkbox)
        $this->actingAs($editor)
            ->put(route('admin.addons.settings.update', 'contact-form'), [
                'config' => [
                    'heading' => 'Request a Quote',
                    'subtitle' => 'Tell us about your project.',
                    'button_label' => 'Get Free Quote',
                    'success_message' => 'Quote request received!',
                ],
                'form_fields_present' => '1',
                'ff_key' => ['client_name', 'service_type', 'agree_terms'],
                'ff_label' => ['Your Name', 'Service Needed', 'I agree to be contacted'],
                'ff_type' => ['text', 'select', 'checkbox'],
                'ff_placeholder' => ['Ahmad', 'Choose a service', ''],
                'ff_options' => ['', 'Web Design, E-Commerce, Branding', ''],
                'ff_required' => [0 => '1', 1 => '1', 2 => '1'],
            ])
            ->assertRedirect(route('admin.addons.settings', 'contact-form'));

        $addon = AddonManager::find('contact-form');
        $fields = AddonManager::resolveFormFields($addon);
        $this->assertArrayHasKey('service_type', $fields);
        $this->assertSame('select', $fields['service_type']['type']);
        $this->assertSame('checkbox', $fields['agree_terms']['type']);

        // Rendered add-on HTML includes custom select & checkbox
        $rendered = AddonManager::renderAddon('contact-form');
        $this->assertStringContainsString('Request a Quote', $rendered);
        $this->assertStringContainsString('<select', $rendered);
        $this->assertStringContainsString('Web Design', $rendered);
        $this->assertStringContainsString('type="checkbox"', $rendered);

        // Visitor submits custom form successfully
        $this->from('/')->post(route('cms.forms.submit', 'contact-form'), [
            'client_name' => 'Aiman Hakim',
            'service_type' => 'Web Design',
            'agree_terms' => '1',
        ])->assertRedirect()
            ->assertSessionHas('addon_form_success_contact-form', 'Quote request received!');

        $submission = FormSubmission::query()->latest('id')->firstOrFail();
        $this->assertSame('Aiman Hakim', $submission->data['Your Name']);
        $this->assertSame('Web Design', $submission->data['Service Needed']);
        $this->assertSame('Yes', $submission->data['I agree to be contacted']);

        // 1-click reset restores original 4 default fields
        $this->actingAs($editor)
            ->put(route('admin.addons.settings.update', 'contact-form'), [
                'config' => ['heading' => 'Send Us a Message'],
                'reset_form_fields' => '1',
            ])
            ->assertRedirect(route('admin.addons.settings', 'contact-form'));

        $resetFields = AddonManager::resolveFormFields(AddonManager::find('contact-form'));
        $this->assertArrayHasKey('name', $resetFields);
        $this->assertArrayHasKey('message', $resetFields);
        $this->assertArrayNotHasKey('service_type', $resetFields);
    }

    public function test_ai_addon_studio_is_super_admin_only_and_enforces_zero_php_zero_js(): void
    {
        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $editor = $this->makeUser(User::ROLE_EDITOR);

        // Editor is blocked from AI Studio & AI Add-on import
        $this->actingAs($editor)
            ->post(route('admin.ai-addons.import'), [
                'import_addon_slug' => 'editor-attempt',
                'addon_bundle' => '=== FILE: addon.json ===',
            ])
            ->assertForbidden();

        // Super Admin sees both tabs, shared AI Provider (BYOK), Add-on Author label, and loading overlay in AI Studio
        $this->actingAs($superAdmin)
            ->get(route('admin.ai-themes.index', ['tab' => 'addons']))
            ->assertOk()
            ->assertSee('AI Theme Studio')
            ->assertSee('AI Add-on Studio')
            ->assertSee('AI Provider Settings (Encrypted BYOK)')
            ->assertSee('Add-on Author')
            ->assertSee('id="ai-loading-overlay"', false)
            ->assertSee('data-ai-loading-form="addon"', false);

        // Saving AI Provider from the AI Add-on Studio tab redirects back to tab=addons
        $this->actingAs($superAdmin)
            ->put(route('admin.ai-themes.provider'), [
                'ai_provider' => 'gemini',
                'ai_model' => 'gemini-2.5-flash',
                'ai_api_key' => 'test-shared-key-123',
                'return_tab' => 'addons',
            ])
            ->assertRedirect(route('admin.ai-themes.index', ['tab' => 'addons']))
            ->assertSessionHas('success');

        // Rejects add-on bundle containing <script> tag (Zero-JS enforcement)
        $badBundle = <<<'TXT'
=== ADDON_SLUG: evil-js-addon ===
=== FILE: addon.json ===
{"name":"Evil JS","version":"1.0.0","author":"Tester","description":"Bad","slots":["shortcode"],"settings":{}}
=== FILE: template.html ===
<div class="evil"><script>alert(1)</script></div>
=== FILE: style.css ===
.evil { color: red; }
TXT;

        $this->actingAs($superAdmin)
            ->post(route('admin.ai-addons.import'), [
                'import_addon_slug' => 'evil-js-addon',
                'addon_bundle' => $badBundle,
            ])
            ->assertSessionHasErrors('addon_bundle');

        $this->assertFalse(File::isDirectory(base_path('addons/evil-js-addon')));

        // Accepts clean Zero-PHP & Zero-JS add-on bundle and enables it
        $slug = 'ai-hours-card-'.strtolower(substr(uniqid(), -5));
        $this->cleanupDirs[] = base_path('addons/'.$slug);

        $goodBundle = <<<TXT
=== ADDON_SLUG: {$slug} ===
=== FILE: addon.json ===
{
  "name": "Business Hours Card",
  "version": "1.0.0",
  "author": "AI",
  "description": "Displays business operating hours.",
  "slots": ["shortcode"],
  "settings": {
    "hours": { "label": "Hours", "type": "text", "default": "Mon-Fri: 9am - 6pm" }
  }
}
=== FILE: template.html ===
<section class="addon-hours"><strong>{{ config.hours }}</strong></section>
=== FILE: style.css ===
.addon-hours { padding: 14px; border: 1px solid #cbd5e1; border-radius: 10px; }
TXT;

        $this->actingAs($superAdmin)
            ->post(route('admin.ai-addons.import'), [
                'import_addon_slug' => $slug,
                'import_addon_author' => 'DhiyaFaris Studio',
                'addon_bundle' => $goodBundle,
                'enable_now' => '1',
            ])
            ->assertRedirect(route('admin.ai-themes.index', ['tab' => 'addons']))
            ->assertSessionHas('success');

        $installed = AddonManager::find($slug);
        $this->assertNotNull($installed);
        $this->assertTrue($installed['is_enabled']);
        $this->assertSame('DhiyaFaris Studio', $installed['author']);
        $this->assertStringContainsString('Mon-Fri: 9am - 6pm', AddonManager::renderAddon($slug));

        // BYOK Gemini auto-recovers when Google returns HTTP 404 for deprecated gemini-2.5-flash
        $byokSlug = 'ai-byok-badge-'.strtolower(substr(uniqid(), -5));
        $this->cleanupDirs[] = base_path('addons/'.$byokSlug);
        $byokBundle = <<<TXT
=== ADDON_SLUG: {$byokSlug} ===
=== FILE: addon.json ===
{"name":"Trust Strip","version":"1.0.0","author":"AI","description":"Trust badges.","slots":["shortcode"],"settings":{"label":{"label":"Label","type":"text","default":"100% Local Support"}}}
=== FILE: template.html ===
<div class="addon-trust">{{ config.label }}</div>
=== FILE: style.css ===
.addon-trust { padding: 10px; }
TXT;

        \Illuminate\Support\Facades\Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash*' => \Illuminate\Support\Facades\Http::response([
                'error' => ['message' => 'This model models/gemini-2.5-flash is no longer available to new users. Please update your code to use models/gemini-3.5-flash-lite for the latest features.'],
            ], 404),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite*' => \Illuminate\Support\Facades\Http::response([
                'candidates' => [['content' => ['parts' => [['text' => $byokBundle]]]]],
            ], 200),
        ]);

        $this->actingAs($superAdmin)
            ->post(route('admin.ai-addons.generate'), [
                'addon_slug' => $byokSlug,
                'addon_author' => 'DhiyaFaris Studio',
                'addon_slot' => 'shortcode',
                'addon_prompt' => 'Create a clean trust strip badge for Malaysian shoppers.',
                'enable_now' => '1',
            ])
            ->assertRedirect(route('admin.ai-themes.index', ['tab' => 'addons']))
            ->assertSessionHas('success');

        $this->assertSame('gemini-3.5-flash-lite', \App\Support\Ai\AiThemeClient::configSummary()['model']);
        $this->assertNotNull(AddonManager::find($byokSlug));

        // Super Admin can switch an add-on's placement slot directly in Settings (e.g. shortcode -> body_end)
        $this->actingAs($superAdmin)
            ->get(route('admin.addons.settings', $byokSlug))
            ->assertOk()
            ->assertSee('Auto-display: Floating / Whole Website (body_end)')
            ->assertSee('name="addon_slot"', false);

        // Client Editor cannot mutate addon.json placement slot even if posting addon_slot
        $this->actingAs($editor)
            ->put(route('admin.addons.settings.update', $byokSlug), [
                'addon_slot' => 'body_start',
                'config' => ['label' => 'Edited By Client'],
            ])
            ->assertRedirect(route('admin.addons.settings', $byokSlug));

        $this->assertSame(['shortcode'], AddonManager::find($byokSlug)['slots']);

        // Super Admin switches slot to body_end -> automatically renders in body_end slot
        $this->actingAs($superAdmin)
            ->put(route('admin.addons.settings.update', $byokSlug), [
                'addon_slot' => 'body_end',
                'config' => ['label' => 'Floating Ribbon Active'],
            ])
            ->assertRedirect(route('admin.addons.settings', $byokSlug));

        $this->assertSame(['body_end'], AddonManager::find($byokSlug)['slots']);
        $this->assertStringContainsString('Floating Ribbon Active', AddonManager::renderSlot('body_end'));
    }

    public function test_gallery_display_settings_and_lightbox_prev_next_markup(): void
    {
        $editor = $this->makeUser(User::ROLE_EDITOR);

        // Photos whose file is gone are left out of the gallery, so these have to exist
        foreach (['p1.jpg', 'p2.jpg'] as $name) {
            $photo = public_path('uploads/'.$name);
            if (! is_file($photo)) {
                File::ensureDirectoryExists(dirname($photo));
                File::put($photo, 'jpg');
                $this->beforeApplicationDestroyed(fn () => File::delete($photo));
            }
        }

        GalleryItem::create([
            'title' => 'Photo One',
            'category' => 'Branding',
            'image_url' => '/uploads/p1.jpg',
            'caption' => 'First showcase photo',
            'sort_order' => 1,
            'is_published' => true,
        ]);
        GalleryItem::create([
            'title' => 'Photo Two',
            'category' => 'Interior',
            'image_url' => '/uploads/p2.jpg',
            'caption' => 'Second showcase photo',
            'sort_order' => 2,
            'is_published' => true,
        ]);

        Page::create([
            'title' => 'Home',
            'slug' => 'home',
            'is_home' => true,
            'status' => Page::STATUS_PUBLISHED,
            'sections_json' => json_encode([
                [
                    'id' => 'gal-1',
                    'type' => 'gallery',
                    'settings' => ['bg' => 'default', 'padding' => 'normal', 'align' => 'center'],
                    'data' => ['title' => 'Our Portfolio', 'source' => 'sqlite', 'show_filters' => true],
                ],
            ]),
            'author_id' => $editor->id,
        ]);

        // Save custom Gallery Display Settings
        $this->actingAs($editor)
            ->put(route('admin.gallery.settings'), [
                'gallery_columns' => '4',
                'gallery_aspect_ratio' => '1/1',
                'gallery_gap' => 'spacious',
                'gallery_card_style' => 'minimal',
                'gallery_sort' => 'title',
                'gallery_show_filters' => '1',
                'gallery_show_category' => '1',
                'gallery_show_title' => '1',
                'gallery_show_caption' => '1',
                'gallery_hover_zoom' => '1',
                'gallery_enable_lightbox' => '1',
            ])
            ->assertRedirect(route('admin.gallery.index'))
            ->assertSessionHas('success');

        $gs = Cms::gallerySettings();
        $this->assertSame(4, $gs['columns']);
        $this->assertSame('1/1', $gs['aspect_ratio']);
        $this->assertSame('minimal', $gs['card_style']);

        $this->get('/')
            ->assertOk()
            ->assertSee('mc-gal-cols-4')
            ->assertSee('mc-gal-ratio-1-1')
            ->assertSee('mc-gal-gap-spacious')
            ->assertSee('mc-gal-style-minimal')
            ->assertSee('mc-gal-zoom')
            ->assertSee('data-mc-lb-prev', false)
            ->assertSee('data-mc-lb-next', false)
            ->assertSee('id="mc-lb-counter"', false)
            ->assertSee('data-mc-lightbox-src', false);

        // Turning off lightbox disables clickable lightbox triggers cleanly
        $this->actingAs($editor)
            ->put(route('admin.gallery.settings'), [
                'gallery_columns' => '2',
                'gallery_aspect_ratio' => '4/3',
                'gallery_gap' => 'normal',
                'gallery_card_style' => 'bordered',
                'gallery_sort' => 'manual',
                'gallery_show_filters' => '0',
                'gallery_show_title' => '1',
                'gallery_enable_lightbox' => '0',
            ])
            ->assertRedirect(route('admin.gallery.index'));

        $this->get('/')
            ->assertOk()
            ->assertSee('mc-gal-cols-2')
            ->assertDontSee('data-mc-lightbox-src');
    }
}
