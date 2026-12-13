<?php

namespace App\Support\PageBuilder;

use App\Models\BioLink;
use App\Models\GalleryItem;
use App\Models\Media;
use App\Models\Post;
use App\Models\Product;
use App\Support\Cms;
use App\Support\ImageVariants;
use App\Support\NotificationService;
use App\Support\Payments\PaymentManager;
use Illuminate\Support\Facades\Schema;

/**
 * Renders All-in-One Visual Builder sections into clean, mobile-first, Zero-PHP HTML.
 */
class SectionRenderer
{
    /**
     * @param  list<array<string, mixed>>  $sections
     */
    public static function render(array $sections, bool $builderMode = false): string
    {
        $chunks = [];
        $hasProducts = false;
        $hasGallery = false;

        foreach ($sections as $index => $section) {
            $type = (string) ($section['type'] ?? '');
            $id = (string) ($section['id'] ?? 'sec_'.$index);
            $data = is_array($section['data'] ?? null) ? $section['data'] : [];

            if ($type === 'products') {
                $hasProducts = true;
            }
            if ($type === 'gallery') {
                $hasGallery = true;
            }

            $inner = self::renderSectionBody($type, $data);
            if ($inner === '') {
                continue;
            }

            $rawBg = (string) ($data['bg'] ?? 'default');
            $rawAlign = (string) ($data['align'] ?? 'left');
            $rawPad = (string) ($data['padding'] ?? 'normal');
            $bg = in_array($rawBg, SectionCatalog::BACKGROUNDS, true) ? $rawBg : 'default';
            $align = in_array($rawAlign, SectionCatalog::ALIGNS, true) ? $rawAlign : 'left';
            $pad = in_array($rawPad, SectionCatalog::PADDINGS, true) ? $rawPad : 'normal';
            $anchor = ! empty($data['anchor']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $data['anchor']) : '';
            if ($anchor === '' && $type === 'products') {
                $anchor = 'shop-catalog';
            } elseif ($anchor === '' && $type === 'pricing') {
                $anchor = 'pricing';
            } elseif ($anchor === '' && $type === 'columns') {
                $anchor = 'features';
            } elseif ($anchor === '' && $type === 'contact_form') {
                $anchor = 'contact';
            }

            $idAttr = $anchor !== '' ? ' id="'.e($anchor).'"' : '';
            $builderAttrs = $builderMode
                ? ' data-builder-section="'.e($id).'" data-builder-type="'.e($type).'" data-builder-index="'.$index.'"'
                : ' data-section-id="'.e($id).'"';

            $chunks[] = "<section{$idAttr} class=\"mc-sec mc-bg-{$bg} mc-align-{$align} mc-pad-{$pad}\"{$builderAttrs}>{$inner}</section>";
        }

        if ($hasGallery) {
            $chunks[] = self::renderGalleryLightboxMarkup();
        }
        if ($hasProducts) {
            $chunks[] = self::renderShopCartDrawerMarkup();
        }

        return implode("\n", $chunks);
    }

    /**
     * @param  array<string, mixed>  $d
     */
    private static function renderSectionBody(string $type, array $d): string
    {
        return match ($type) {
            'hero' => self::renderHero($d),
            'profile' => self::renderProfile($d),
            'columns' => self::renderColumns($d),
            'image_text' => self::renderImageText($d),
            'pricing' => self::renderPricing($d),
            'steps' => self::renderSteps($d),
            'cta' => self::renderCta($d),
            'numbers' => self::renderNumbers($d),
            'divider' => self::renderDivider($d),
            'heading' => self::renderHeading($d),
            'richtext' => self::renderRichText($d),
            'quote' => self::renderQuotes($d),
            'faq' => self::renderFaq($d),
            'image' => self::renderImage($d),
            'gallery' => self::renderGallery($d),
            'video' => self::renderVideo($d),
            'button' => self::renderButton($d),
            'link_list' => self::renderLinkList($d),
            'social_icons' => self::renderSocialIcons($d),
            'contact_buttons' => self::renderContactButtons($d),
            'contact_form' => self::renderContactForm($d),
            'products' => self::renderProducts($d),
            'latest_news' => self::renderLatestNews($d),
            default => '',
        };
    }

