<?php

namespace App\Support\PageBuilder;

use App\Support\HtmlSanitizer;
use App\Support\SiteMode;
use Illuminate\Support\Str;

/**
 * All-in-One Visual Section Registry, Sanitizer, Blueprint Generator & Structure Lock Guard.
 * Pure declarative JSON — zero PHP execution, zero npm build required.
 */
class SectionCatalog
{
    public const BACKGROUNDS = ['default', 'tint', 'accent', 'dark'];

    public const ALIGNS = ['left', 'center', 'right'];

    public const PADDINGS = ['compact', 'normal', 'spacious'];

    /** The builder stops adding at these, and refuses a save above them instead of dropping the rest. */
    public const MAX_SECTIONS = 50;

    public const MAX_ITEMS = 24;

    /**
     * Catalog metadata for the Visual Page Builder's left "Add" panel.
     *
     * @return array<string, array{label: string, desc: string, category: string, defaults: array<string, mixed>}>
     */
    public static function definitions(): array
    {
        return [
            // LAYOUT
            'hero' => [
                'label' => 'Hero',
                'desc' => 'Big title with intro, image & button',
                'category' => 'layout',
                'defaults' => [
                    'eyebrow' => 'INTRODUCING',
                    'title' => 'Build Something Clear & Remarkable',
                    'body' => '<p>A clean, fast website tailored for your brand, services, or campaign — edit every section visually without touching code.</p>',
                    'button_label' => 'Get Started',
                    'button_url' => '#contact',
                    'secondary_label' => 'Learn More',
                    'secondary_url' => '#features',
                    'image' => '/theme-assets/starter/images/hero-placeholder.svg',
                    'layout' => 'split',
                    'bg' => 'default',
                    'align' => 'left',
                    'padding' => 'spacious',
                ],
            ],
            'profile' => [
                'label' => 'Profile',
                'desc' => 'Avatar photo, name & short bio',
                'category' => 'layout',
                'defaults' => [
                    'avatar' => '/theme-assets/starter/images/about-placeholder.svg',
                    'name' => 'Your Brand or Name',
                    'badge' => 'Creator & Entrepreneur',
                    'bio' => '<p>Welcome to my official hub. Find my latest links, offers, and contact details below.</p>',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'columns' => [
                'label' => 'Columns',
                'desc' => 'Features or services side by side',
                'category' => 'layout',
                'defaults' => [
                    'eyebrow' => 'WHAT WE DO',
                    'title' => 'Why Clients Choose Us',
                    'subtitle' => '<p>Everything you need presented clearly, with zero clutter.</p>',
                    'cols' => 3,
                    'items' => [
                        ['icon' => '01', 'title' => 'Tailored Design', 'text' => '<p>Crafted cleanly around your brand identity so you stand out immediately.</p>'],
                        ['icon' => '02', 'title' => 'Effortless Editing', 'text' => '<p>Update text, paragraphs, images, and sections directly in one simple visual studio.</p>'],
                        ['icon' => '03', 'title' => 'Fast & Reliable', 'text' => '<p>Lightweight HTML & SQLite architecture built to load rapidly on mobile networks.</p>'],
                    ],
                    'bg' => 'tint',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],
            'image_text' => [
                'label' => 'Image + Text',
                'desc' => 'Picture beside text and a button',
                'category' => 'layout',
                'defaults' => [
                    'eyebrow' => 'OUR STORY',
                    'title' => 'Built for Real People, Designed to Last',
                    'body' => '<p>Share your story, highlight a key service, or showcase a featured product with a crisp side-by-side layout.</p><p>Press Enter to add more paragraphs or use the toolbar to insert links and bold text.</p>',
                    'image' => '/theme-assets/starter/images/about-placeholder.svg',
                    'image_position' => 'left',
                    'button_label' => 'Contact Us',
                    'button_url' => '#contact',
                    'bg' => 'default',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],
            'pricing' => [
                'label' => 'Pricing',
                'desc' => 'Plans with prices and features',
                'category' => 'layout',
                'defaults' => [
                    'eyebrow' => 'PACKAGES',
                    'title' => 'Simple, Transparent Pricing',
                    'subtitle' => '<p>Pick the package that fits your needs. No hidden fees.</p>',
                    'items' => [
                        ['name' => 'Starter', 'price' => 'RM 99', 'badge' => '', 'features' => '<ul><li>Essential starter package</li><li>Standard delivery</li><li>WhatsApp support</li></ul>', 'button_label' => 'Choose Starter', 'button_url' => '#contact', 'featured' => false],
                        ['name' => 'Popular Bundle', 'price' => 'RM 199', 'badge' => 'Most Popular', 'features' => '<ul><li>Best value for teams</li><li>Priority express processing</li><li>Free bonus consultation</li></ul>', 'button_label' => 'Choose Popular', 'button_url' => '#contact', 'featured' => true],
                        ['name' => 'Premium VIP', 'price' => 'RM 399', 'badge' => '', 'features' => '<ul><li>Full concierge service</li><li>Custom setup included</li><li>12-month priority care</li></ul>', 'button_label' => 'Choose Premium', 'button_url' => '#contact', 'featured' => false],
                    ],
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'steps' => [
                'label' => 'Steps',
                'desc' => 'How it works, 1 → 2 → 3',
                'category' => 'layout',
                'defaults' => [
                    'eyebrow' => 'HOW IT WORKS',
                    'title' => 'Three Simple Steps',
                    'subtitle' => '<p>From first message to final delivery in a clear process.</p>',
                    'items' => [
                        ['title' => 'Choose Your Package', 'text' => '<p>Browse our options or send us your goals via WhatsApp.</p>'],
                        ['title' => 'We Craft & Review', 'text' => '<p>We prepare everything carefully and share a preview with you.</p>'],
                        ['title' => 'Launch & Grow', 'text' => '<p>Go live smoothly with ongoing local support whenever you need us.</p>'],
                    ],
                    'bg' => 'tint',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],
            'cta' => [
                'label' => 'Call to Action',
                'desc' => 'Coloured band with a button',
                'category' => 'layout',
                'defaults' => [
                    'title' => 'Ready to Get Started?',
                    'body' => '<p>Reach out to our team directly via WhatsApp or the form below — we reply promptly.</p>',
                    'button_label' => 'Chat on WhatsApp',
                    'button_url' => '#contact',
                    'bg' => 'accent',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'numbers' => [
                'label' => 'Numbers',
                'desc' => 'Big figures like "500+ clients"',
                'category' => 'layout',
                'defaults' => [
                    'title' => '',
                    'items' => [
                        ['value' => '500+', 'label' => 'Happy Customers'],
                        ['value' => '99.9%', 'label' => 'Reliability'],
                        ['value' => '24h', 'label' => 'Fast Response'],
                        ['value' => '5.0 / 5', 'label' => 'Client Rating'],
                    ],
                    'bg' => 'tint',
                    'align' => 'center',
                    'padding' => 'compact',
                ],
            ],
            'divider' => [
                'label' => 'Divider',
                'desc' => 'Line, ornament or clean space',
                'category' => 'layout',
                'defaults' => [
                    'style' => 'line',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'compact',
                ],
            ],

            // TEXT
            'heading' => [
                'label' => 'Heading',
                'desc' => 'Section title & optional subtitle',
                'category' => 'text',
                'defaults' => [
                    'eyebrow' => '',
                    'title' => 'Section Heading',
                    'subtitle' => '<p>A brief sentence introducing what follows next.</p>',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'compact',
                ],
            ],
            'richtext' => [
                'label' => 'Rich Text',
                'desc' => 'Paragraphs, lists, links & images',
                'category' => 'text',
                'defaults' => [
                    'title' => '',
                    'body' => '<p>Write your content freely here. Press <strong>Enter</strong> to start a new paragraph, format headings, align text left/center/right, add links, or insert images from your Media Library.</p>',
                    'bg' => 'default',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],
            'quote' => [
                'label' => 'Testimonials',
                'desc' => 'Quotes from happy clients',
                'category' => 'text',
                'defaults' => [
                    'eyebrow' => 'TESTIMONIALS',
                    'title' => 'What Our Customers Say',
                    'items' => [
                        ['quote' => 'Super fast response and clean results. Everything worked smoothly from day one!', 'author' => 'Aina S.', 'role' => 'Shah Alam'],
                        ['quote' => 'Transparent pricing and friendly support. Highly recommended for small businesses.', 'author' => 'Hafiz R.', 'role' => 'Johor Bahru'],
                        ['quote' => 'Updating our website now takes minutes instead of hours.', 'author' => 'Mei Ling', 'role' => 'Penang'],
                    ],
                    'bg' => 'tint',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],
            'faq' => [
                'label' => 'FAQ',
                'desc' => 'Questions that open to show answers',
                'category' => 'text',
                'defaults' => [
                    'eyebrow' => 'FAQ',
                    'title' => 'Frequently Asked Questions',
                    'items' => [
                        ['question' => 'How quickly can we get started?', 'answer' => '<p>We typically respond within a few business hours and can kick off immediately once details are confirmed.</p>'],
                        ['question' => 'Can I update text and images myself later?', 'answer' => '<p>Yes! You can edit any text, paragraph, or image directly inside the visual editor without coding.</p>'],
                        ['question' => 'Do you provide local WhatsApp support?', 'answer' => '<p>Yes, reach us anytime via WhatsApp or our contact form.</p>'],
                    ],
                    'bg' => 'default',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],

            // IMAGES & VIDEO
            'image' => [
                'label' => 'Image',
                'desc' => 'Single picture with caption',
                'category' => 'media',
                'defaults' => [
                    'image' => '/theme-assets/starter/images/hero-placeholder.svg',
                    'caption' => 'Add an optional caption describing this photo.',
                    'link_url' => '',
                    'size' => 'wide',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'gallery' => [
                'label' => 'Gallery',
                'desc' => 'Photo grid with Lightbox viewer',
                'category' => 'media',
                'defaults' => [
                    'eyebrow' => 'PORTFOLIO',
                    'title' => 'Selected Works & Gallery',
                    'subtitle' => '<p>Browse our gallery by category. Click any photo to inspect full screen.</p>',
                    'source' => 'sqlite',
                    'show_filters' => true,
                    'items' => [],
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'video' => [
                'label' => 'Video',
                'desc' => 'YouTube or Vimeo embed',
                'category' => 'media',
                'defaults' => [
                    'title' => 'Watch Our Video',
                    'video_url' => '',
                    'caption' => 'Paste any YouTube or Vimeo link to embed safely.',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],

            // LINKS & BUSINESS
            'button' => [
                'label' => 'Button',
                'desc' => 'Single call-to-action button',
                'category' => 'links',
                'defaults' => [
                    'label' => 'Contact Us Now',
                    'url' => '#contact',
                    'style' => 'primary',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'compact',
                ],
            ],
            'link_list' => [
                'label' => 'Link List',
                'desc' => 'Stacked links (Link-in-Bio)',
                'category' => 'links',
                'defaults' => [
                    'title' => '',
                    'source' => 'sqlite',
                    'items' => [
                        ['icon' => 'message', 'title' => 'Chat on WhatsApp', 'subtitle' => 'Fast reply during business hours', 'url' => '#contact', 'highlight' => true],
                        ['icon' => 'globe', 'title' => 'Explore Our Services', 'subtitle' => 'See packages & pricing', 'url' => '#features', 'highlight' => false],
                    ],
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'compact',
                ],
            ],
            'social_icons' => [
                'label' => 'Social Icons',
                'desc' => 'Row of your social media links',
                'category' => 'links',
                'defaults' => [
                    'title' => 'Follow Us',
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'compact',
                ],
            ],
            'contact_buttons' => [
                'label' => 'Contact Buttons',
                'desc' => 'WhatsApp, phone call & email',
                'category' => 'links',
                'defaults' => [
                    'title' => 'Get in Touch Directly',
                    'subtitle' => '<p>Tap any button below to reach our team immediately.</p>',
                    'bg' => 'tint',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'contact_form' => [
                'label' => 'Contact Form',
                'desc' => 'Messages saved to Form Inbox',
                'category' => 'links',
                'defaults' => [
                    'anchor' => 'contact',
                    'eyebrow' => 'CONTACT',
                    'title' => 'Send Us a Message',
                    'subtitle' => '<p>Fill in the form below and our team will reply shortly.</p>',
                    'bg' => 'tint',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'products' => [
                'label' => 'Products Shop',
                'desc' => 'Catalog with Cart & WhatsApp/DuitNow',
                'category' => 'business',
                'defaults' => [
                    'eyebrow' => 'ONLINE STORE',
                    'title' => 'Featured Products',
                    'subtitle' => '<p>Add items to cart and checkout instantly via WhatsApp or DuitNow QR.</p>',
                    'show_filters' => true,
                    'bg' => 'default',
                    'align' => 'center',
                    'padding' => 'normal',
                ],
            ],
            'latest_news' => [
                'label' => 'Latest News',
                'desc' => 'Your newest articles',
                'category' => 'business',
                'defaults' => [
                    'eyebrow' => 'UPDATES',
                    'title' => 'Latest News & Articles',
                    'subtitle' => '<p>Stories, announcements, and insights from our team.</p>',
                    'limit' => 3,
                    'show_categories' => false,
                    'bg' => 'default',
                    'align' => 'left',
                    'padding' => 'normal',
                ],
            ],
        ];
    }

    /**
     * Build a fresh section payload with a unique ID.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function make(string $type, array $overrides = []): array
    {
        $defs = self::definitions();
        if (! isset($defs[$type])) {
            $type = 'richtext';
        }

        $data = array_merge($defs[$type]['defaults'], $overrides);

        return [
            'id' => 'sec_'.Str::lower(Str::random(8)),
            'type' => $type,
            'data' => $data,
        ];
    }

    /**
     * Starter Page Blueprints (replaces rigid separate themes with 1-click section stacks!).
     *
     * @return list<array<string, mixed>>
     */
    public static function blueprint(string $mode): array
    {
        return match ($mode) {
            SiteMode::MODE_LANDING => [
                self::make('hero', [
                    'eyebrow' => 'LIMITED PROMO • FAST DELIVERY',
                    'title' => 'Turn More Visitors Into Customers Without the Complexity',
                    'body' => '<p>A crisp, mobile-first landing page built for high-converting offers, services, and product launches.</p>',
                    'button_label' => 'Claim Offer Now',
                    'button_url' => '#contact',
                    'secondary_label' => 'See Packages',
                    'secondary_url' => '#pricing',
                ]),
                self::make('numbers'),
                self::make('columns', ['eyebrow' => 'BENEFITS', 'title' => 'Why Customers Love Choosing Us']),
                self::make('pricing'),
                self::make('quote'),
                self::make('faq'),
                self::make('contact_form'),
            ],
            SiteMode::MODE_LINK_IN_BIO => [
                self::make('profile'),
                self::make('link_list', ['source' => 'sqlite']),
                self::make('social_icons', ['title' => '']),
                self::make('contact_buttons', ['title' => '', 'subtitle' => '', 'bg' => 'default', 'padding' => 'compact']),
            ],
            SiteMode::MODE_GALLERY => [
                self::make('gallery', ['eyebrow' => 'VISUAL PORTFOLIO', 'title' => 'Selected Works & Gallery']),
                self::make('image_text', ['eyebrow' => 'ABOUT THE STUDIO', 'title' => 'Behind Every Frame']),
                self::make('contact_form'),
            ],
            SiteMode::MODE_ECOMMERCE => [
                self::make('hero', [
                    'eyebrow' => 'FRESH COLLECTION',
                    'title' => 'Curated Products Delivered Straight to Your Door',
                    'body' => '<p>Browse our catalog below and order smoothly via WhatsApp Checkout or DuitNow QR.</p>',
                    'button_label' => 'Browse Products',
                    'button_url' => '#shop-catalog',
                    'secondary_label' => 'Contact Support',
                    'secondary_url' => '#contact',
                    'layout' => 'centered',
                    'padding' => 'normal',
                ]),
                self::make('products'),
                self::make('faq', ['bg' => 'tint']),
                self::make('contact_buttons', ['bg' => 'default']),
            ],
            SiteMode::MODE_BLOG => [
                self::make('heading', [
                    'eyebrow' => 'EDITORIAL & STORIES',
                    'title' => 'Ideas, Guides & Fresh Updates',
                    'subtitle' => '<p>Practical stories, tutorials, and news written for our readers.</p>',
                    'bg' => 'tint',
                    'padding' => 'normal',
                ]),
                self::make('latest_news', ['title' => '', 'subtitle' => '', 'limit' => 9, 'show_categories' => true]),
                self::make('cta', ['title' => 'Want to Collaborate or Share a Story?']),
            ],
            'blank' => [
                self::make('heading', ['title' => 'New Page', 'subtitle' => '<p>Click "+ Add" on the left to build this page with any section you like.</p>']),
                self::make('richtext'),
            ],
            default => [
                self::make('hero'),
                self::make('columns'),
                self::make('image_text'),
                self::make('latest_news'),
                self::make('faq', ['bg' => 'tint']),
                self::make('contact_form', ['bg' => 'default']),
                self::make('cta'),
            ],
        };
    }

    /**
     * Why these sections are more than a page can hold, or null when they fit.
     *
     * @param  array<int, mixed>  $rawSections
     */
    public static function overLimit(array $rawSections): ?string
    {
        if (count($rawSections) > self::MAX_SECTIONS) {
            return __('cms.builder.too_many_sections', ['max' => self::MAX_SECTIONS]);
        }
        foreach ($rawSections as $raw) {
            $items = is_array($raw) ? ($raw['data']['items'] ?? null) : null;
            if (is_array($items) && count($items) > self::MAX_ITEMS) {
                return __('cms.builder.too_many_items', ['max' => self::MAX_ITEMS]);
            }
        }

        return null;
    }

    /**
     * Sanitize an incoming sections array cleanly before persisting to SQLite.
     *
     * @param  array<int, mixed>  $rawSections
     * @return list<array<string, mixed>>
     */
    public static function sanitizeSections(array $rawSections): array
    {
        $defs = self::definitions();
        $clean = [];

        foreach (array_slice($rawSections, 0, self::MAX_SECTIONS) as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $type = self::text($raw['type'] ?? '');
            if (! isset($defs[$type])) {
                continue;
            }

            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', self::text($raw['id'] ?? '')) ?: ('sec_'.Str::lower(Str::random(8)));
            $rawData = is_array($raw['data'] ?? null) ? $raw['data'] : [];
            $data = self::sanitizeSectionData($type, array_merge($defs[$type]['defaults'], $rawData));

            $clean[] = [
                'id' => substr($id, 0, 40),
                'type' => $type,
                'data' => $data,
            ];
        }

        return $clean;
    }

    /**
     * Enforce Client Structure Lock: keep exact existing section IDs, types, order, and layout style
     * while allowing the Client/Editor to safely update text, richtext, images, and item content.
     *
     * @param  list<array<string, mixed>>  $existing
     * @param  list<array<string, mixed>>  $incoming
     * @return list<array<string, mixed>>
     */
    public static function mergeContentOnly(array $existing, array $incoming): array
    {
        $incomingById = [];
        foreach ($incoming as $sec) {
            if (isset($sec['id']) && is_string($sec['id'])) {
                $incomingById[$sec['id']] = $sec;
            }
        }

        $structuralKeys = ['bg', 'align', 'padding', 'layout', 'cols', 'image_position', 'style', 'size', 'source', 'show_filters', 'show_categories', 'limit', 'anchor'];
        $merged = [];

        foreach ($existing as $idx => $orig) {
            $id = (string) ($orig['id'] ?? '');
            $type = (string) ($orig['type'] ?? 'richtext');
            $origData = is_array($orig['data'] ?? null) ? $orig['data'] : [];

            $candidate = $incomingById[$id] ?? ($incoming[$idx] ?? null);
            if (! is_array($candidate) || ($candidate['type'] ?? '') !== $type) {
                $merged[] = $orig;

                continue;
            }

            $candData = is_array($candidate['data'] ?? null) ? $candidate['data'] : [];
            $sanitizedCand = self::sanitizeSectionData($type, array_merge($origData, $candData));

            // Every card, question or plan the page had stays, and no new ones are added: only their text changes.
            if (is_array($origData['items'] ?? null)) {
                $newItems = is_array($sanitizedCand['items'] ?? null) ? array_values($sanitizedCand['items']) : [];
                $sanitizedCand['items'] = array_map(
                    fn ($item, int $i) => $newItems[$i] ?? $item,
                    array_values($origData['items']),
                    array_keys(array_values($origData['items']))
                );
            } else {
                unset($sanitizedCand['items']);
            }

            // Locked structural settings stay exactly as they were: kept when set, and not added when
            // the section never had them (a client can't slip in a new anchor or layout).
            foreach ($structuralKeys as $sKey) {
                if (array_key_exists($sKey, $origData)) {
                    $sanitizedCand[$sKey] = $origData[$sKey];
                } else {
                    unset($sanitizedCand[$sKey]);
                }
            }

            $merged[] = [
                'id' => $id,
                'type' => $type,
                'data' => $sanitizedCand,
            ];
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function sanitizeSectionData(string $type, array $data): array
    {
        $out = [];

        // Common layout controls
        $out['bg'] = in_array($data['bg'] ?? 'default', self::BACKGROUNDS, true) ? $data['bg'] : 'default';
        $out['align'] = in_array($data['align'] ?? 'left', self::ALIGNS, true) ? $data['align'] : 'left';
        $out['padding'] = in_array($data['padding'] ?? 'normal', self::PADDINGS, true) ? $data['padding'] : 'normal';

        $plainTextKeys = ['eyebrow', 'title', 'name', 'badge', 'button_label', 'secondary_label', 'label', 'caption', 'anchor'];
        foreach ($plainTextKeys as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = trim(strip_tags(self::text($data[$key])));
            }
        }

        $richTextKeys = ['body', 'subtitle', 'bio'];
        foreach ($richTextKeys as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = HtmlSanitizer::sanitize(self::text($data[$key]));
            }
        }

        $imageKeys = ['image', 'avatar'];
        foreach ($imageKeys as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = HtmlSanitizer::sanitizeImageUrl(self::text($data[$key]));
            }
        }

        $urlKeys = ['button_url', 'secondary_url', 'url', 'link_url', 'video_url'];
        foreach ($urlKeys as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = self::sanitizeUrl(self::text($data[$key]));
            }
        }

        // Type-specific fields
        if (array_key_exists('layout', $data)) {
            $out['layout'] = in_array($data['layout'], ['split', 'centered', 'compact'], true) ? $data['layout'] : 'split';
        }
        if (array_key_exists('cols', $data)) {
            $out['cols'] = in_array((int) $data['cols'], [2, 3, 4], true) ? (int) $data['cols'] : 3;
        }
        if (array_key_exists('image_position', $data)) {
            $out['image_position'] = in_array($data['image_position'], ['left', 'right'], true) ? $data['image_position'] : 'left';
        }
        if (array_key_exists('style', $data)) {
            $allowedStyles = $type === 'divider' ? ['line', 'dots', 'space'] : ['primary', 'outline'];
            $out['style'] = in_array($data['style'], $allowedStyles, true) ? $data['style'] : $allowedStyles[0];
        }
        if (array_key_exists('size', $data)) {
            $out['size'] = in_array($data['size'], ['narrow', 'wide', 'full'], true) ? $data['size'] : 'wide';
        }
        if (array_key_exists('source', $data)) {
            $out['source'] = in_array($data['source'], ['sqlite', 'custom'], true) ? $data['source'] : 'sqlite';
        }
        if (array_key_exists('show_filters', $data)) {
            $out['show_filters'] = (bool) $data['show_filters'];
        }
        if (array_key_exists('show_categories', $data)) {
            $out['show_categories'] = (bool) $data['show_categories'];
        }
        if (array_key_exists('limit', $data)) {
            $out['limit'] = max(1, min(12, (int) $data['limit']));
        }

        if (isset($data['items']) && is_array($data['items'])) {
            $out['items'] = self::sanitizeItems($type, $data['items']);
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    private static function sanitizeItems(string $type, array $items): array
    {
        $clean = [];
        foreach (array_slice($items, 0, self::MAX_ITEMS) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $row = match ($type) {
                'columns' => [
                    'icon' => mb_substr(trim(strip_tags(self::text($item['icon'] ?? ''))), 0, 12),
                    'title' => trim(strip_tags(self::text($item['title'] ?? ''))),
                    'text' => HtmlSanitizer::sanitize(self::text($item['text'] ?? '')),
                ],
                'pricing' => [
                    'name' => trim(strip_tags(self::text($item['name'] ?? ''))),
                    'price' => trim(strip_tags(self::text($item['price'] ?? ''))),
                    'badge' => trim(strip_tags(self::text($item['badge'] ?? ''))),
                    'features' => HtmlSanitizer::sanitize(self::text($item['features'] ?? '')),
                    'button_label' => trim(strip_tags(self::text($item['button_label'] ?? 'Choose Plan'))),
                    'button_url' => self::sanitizeUrl(self::text($item['button_url'] ?? '#contact')),
                    'featured' => (bool) ($item['featured'] ?? false),
                ],
                'steps' => [
                    'title' => trim(strip_tags(self::text($item['title'] ?? ''))),
                    'text' => HtmlSanitizer::sanitize(self::text($item['text'] ?? '')),
                ],
                'numbers' => [
                    'value' => mb_substr(trim(strip_tags(self::text($item['value'] ?? ''))), 0, 24),
                    'label' => trim(strip_tags(self::text($item['label'] ?? ''))),
                ],
                'quote' => [
                    'quote' => trim(strip_tags(self::text($item['quote'] ?? ''))),
                    'author' => trim(strip_tags(self::text($item['author'] ?? ''))),
                    'role' => trim(strip_tags(self::text($item['role'] ?? ''))),
                ],
                'faq' => [
                    'question' => trim(strip_tags(self::text($item['question'] ?? ''))),
                    'answer' => HtmlSanitizer::sanitize(self::text($item['answer'] ?? '')),
                ],
                'gallery' => [
                    'image' => HtmlSanitizer::sanitizeImageUrl(self::text($item['image'] ?? '')),
                    'title' => trim(strip_tags(self::text($item['title'] ?? ''))),
                    'category' => trim(strip_tags(self::text($item['category'] ?? 'General'))),
                    'caption' => trim(strip_tags(self::text($item['caption'] ?? ''))),
                ],
                'link_list' => [
                    'icon' => mb_substr(trim(strip_tags(self::text($item['icon'] ?? ''))), 0, 12),
                    'title' => trim(strip_tags(self::text($item['title'] ?? ''))),
                    'subtitle' => trim(strip_tags(self::text($item['subtitle'] ?? ''))),
                    'url' => self::sanitizeUrl(self::text($item['url'] ?? '')),
                    'highlight' => (bool) ($item['highlight'] ?? false),
                ],
                default => [],
            };
            if ($row !== []) {
                $clean[] = $row;
            }
        }

        return $clean;
    }

    /** A list or object where text belongs was not sent by the builder: it counts as empty. */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    public static function sanitizeUrl(string $url): string
    {
        return HtmlSanitizer::sanitizeLinkUrl($url);
    }

    /**
     * Extract safe YouTube or Vimeo embed URL from a pasted video link (zero raw iframe XSS).
     */
    public static function safeVideoEmbedUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/'.$m[1];
        }
        if (preg_match('~vimeo\.com/(?:video/)?(\d{6,12})~', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }

        return null;
    }
}
