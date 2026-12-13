<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // The demo logins use the public password "password", so they only exist on
        // local development and test databases, never on a live site.
        $withDemoUsers = app()->environment(['local', 'testing']);

        if ($withDemoUsers) {
            User::updateOrCreate(
                ['email' => 'admin@example.com'],
                [
                    'name' => 'Super Admin',
                    'password' => 'password',
                    'role' => User::ROLE_SUPER_ADMIN,
                    'is_active' => true,
                ]
            );

            User::updateOrCreate(
                ['email' => 'client@example.com'],
                [
                    'name' => 'Client Editor',
                    'password' => 'password',
                    'role' => User::ROLE_EDITOR,
                    'is_active' => true,
                ]
            );
        }

        $authorId = User::query()->where('role', User::ROLE_SUPER_ADMIN)->value('id');

        $defaultSettings = [
            ['key' => 'site_title', 'value' => 'Nusa Digital Studio', 'group' => 'general'],
            ['key' => 'site_tagline', 'value' => 'Fast, reliable websites crafted for growing businesses.', 'group' => 'general'],
            ['key' => 'site_logo', 'value' => '', 'group' => 'general'],
            ['key' => 'footer_text', 'value' => 'Nusa Digital Studio. Powered by Mudah CMS.', 'group' => 'general'],

            ['key' => 'phone', 'value' => '+60 3-8888 1234', 'group' => 'contact'],
            ['key' => 'whatsapp', 'value' => '60123456789', 'group' => 'contact'],
            ['key' => 'email', 'value' => 'hello@example.com', 'group' => 'contact'],
            ['key' => 'address', 'value' => 'Suite 12-03, Menara Sentral, 50470 Kuala Lumpur, Malaysia', 'group' => 'contact'],

            ['key' => 'social_facebook', 'value' => 'https://facebook.com', 'group' => 'social'],
            ['key' => 'social_instagram', 'value' => 'https://instagram.com', 'group' => 'social'],
            ['key' => 'social_tiktok', 'value' => '', 'group' => 'social'],
            ['key' => 'social_youtube', 'value' => '', 'group' => 'social'],
            ['key' => 'social_linkedin', 'value' => 'https://linkedin.com', 'group' => 'social'],

            ['key' => 'default_meta_title', 'value' => 'Nusa Digital Studio — Business Solutions & Services', 'group' => 'seo'],
            ['key' => 'default_meta_description', 'value' => 'Discover our services, latest news, and updates. Built on a lightweight, zero-bloat custom CMS.', 'group' => 'seo'],

            ['key' => 'active_theme', 'value' => 'starter', 'group' => 'technical'],
            ['key' => 'site_mode', 'value' => 'business', 'group' => 'technical'],
            ['key' => 'site_locale', 'value' => 'en', 'group' => 'technical'],
            ['key' => 'shop_currency', 'value' => 'RM', 'group' => 'shop'],
            ['key' => 'shop_enable_whatsapp', 'value' => '1', 'group' => 'shop'],
            ['key' => 'shop_enable_duitnow', 'value' => '0', 'group' => 'shop'],
        ];

        // Without an account to sign in with, leave the site to the setup wizard.
        if ($authorId !== null) {
            $defaultSettings[] = ['key' => 'setup_completed', 'value' => '1', 'group' => 'technical'];
        }

        foreach ($defaultSettings as $item) {
            Setting::firstOrCreate(
                ['key' => $item['key']],
                ['value' => $item['value'], 'group' => $item['group']]
            );
        }

        // Sample News / Blog Posts
        $posts = [
            [
                'slug' => 'welcome-to-our-new-website',
                'title' => 'Welcome to Our New Website',
                'excerpt' => 'We have launched a faster, cleaner, mobile-friendly website so clients can reach us and read updates effortlessly.',
                'body' => '<p>We are excited to share our redesigned website with all our customers and partners. Every page has been crafted for speed, readability, and ease of use on both desktop and mobile devices.</p><h2>What Is New?</h2><ul><li><strong>Faster loading times</strong> with clean HTML and zero unnecessary scripts.</li><li><strong>Direct WhatsApp contact</strong> right from the navigation bar and footer.</li><li><strong>Regular news &amp; announcements</strong> so you never miss an update.</li></ul><p>Thank you for your continued support. Feel free to reach out to our team if you have any questions!</p>',
                'featured_image' => '/theme-assets/starter/images/sample-news-1.svg',
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => now()->subDays(5),
                'meta_title' => 'Welcome to Our New Website',
                'meta_description' => 'Explore our redesigned, fast, and mobile-friendly website built for better customer service.',
                'author_id' => $authorId,
            ],
            [
                'slug' => 'how-to-keep-your-business-online-reliable',
                'title' => 'How to Keep Your Business Website Fast and Reliable',
                'excerpt' => 'Simple habits that keep your company website secure, easy to update, and stress-free all year round.',
                'body' => '<p>A dependable business website does not need dozens of heavy plugins. Keeping your content clear, images optimized, and backups regular ensures your site stays online when customers look for you.</p><h3>Three Practical Tips</h3><ol><li>Keep headlines clear and direct so visitors know what you offer in seconds.</li><li>Update your news and announcements regularly to show an active business.</li><li>Keep your phone number and WhatsApp link easy to find on every page.</li></ol><blockquote><p>Simplicity is the ultimate sophistication — especially for websites your whole team needs to manage.</p></blockquote>',
                'featured_image' => '/theme-assets/starter/images/sample-news-2.svg',
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => now()->subDays(2),
                'meta_title' => 'How to Keep Your Business Website Fast and Reliable',
                'meta_description' => 'Practical tips to keep your business website fast, secure, and easy to manage.',
                'author_id' => $authorId,
            ],
            [
                'slug' => 'upcoming-promotion-announcement-draft',
                'title' => 'Upcoming Year-End Announcement (Draft Sample)',
                'excerpt' => 'This is a draft article visible only inside the Admin Panel until you click Publish.',
                'body' => '<p>This draft demonstrates how editors can prepare announcements ahead of time before publishing them to the public website.</p>',
                'featured_image' => null,
                'status' => Post::STATUS_DRAFT,
                'published_at' => null,
                'meta_title' => null,
                'meta_description' => null,
                'author_id' => $authorId,
            ],
        ];

        foreach ($posts as $postData) {
            Post::firstOrCreate(['slug' => $postData['slug']], $postData);
        }

        // Sample Custom Pages
        $pages = [
            [
                'slug' => 'about-us',
                'title' => 'About Us',
                'body' => '<p>Founded with a clear mission to deliver honest, dependable service, our team partners with businesses of all sizes to help them grow with confidence.</p><h2>Our Values</h2><ul><li><strong>Clarity:</strong> Straightforward communication without confusing jargon.</li><li><strong>Reliability:</strong> On-time delivery and responsive after-care support.</li><li><strong>Craftsmanship:</strong> Attention to detail in every project we take on.</li></ul><p>You can edit this page anytime inside <strong>Admin Panel &rarr; Pages</strong>, or create brand-new pages like Services, FAQ, or Privacy Policy.</p>',
                'featured_image' => '/theme-assets/starter/images/sample-page.svg',
                'status' => Page::STATUS_PUBLISHED,
                'show_in_nav' => true,
                'nav_order' => 1,
                'meta_title' => 'About Us — Nusa Digital Studio',
                'meta_description' => 'Learn more about our company, our values, and how we help clients succeed.',
                'author_id' => $authorId,
            ],
            [
                'slug' => 'services',
                'title' => 'Services',
                'body' => '<p>We offer tailored solutions designed to match your exact goals and budget.</p><h3>1. Strategy &amp; Consultation</h3><p>We listen first, map out practical milestones, and recommend only what brings real value.</p><h3>2. Design &amp; Implementation</h3><p>Clean, modern deliverables built for long-term durability and easy day-to-day updates.</p><h3>3. Ongoing Care</h3><p>Direct human support whenever you need updates, backups, or enhancements.</p>',
                'featured_image' => null,
                'status' => Page::STATUS_PUBLISHED,
                'show_in_nav' => true,
                'nav_order' => 2,
                'meta_title' => 'Our Services — Nusa Digital Studio',
                'meta_description' => 'Explore our full suite of services tailored for modern businesses.',
                'author_id' => $authorId,
            ],
        ];

        foreach ($pages as $pageData) {
            Page::firstOrCreate(['slug' => $pageData['slug']], $pageData);
        }

        // Enable safe Zero-PHP starter add-ons out of the box
        foreach (['contact-form' => true, 'whatsapp-float' => true, 'announcement-bar' => false] as $addonSlug => $enabled) {
            \App\Models\AddonState::firstOrCreate(
                ['slug' => $addonSlug],
                ['is_enabled' => $enabled]
            );
        }
    }
}