    /** @param array<string, mixed> $d */
    private static function renderSectionHeader(array $d): string
    {
        $eyebrow = trim((string) ($d['eyebrow'] ?? ''));
        $title = trim((string) ($d['title'] ?? ''));
        $subtitle = trim((string) ($d['subtitle'] ?? ''));

        if ($eyebrow === '' && $title === '' && $subtitle === '') {
            return '';
        }

        $html = '<div class="mc-head">';
        if ($eyebrow !== '') {
            $html .= '<div class="mc-eyebrow">'.e($eyebrow).'</div>';
        }
        if ($title !== '') {
            $html .= '<h2 class="mc-title">'.e($title).'</h2>';
        }
        if ($subtitle !== '') {
            $html .= '<div class="mc-sub mc-prose">'.$subtitle.'</div>';
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * Alt text for a section image: the Media Library's alt text when the image has one,
     * otherwise the nearby heading or caption. Empty means decorative (screen readers skip it).
     */
    private static function altText(string $url, string $fallback = ''): string
    {
        $alt = Media::altFor($url);

        return $alt !== '' ? $alt : trim($fallback);
    }

    private static function resolveHref(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '#';
        }
        if (str_starts_with($url, '#') || preg_match('/^(https?:|mailto:|tel:)/i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '/')) {
            return Cms::resolvePublicUrl($url);
        }

        return $url;
    }

    /** @param array<string, mixed> $d */
    private static function renderHero(array $d): string
    {
        $layout = (string) ($d['layout'] ?? 'split');
        $img = Cms::resolvePublicUrl((string) ($d['image'] ?? ''));
        $eyebrow = trim((string) ($d['eyebrow'] ?? ''));
        $title = trim((string) ($d['title'] ?? ''));
        $body = (string) ($d['body'] ?? '');
        $btn1Label = trim((string) ($d['button_label'] ?? ''));
        $btn1Url = self::resolveHref((string) ($d['button_url'] ?? ''));
        $btn2Label = trim((string) ($d['secondary_label'] ?? ''));
        $btn2Url = self::resolveHref((string) ($d['secondary_url'] ?? ''));

        $actions = '';
        if ($btn1Label !== '' || $btn2Label !== '') {
            $actions = '<div class="mc-actions">';
            if ($btn1Label !== '') {
                $actions .= '<a href="'.e($btn1Url).'" class="mc-btn mc-btn-primary">'.e($btn1Label).'</a>';
            }
            if ($btn2Label !== '') {
                $actions .= '<a href="'.e($btn2Url).'" class="mc-btn mc-btn-outline">'.e($btn2Label).'</a>';
            }
            $actions .= '</div>';
        }

        $copy = '<div class="mc-hero-copy">'
            .($eyebrow !== '' ? '<div class="mc-eyebrow">'.e($eyebrow).'</div>' : '')
            .($title !== '' ? '<h1 class="mc-hero-title">'.e($title).'</h1>' : '')
            .($body !== '' ? '<div class="mc-hero-body mc-prose">'.$body.'</div>' : '')
            .$actions
            .'</div>';

        $media = ($img !== '' && $layout !== 'compact')
            ? '<div class="mc-hero-media"><img src="'.e($img).'"'.ImageVariants::attributes($img, '(min-width: 900px) 50vw, 100vw').' alt="'.e(self::altText($img, $title)).'" loading="eager"></div>'
            : '';

        $wrapClass = $layout === 'split' && $media !== '' ? 'mc-hero-split' : 'mc-hero-centered';

        return "<div class=\"mc-container\"><div class=\"{$wrapClass}\">{$copy}{$media}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderProfile(array $d): string
    {
        $avatar = Cms::resolvePublicUrl((string) ($d['avatar'] ?? ''));
        $name = trim((string) ($d['name'] ?? Cms::setting('site_title', 'Website')));
        $badge = trim((string) ($d['badge'] ?? ''));
        $bio = (string) ($d['bio'] ?? '');
        $initial = strtoupper(substr($name, 0, 1) ?: 'M');

        $avatarHtml = $avatar !== ''
            ? '<img src="'.e($avatar).'" alt="'.e(self::altText($avatar, $name)).'" class="mc-profile-avatar">'
            : '<div class="mc-profile-avatar mc-profile-initial">'.e($initial).'</div>';

        return '<div class="mc-container mc-narrow"><div class="mc-profile">'
            .$avatarHtml
            .($badge !== '' ? '<div class="mc-eyebrow">'.e($badge).'</div>' : '')
            .'<h1 class="mc-profile-name">'.e($name).'</h1>'
            .($bio !== '' ? '<div class="mc-profile-bio mc-prose">'.$bio.'</div>' : '')
            .'</div></div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderColumns(array $d): string
    {
        $cols = in_array((int) ($d['cols'] ?? 3), [2, 3, 4], true) ? (int) $d['cols'] : 3;
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];

        $cards = '';
        foreach ($items as $item) {
            $icon = trim((string) ($item['icon'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            $text = (string) ($item['text'] ?? '');
            $cards .= '<article class="mc-card">'
                .($icon !== '' ? '<div class="mc-card-icon">'.e($icon).'</div>' : '')
                .($title !== '' ? '<h3 class="mc-card-title">'.e($title).'</h3>' : '')
                .($text !== '' ? '<div class="mc-card-text mc-prose">'.$text.'</div>' : '')
                .'</article>';
        }

        return '<div class="mc-container">'.self::renderSectionHeader($d)."<div class=\"mc-grid mc-cols-{$cols}\">{$cards}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderImageText(array $d): string
    {
        $img = Cms::resolvePublicUrl((string) ($d['image'] ?? ''));
        $pos = ($d['image_position'] ?? 'left') === 'right' ? 'right' : 'left';
        $eyebrow = trim((string) ($d['eyebrow'] ?? ''));
        $title = trim((string) ($d['title'] ?? ''));
        $body = (string) ($d['body'] ?? '');
        $btnLabel = trim((string) ($d['button_label'] ?? ''));
        $btnUrl = self::resolveHref((string) ($d['button_url'] ?? ''));

        $media = $img !== ''
            ? '<div class="mc-split-media"><img src="'.e($img).'"'.ImageVariants::attributes($img, '(min-width: 900px) 50vw, 100vw').' alt="'.e(self::altText($img, $title)).'" loading="lazy"></div>'
            : '<div class="mc-split-media mc-split-empty">No image selected</div>';

        $copy = '<div class="mc-split-copy">'
            .($eyebrow !== '' ? '<div class="mc-eyebrow">'.e($eyebrow).'</div>' : '')
            .($title !== '' ? '<h2 class="mc-title">'.e($title).'</h2>' : '')
            .($body !== '' ? '<div class="mc-prose">'.$body.'</div>' : '')
            .($btnLabel !== '' ? '<div class="mc-actions"><a href="'.e($btnUrl).'" class="mc-btn mc-btn-primary">'.e($btnLabel).'</a></div>' : '')
            .'</div>';

        $orderClass = $pos === 'right' ? 'mc-split mc-split-reverse' : 'mc-split';

        return "<div class=\"mc-container\"><div class=\"{$orderClass}\">{$media}{$copy}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderPricing(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $cards = '';
        foreach ($items as $item) {
            $featured = ! empty($item['featured']);
            $badge = trim((string) ($item['badge'] ?? ''));
            $name = trim((string) ($item['name'] ?? ''));
            $price = trim((string) ($item['price'] ?? ''));
            $features = (string) ($item['features'] ?? '');
            $btnLabel = trim((string) ($item['button_label'] ?? 'Choose'));
            $btnUrl = self::resolveHref((string) ($item['button_url'] ?? '#contact'));

            $cls = $featured ? 'mc-price-card is-featured' : 'mc-price-card';
            $btnCls = $featured ? 'mc-btn mc-btn-primary mc-btn-full' : 'mc-btn mc-btn-outline mc-btn-full';

            $cards .= "<article class=\"{$cls}\">"
                .($badge !== '' ? '<span class="mc-price-badge">'.e($badge).'</span>' : '')
                .'<h3 class="mc-price-name">'.e($name).'</h3>'
                .'<div class="mc-price-amount">'.e($price).'</div>'
                .'<div class="mc-price-features mc-prose">'.$features.'</div>'
                .($btnLabel !== '' ? '<a href="'.e($btnUrl).'" class="'.$btnCls.'">'.e($btnLabel).'</a>' : '')
                .'</article>';
        }

        $cols = count($items) === 2 ? 2 : 3;

        return '<div class="mc-container">'.self::renderSectionHeader($d)."<div class=\"mc-grid mc-cols-{$cols}\">{$cards}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderSteps(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $cards = '';
        foreach (array_values($items) as $i => $item) {
            $num = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $cards .= '<article class="mc-step-card">'
                .'<div class="mc-step-num">'.$num.'</div>'
                .'<h3 class="mc-card-title">'.e((string) ($item['title'] ?? '')).'</h3>'
                .'<div class="mc-card-text mc-prose">'.((string) ($item['text'] ?? '')).'</div>'
                .'</article>';
        }

        return '<div class="mc-container">'.self::renderSectionHeader($d)."<div class=\"mc-grid mc-cols-3\">{$cards}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderCta(array $d): string
    {
        $title = trim((string) ($d['title'] ?? ''));
        $body = (string) ($d['body'] ?? '');
        $btnLabel = trim((string) ($d['button_label'] ?? ''));
        $btnUrl = (string) ($d['button_url'] ?? '');

        if ($btnUrl === '' || $btnUrl === '#whatsapp') {
            $wa = Cms::whatsappUrl();
            if ($wa) {
                $btnUrl = $wa;
            }
        }
        $btnUrl = self::resolveHref($btnUrl);

        $btnHtml = $btnLabel !== ''
            ? '<div class="mc-actions"><a href="'.e($btnUrl).'" class="mc-btn mc-btn-cta">'.e($btnLabel).'</a></div>'
            : '';

        return '<div class="mc-container"><div class="mc-cta-box">'
            .($title !== '' ? '<h2 class="mc-cta-title">'.e($title).'</h2>' : '')
            .($body !== '' ? '<div class="mc-cta-body mc-prose">'.$body.'</div>' : '')
            .$btnHtml
            .'</div></div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderNumbers(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $cells = '';
        foreach ($items as $item) {
            $cells .= '<div class="mc-stat">'
                .'<div class="mc-stat-val">'.e((string) ($item['value'] ?? '')).'</div>'
                .'<div class="mc-stat-lbl">'.e((string) ($item['label'] ?? '')).'</div>'
                .'</div>';
        }
        $cols = min(4, max(2, count($items)));

        return '<div class="mc-container">'.self::renderSectionHeader($d)."<div class=\"mc-grid mc-cols-{$cols} mc-stats-row\">{$cells}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderDivider(array $d): string
    {
        $style = (string) ($d['style'] ?? 'line');
        if ($style === 'dots') {
            return '<div class="mc-container"><div class="mc-div-dots">&bull; &bull; &bull;</div></div>';
        }
        if ($style === 'space') {
            return '<div class="mc-div-space"></div>';
        }

        return '<div class="mc-container"><hr class="mc-div-line"></div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderHeading(array $d): string
    {
        return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d).'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderRichText(array $d): string
    {
        $title = trim((string) ($d['title'] ?? ''));
        $body = (string) ($d['body'] ?? '');

        return '<div class="mc-container mc-narrow">'
            .($title !== '' ? '<h2 class="mc-title" style="margin-bottom:14px;">'.e($title).'</h2>' : '')
            .'<div class="mc-prose mc-rich-block">'.$body.'</div>'
            .'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderQuotes(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $cards = '';
        foreach ($items as $item) {
            $quote = trim((string) ($item['quote'] ?? ''));
            $author = trim((string) ($item['author'] ?? ''));
            $role = trim((string) ($item['role'] ?? ''));
            $meta = implode(' — ', array_filter([$author, $role]));
            $cards .= '<blockquote class="mc-quote-card">'
                .'<p class="mc-quote-text">&ldquo;'.e($quote).'&rdquo;</p>'
                .($meta !== '' ? '<footer class="mc-quote-meta">'.e($meta).'</footer>' : '')
                .'</blockquote>';
        }
        $cols = count($items) === 1 ? 1 : (count($items) === 2 ? 2 : 3);

        return '<div class="mc-container">'.self::renderSectionHeader($d)."<div class=\"mc-grid mc-cols-{$cols}\">{$cards}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderFaq(array $d): string
    {
        $items = is_array($d['items'] ?? null) ? $d['items'] : [];
        $list = '';
        foreach ($items as $i => $item) {
            $open = $i === 0 ? ' open' : '';
            $list .= "<details class=\"mc-faq-item\"{$open}>"
                .'<summary class="mc-faq-q">'.e((string) ($item['question'] ?? '')).'</summary>'
                .'<div class="mc-faq-a mc-prose">'.((string) ($item['answer'] ?? '')).'</div>'
                .'</details>';
        }

        return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d)."<div class=\"mc-faq-list\">{$list}</div></div>";
    }

    /** @param array<string, mixed> $d */
    private static function renderImage(array $d): string
    {
        $img = Cms::resolvePublicUrl((string) ($d['image'] ?? ''));
        $caption = trim((string) ($d['caption'] ?? ''));
        $linkUrl = trim((string) ($d['link_url'] ?? ''));
        $size = (string) ($d['size'] ?? 'wide');

        if ($img === '') {
            return '<div class="mc-container mc-narrow"><div class="mc-empty-note">Select an image in the Section tab.</div></div>';
        }

        $imgTag = '<img src="'.e($img).'"'.ImageVariants::attributes($img).' alt="'.e(self::altText($img, $caption)).'" loading="lazy" class="mc-figure-img">';
        if ($linkUrl !== '') {
            $resolvedLink = self::resolveHref($linkUrl);
            $ext = str_starts_with($resolvedLink, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '';
            $imgTag = '<a href="'.e($resolvedLink).'"'.$ext.'>'.$imgTag.'</a>';
        }

        $containerClass = $size === 'narrow' ? 'mc-container mc-narrow' : ($size === 'full' ? 'mc-container-full' : 'mc-container');

        return "<div class=\"{$containerClass}\"><figure class=\"mc-figure\">{$imgTag}"
            .($caption !== '' ? '<figcaption class="mc-figcaption">'.e($caption).'</figcaption>' : '')
            .'</figure></div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderGallery(array $d): string
    {
        $source = (string) ($d['source'] ?? 'sqlite');
        $gs = Cms::gallerySettings();
        $showFilters = ((bool) ($d['show_filters'] ?? true)) && $gs['show_filters'];

        $items = [];
        if ($source === 'custom' && ! empty($d['items']) && is_array($d['items'])) {
            foreach ($d['items'] as $it) {
                $img = Cms::resolvePublicUrl((string) ($it['image'] ?? ''));
                if ($img === '') {
                    continue;
                }
                $items[] = [
                    'title' => (string) ($it['title'] ?? ''),
                    'category' => (string) ($it['category'] ?? 'General'),
                    'image_url' => $img,
                    'caption' => (string) ($it['caption'] ?? ''),
                ];
            }
        } elseif (Schema::hasTable('gallery_items')) {
            $query = GalleryItem::query()->where('is_published', true);
            match ($gs['sort']) {
                'newest' => $query->orderByDesc('id'),
                'oldest' => $query->orderBy('id'),
                'title' => $query->orderBy('title'),
                default => $query->orderBy('sort_order')->orderByDesc('id'),
            };
            $items = $query->get()->map(fn (GalleryItem $g) => [
                'title' => $g->title,
                'category' => (string) ($g->category ?: 'General'),
                'image_url' => $g->resolvedImageUrl(),
                'caption' => (string) ($g->caption ?? ''),
            ])->all();
        }

        $categories = array_values(array_unique(array_filter(array_column($items, 'category'))));
        $filterBar = '';
        if ($showFilters && count($categories) > 1) {
            $filterBar = '<div class="mc-filters" data-mc-gallery-filters><button type="button" class="mc-filter-btn is-active" data-filter="all">All</button>';
            foreach ($categories as $cat) {
                $filterBar .= '<button type="button" class="mc-filter-btn" data-filter="'.e($cat).'">'.e($cat).'</button>';
            }
            $filterBar .= '</div>';
        }

        if ($items === []) {
            return '<div class="mc-container">'.self::renderSectionHeader($d).'<div class="mc-empty-note">No gallery photos yet — add items in Admin &rarr; Gallery / Portfolio.</div></div>';
        }

        $ratioSlug = str_replace('/', '-', $gs['aspect_ratio']);
        $gridClasses = implode(' ', array_filter([
            'mc-gallery-grid',
            'mc-gal-cols-'.$gs['columns'],
            'mc-gal-gap-'.$gs['gap'],
            'mc-gal-style-'.$gs['card_style'],
            'mc-gal-ratio-'.$ratioSlug,
            $gs['hover_zoom'] ? 'mc-gal-zoom' : '',
        ]));

        $showMeta = $gs['show_category'] || $gs['show_title'] || $gs['show_caption'];
        $grid = '<div class="'.e($gridClasses).'" data-mc-gallery-grid>';
        foreach ($items as $it) {
            $metaHtml = '';
            if ($showMeta) {
                $metaInner = '';
                if ($gs['show_category'] && $it['category'] !== '') {
                    $metaInner .= '<span class="mc-gal-cat">'.e($it['category']).'</span>';
                }
                if ($gs['show_title'] && $it['title'] !== '') {
                    $metaInner .= '<strong>'.e($it['title']).'</strong>';
                }
                if ($gs['show_caption'] && $it['caption'] !== '') {
                    $metaInner .= '<small>'.e($it['caption']).'</small>';
                }
                if ($metaInner !== '') {
                    $metaHtml = '<span class="mc-gal-meta">'.$metaInner.'</span>';
                }
            }

            $imgTag = '<span class="mc-gal-media"><img src="'.e($it['image_url']).'"'.ImageVariants::attributes((string) $it['image_url'], '(min-width: 900px) 33vw, 50vw').' alt="'.e(self::altText((string) $it['image_url'], (string) $it['title'])).'" loading="lazy"></span>';

            if ($gs['enable_lightbox']) {
                $grid .= '<figure class="mc-gal-card" data-category="'.e($it['category']).'">'
                    .'<button type="button" class="mc-gal-trigger" data-mc-lightbox-src="'.e($it['image_url']).'" data-mc-lightbox-title="'.e($it['title']).'" data-mc-lightbox-caption="'.e($it['caption']).'" data-mc-lightbox-category="'.e($it['category']).'">'
                    .$imgTag.$metaHtml.'</button></figure>';
            } else {
                $grid .= '<figure class="mc-gal-card" data-category="'.e($it['category']).'">'
                    .'<div class="mc-gal-static">'.$imgTag.$metaHtml.'</div></figure>';
            }
        }
        $grid .= '</div>';

        return '<div class="mc-container">'.self::renderSectionHeader($d).$filterBar.$grid.'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderVideo(array $d): string
    {
        $embed = SectionCatalog::safeVideoEmbedUrl((string) ($d['video_url'] ?? ''));
        $caption = trim((string) ($d['caption'] ?? ''));

        $body = $embed
            ? '<div class="mc-video-wrap"><iframe src="'.e($embed).'" title="'.e((string) ($d['title'] ?? 'Video')).'" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>'
            : '<div class="mc-empty-note">Paste a YouTube or Vimeo URL in the Section tab to embed a video.</div>';

        return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d).$body
            .($caption !== '' ? '<p class="mc-figcaption">'.e($caption).'</p>' : '')
            .'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderButton(array $d): string
    {
        $label = trim((string) ($d['label'] ?? 'Learn More'));
        $url = self::resolveHref((string) ($d['url'] ?? '#'));
        $style = ($d['style'] ?? 'primary') === 'outline' ? 'mc-btn-outline' : 'mc-btn-primary';

        return '<div class="mc-container mc-narrow"><div class="mc-actions"><a href="'.e($url).'" class="mc-btn '.$style.'">'.e($label).'</a></div></div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderLinkList(array $d): string
    {
        $source = (string) ($d['source'] ?? 'sqlite');
        $links = [];

        if ($source === 'sqlite' && Schema::hasTable('bio_links')) {
            $links = BioLink::query()->active()->get()->map(fn (BioLink $b) => [
                'icon' => (string) ($b->icon ?? ''),
                'title' => $b->title,
                'subtitle' => (string) ($b->subtitle ?? ''),
                'url' => route('bio.go', $b),
                'highlight' => $b->button_style === BioLink::STYLE_HIGHLIGHT,
            ])->all();
        }
        if ($links === [] && is_array($d['items'] ?? null)) {
            $links = $d['items'];
        }

        if ($links === []) {
            return '<div class="mc-container mc-bio-wrap">'.self::renderSectionHeader($d).'<div class="mc-empty-note">Add clickable links in Admin &rarr; Bio Links or switch source to Custom.</div></div>';
        }

        $html = '<div class="mc-bio-list">';
        foreach ($links as $l) {
            $cls = ! empty($l['highlight']) ? 'mc-bio-item is-highlight' : 'mc-bio-item';
            $icon = trim((string) ($l['icon'] ?? ''));
            $iconHtml = '';
            if ($icon !== '') {
                $iconHtml = \App\Support\Icons::has($icon)
                    ? '<span class="mc-bio-icon">'.\App\Support\Icons::svg($icon, 18).'</span>'
                    : '<span class="mc-bio-icon">'.e($icon).'</span>';
            }
            $sub = trim((string) ($l['subtitle'] ?? ''));
            $href = self::resolveHref((string) ($l['url'] ?? '#'));
            $ext = str_starts_with($href, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '';
            $html .= '<a href="'.e($href).'" class="'.$cls.'"'.$ext.'>'
                .$iconHtml
                .'<span class="mc-bio-copy"><strong>'.e((string) ($l['title'] ?? '')).'</strong>'
                .($sub !== '' ? '<small>'.e($sub).'</small>' : '')
                .'</span><span class="mc-bio-arrow">&rarr;</span></a>';
        }
        $html .= '</div>';

        return '<div class="mc-container mc-bio-wrap">'.self::renderSectionHeader($d).$html.'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderSocialIcons(array $d): string
    {
        $socials = Cms::socialLinks();
        if ($socials === []) {
            return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d).'<div class="mc-empty-note">Add your social profiles in Admin &rarr; Site Settings.</div></div>';
        }

        $pills = '<div class="mc-social-row">';
        foreach ($socials as $s) {
            $pills .= '<a href="'.e($s['url']).'" target="_blank" rel="noopener noreferrer" class="mc-social-pill">'.e($s['label']).'</a>';
        }
        $pills .= '</div>';

        return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d).$pills.'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderContactButtons(array $d): string
    {
        $wa = Cms::whatsappUrl();
        $phone = trim((string) Cms::setting('phone', ''));
        $email = trim((string) Cms::setting('email', ''));

        $btns = [];
        if ($wa) {
            $btns[] = '<a href="'.e($wa).'" target="_blank" rel="noopener noreferrer" class="mc-btn mc-btn-wa">'.\App\Support\Icons::svg('message', 16).' '.e(__('cms.front.whatsapp_us')).'</a>';
        }
        if ($phone !== '') {
            $href = 'tel:'.preg_replace('/[^0-9+]/', '', $phone);
            $btns[] = '<a href="'.e($href).'" class="mc-btn mc-btn-primary">'.\App\Support\Icons::svg('phone', 16).' '.e(__('cms.front.call_us')).'</a>';
        }
        if ($email !== '') {
            $btns[] = '<a href="mailto:'.e($email).'" class="mc-btn mc-btn-outline">'.\App\Support\Icons::svg('mail', 16).' '.e($email).'</a>';
        }

        $inner = $btns !== []
            ? '<div class="mc-actions">'.implode('', $btns).'</div>'
            : '<div class="mc-empty-note">Configure WhatsApp, Phone, or Email in Admin &rarr; Site Settings.</div>';

        return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d).$inner.'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderContactForm(array $d): string
    {
        $csrf = csrf_token();
        $action = route('cms.forms.submit', 'contact-form');
        $success = session('addon_form_success_contact-form') ?: session('cms_form_success');
        $successHtml = is_string($success) && $success !== ''
            ? '<div class="mc-checkout-msg" role="status" style="margin-bottom:14px;">'.e($success).'</div>'
            : '';

        $addon = \App\Support\AddonManager::find('contact-form');
        $btnLabel = (string) ($addon['config']['button_label'] ?? 'Send Message');
        $fieldsHtml = $addon
            ? \App\Support\AddonManager::renderFormFieldsHtml($addon, 'mc-field')
            : '<div class="mc-field"><label>Full Name *</label><input type="text" name="name" required placeholder="Your name"></div>'
                .'<div class="mc-field"><label>Email Address *</label><input type="email" name="email" required placeholder="you@example.com"></div>'
                .'<div class="mc-field"><label>Phone / WhatsApp</label><input type="text" name="phone" placeholder="+60 12-345 6789"></div>'
                .'<div class="mc-field"><label>Message *</label><textarea name="message" rows="4" required placeholder="How can we help you?"></textarea></div>';

        return '<div class="mc-container mc-narrow">'.self::renderSectionHeader($d)
            .$successHtml
            .'<form id="addon-form-contact-form" method="POST" action="'.e($action).'" class="mc-form-card">'
            .'<input type="hidden" name="_token" value="'.e($csrf).'">'
            .'<input type="text" name="_hp_website" style="display:none" tabindex="-1" autocomplete="off">'
            .$fieldsHtml
            .'<button type="submit" class="mc-btn mc-btn-primary">'.e($btnLabel).'</button>'
            .'</form></div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderProducts(array $d): string
    {
        $currency = (string) Cms::setting('shop_currency', 'RM');
        $showFilters = (bool) ($d['show_filters'] ?? true);

        $products = Schema::hasTable('products')
            ? Product::query()->active()->get()
            : collect();

        $topBar = '<div class="mc-shop-bar">'
            .'<button type="button" class="mc-btn mc-btn-primary mc-shop-cart-trigger" data-mc-open-cart>'.\App\Support\Icons::svg('cart', 16).' Cart <span class="mc-cart-count" data-mc-cart-count>0</span></button>'
            .'</div>';

        if ($products->isEmpty()) {
            return '<div class="mc-container">'.self::renderSectionHeader($d).'<div class="mc-empty-note">No products yet — add products in Admin &rarr; Products.</div></div>';
        }

        $categories = $products->pluck('category')->filter()->unique()->values()->all();
        $filterBar = '';
        if ($showFilters && count($categories) > 1) {
            $filterBar = '<div class="mc-filters" data-mc-shop-filters><button type="button" class="mc-filter-btn is-active" data-filter="all">All</button>';
            foreach ($categories as $cat) {
                $filterBar .= '<button type="button" class="mc-filter-btn" data-filter="'.e((string) $cat).'">'.e((string) $cat).'</button>';
            }
            $filterBar .= '</div>';
        }

        $grid = '<div class="mc-shop-grid" data-mc-shop-grid data-currency="'.e($currency).'">';
        foreach ($products as $p) {
            $img = $p->resolvedImageUrl();
            $cat = (string) ($p->category ?: 'General');
            $available = $p->isAvailable();
            $compare = $p->formattedComparePrice($currency);

            $grid .= '<article class="mc-product-card" data-category="'.e($cat).'">'
                .'<div class="mc-product-img">'
                .($img ? '<img src="'.e($img).'"'.ImageVariants::attributes($img, '(min-width: 900px) 33vw, 50vw').' alt="'.e($p->name).'" loading="lazy">' : '<div class="mc-product-fallback">'.e($p->name).'</div>')
                .($p->stock_status === Product::STOCK_LOW_STOCK ? '<span class="mc-badge mc-badge-warn">Low Stock</span>' : '')
                .($p->stock_status === Product::STOCK_OUT_OF_STOCK ? '<span class="mc-badge mc-badge-danger">Out of Stock</span>' : '')
                .'</div><div class="mc-product-body">'
                .'<div class="mc-gal-cat">'.e($cat).'</div>'
                .'<h3 class="mc-card-title">'.e($p->name).'</h3>'
                .($p->short_description ? '<p class="mc-product-desc">'.e($p->short_description).'</p>' : '')
                .'<div class="mc-product-price"><strong>'.e($p->formattedPrice($currency)).'</strong>'
                .($compare ? '<s>'.e($compare).'</s>' : '')
                .'</div>'
                .($available
                    ? '<button type="button" class="mc-btn mc-btn-primary mc-btn-full" data-mc-add-cart data-id="'.$p->id.'" data-name="'.e($p->name).'" data-price="'.$p->price_sen.'">+ Add to Cart</button>'
                    : '<button type="button" class="mc-btn mc-btn-outline mc-btn-full" disabled>Out of Stock</button>')
                .'</div></article>';
        }
        $grid .= '</div>';

        return '<div class="mc-container">'.self::renderSectionHeader($d).$topBar.$filterBar.$grid.'</div>';
    }

    /** @param array<string, mixed> $d */
    private static function renderLatestNews(array $d): string
    {
        $limit = max(1, min(12, (int) ($d['limit'] ?? 3)));
        $showCategories = (bool) ($d['show_categories'] ?? false);
        $activeCat = trim((string) request()->query('category', ''));

        $posts = Post::query()
            ->published()
            ->when($activeCat !== '', fn ($q) => $q->where('category', $activeCat))
            ->latest('published_at')
            ->latest('id')
            ->limit($limit)
            ->get();

        $filterBar = '';
        if ($showCategories) {
            $cats = Post::query()
                ->published()
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->distinct()
                ->orderBy('category')
                ->pluck('category')
                ->all();
            if ($cats !== []) {
                $filterBar = '<div class="mc-filters"><a href="'.e(route('home')).'" class="mc-filter-btn'.($activeCat === '' ? ' is-active' : '').'">All</a>';
                foreach ($cats as $cat) {
                    $filterBar .= '<a href="'.e(route('home', ['category' => $cat])).'" class="mc-filter-btn'.($activeCat === $cat ? ' is-active' : '').'">'.e($cat).'</a>';
                }
                $filterBar .= '</div>';
            }
        }

        if ($posts->isEmpty()) {
            return '<div class="mc-container">'.self::renderSectionHeader($d).$filterBar.'<div class="mc-empty-note">'.e(__('cms.front.no_posts')).'</div></div>';
        }

        $cards = '';
        foreach ($posts as $post) {
            $img = $post->featuredImageUrl();
            $date = ($post->published_at ?? $post->created_at)->format('d M Y');
            $initial = strtoupper(substr($post->title, 0, 1) ?: 'N');
            $cards .= '<article class="mc-news-card">'
                .'<a href="'.e($post->publicUrl()).'" class="mc-news-thumb">'
                .($img ? '<img src="'.e($img).'"'.ImageVariants::attributes($img, '(min-width: 900px) 33vw, 100vw').' alt="'.e($post->title).'" loading="lazy">' : '<div class="mc-news-fallback">'.e($initial).'</div>')
                .'</a><div class="mc-news-body">'
                .'<time class="mc-news-date">'.e($date).'</time>'
                .'<h3 class="mc-card-title"><a href="'.e($post->publicUrl()).'">'.e($post->title).'</a></h3>'
                .($post->excerpt ? '<p class="mc-product-desc">'.e($post->excerpt).'</p>' : '')
                .'<a href="'.e($post->publicUrl()).'" class="mc-news-more">'.e(__('cms.front.read_more')).' &rarr;</a>'
                .'</div></article>';
        }

        $moreLink = '<div class="mc-actions" style="margin-top:24px;"><a href="'.e(Cms::blogUrl()).'" class="mc-btn mc-btn-outline">'.e(__('cms.dashboard.view_all_posts')).' &rarr;</a></div>';

        return '<div class="mc-container">'.self::renderSectionHeader($d).$filterBar."<div class=\"mc-grid mc-cols-3\">{$cards}</div>{$moreLink}</div>";
    }

    private static function renderGalleryLightboxMarkup(): string
    {
        return <<<'HTML'
<div id="mc-lightbox" class="mc-lightbox" hidden role="dialog" aria-modal="true" aria-label="Image viewer">
    <div class="mc-lb-topbar">
        <span id="mc-lb-counter" class="mc-lb-counter"></span>
        <button type="button" class="mc-lb-close" data-mc-lb-close aria-label="Close">&times;</button>
    </div>
    <button type="button" class="mc-lb-nav mc-lb-prev" data-mc-lb-prev aria-label="Previous image">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
    </button>
    <div class="mc-lb-inner">
        <img id="mc-lb-img" src="" alt="">
        <div class="mc-lb-text">
            <span id="mc-lb-category" class="mc-lb-cat" hidden></span>
            <strong id="mc-lb-title"></strong>
            <p id="mc-lb-caption"></p>
        </div>
    </div>
    <button type="button" class="mc-lb-nav mc-lb-next" data-mc-lb-next aria-label="Next image">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
    </button>
</div>
HTML;
    }

    private static function renderShopCartDrawerMarkup(): string
    {
        $currency = e((string) Cms::setting('shop_currency', 'RM'));
        $checkoutUrl = e(route('cms.shop.checkout'));
        $csrf = e(csrf_token());
        $methods = array_values(PaymentManager::availableMethods());

        $waLabel = e(__('cms.shop.send_whatsapp'));
        $statusLabel = e(__('cms.shop.status_link'));
        // Receipts go out by email, so only ask for an address when the site can send one.
        $emailField = NotificationService::emailEnabled()
            ? '<div class="mc-field"><input type="email" name="customer_email" maxlength="150" autocomplete="email" placeholder="'.e(__('cms.shop.email_receipt_placeholder')).'"></div>'
            : '';
        $bankLabels = e((string) json_encode([
            'bank_name' => __('cms.shop.bank_name'),
            'bank_account' => __('cms.shop.bank_account'),
            'bank_holder' => __('cms.shop.bank_holder'),
            'hint' => __('cms.shop.transfer_hint'),
        ]));

        // No way to pay (no WhatsApp number, nothing else switched on): say so instead of a form that fails.
        $closed = $methods === []
            ? '<p class="mc-checkout-msg is-error">'.e(__('cms.shop.checkout_closed')).'</p>'
            : '';
        $submitDisabled = $methods === [] ? ' disabled' : '';

        $methodRadios = '';
        foreach ($methods as $idx => $m) {
            $checked = $idx === 0 ? ' checked' : '';
            $methodRadios .= '<label class="mc-pay-opt"><input type="radio" name="payment_method" value="'.e((string) $m['key']).'"'.$checked.'><span><strong>'.e((string) $m['label']).'</strong><small>'.e((string) ($m['description'] ?? '')).'</small></span></label>';
        }

        return <<<HTML
<div id="mc-cart-drawer" class="mc-drawer-backdrop" hidden data-checkout-url="{$checkoutUrl}" data-csrf="{$csrf}" data-currency="{$currency}" data-wa-label="{$waLabel}" data-status-label="{$statusLabel}" data-bank-labels="{$bankLabels}">
    <aside class="mc-drawer" role="dialog" aria-modal="true" aria-label="Shopping Cart">
        <div class="mc-drawer-head">
            <h3>Shopping Cart</h3>
            <button type="button" class="mc-drawer-close" data-mc-close-cart aria-label="Close">&times;</button>
        </div>
        <div id="mc-cart-items" class="mc-drawer-body"></div>
        <form id="mc-checkout-form" class="mc-drawer-foot">
            <div class="mc-cart-total"><span>Total</span><strong id="mc-cart-total-val">{$currency} 0.00</strong></div>
            <div class="mc-field"><input type="text" name="customer_name" required placeholder="Full Name *"></div>
            <div class="mc-field"><input type="text" name="customer_phone" required placeholder="Phone / WhatsApp *"></div>
            {$emailField}
            <div class="mc-field"><input type="text" name="customer_address" placeholder="Delivery Address (Optional)"></div>
            <input type="text" name="_hp_website" style="display:none" tabindex="-1" autocomplete="off" aria-hidden="true">
            <div class="mc-pay-list">{$methodRadios}</div>
            {$closed}
            <div id="mc-checkout-msg" class="mc-checkout-msg" hidden></div>
            <button type="submit" class="mc-btn mc-btn-primary mc-btn-full"{$submitDisabled}>Place Order</button>
        </form>
    </aside>
</div>
HTML;
    }
}
