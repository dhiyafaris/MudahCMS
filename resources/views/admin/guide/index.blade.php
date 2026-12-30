@extends('admin.layouts.app')

@php
    $guidePageTitle = $isSuperAdmin
        ? __('cms.guide.title')
        : \App\Support\Cms::clientBrandName().' — '.__('cms.guide.client_title_suffix');
    $wikiLang = app()->getLocale() === 'ms' ? 'ms' : 'en';
    $wikiUrl = config('cms.github_url').'/wiki';
@endphp
@section('title', $guidePageTitle)

@section('content')
    @php
        $formatGuide = static function (string $text): string {
            $safe = e($text);
            // Inline code `...`
            $safe = preg_replace('/`([^`]+)`/', '<code class="guide-code">$1</code>', $safe) ?? $safe;
            // Bold **...**
            $safe = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $safe) ?? $safe;
            // Italic *...*
            $safe = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $safe) ?? $safe;
            // Navigation arrow ->
            $safe = str_replace('-&gt;', '<span class="guide-arrow">&rarr;</span>', $safe);

            return nl2br($safe);
        };
    @endphp

    <div class="page-header">
        <div>
            <h1 class="page-title">{!! cms_icon('book', 22) !!} {{ $guidePageTitle }}</h1>
            <p class="page-subtitle">{{ __('cms.guide.subtitle') }}</p>
        </div>
        <div class="btn-group">
            <a href="{{ route('admin.builder.home') }}" class="btn btn-primary btn-sm">
                {!! cms_icon('edit', 14) !!} {{ __('cms.builder.open_builder_btn') }}
            </a>
            @if($isSuperAdmin)
                <a href="{{ $wikiUrl.($wikiLang === 'ms' ? '/BM-Utama' : '') }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                    {!! cms_icon('book', 14) !!} {{ __('cms.guide.wiki_btn') }}
                </a>
            @endif
            <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary btn-sm">
                &larr; {{ __('cms.nav.dashboard') }}
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <input
                type="search"
                id="guide-search"
                class="form-control"
                style="max-width:420px;"
                autocomplete="off"
                aria-label="{{ __('cms.guide.search_placeholder') }}"
                placeholder="{{ __('cms.guide.search_placeholder') }}"
            >
        </div>
    </div>

    @php
        $chapters = [
            1 => [
                'icon' => 'edit',
                'role' => 'all',
                'cta_url' => route('admin.builder.home'),
                'cta_label' => __('cms.builder.open_builder_btn'),
                'wiki' => ['en' => 'Page-Builder', 'ms' => 'BM-Pembina-Halaman'],
            ],
            2 => [
                'icon' => 'file',
                'role' => 'all',
                'cta_url' => route('admin.pages.index'),
                'cta_label' => __('cms.nav.pages'),
                'wiki' => ['en' => 'Pages-and-Menus', 'ms' => 'BM-Halaman-dan-Menu'],
            ],
            3 => [
                'icon' => 'news',
                'role' => 'all',
                'cta_url' => route('admin.posts.index'),
                'cta_label' => $blogLabel,
                'wiki' => ['en' => 'Posts', 'ms' => 'BM-Artikel'],
            ],
            4 => [
                'icon' => 'bag',
                'role' => 'all',
                'cta_url' => route('admin.products.index'),
                'cta_label' => __('cms.nav.products'),
                'wiki' => ['en' => 'Products-and-Orders', 'ms' => 'BM-Produk-dan-Pesanan'],
            ],
            5 => [
                'icon' => 'image',
                'role' => 'all',
                'cta_url' => route('admin.gallery.index'),
                'cta_label' => __('cms.nav.gallery'),
                'wiki' => ['en' => 'Build-a-Gallery', 'ms' => 'BM-Galeri'],
            ],
            6 => [
                'icon' => 'palette',
                'role' => 'all',
                'cta_url' => route('admin.design.customize'),
                'cta_label' => __('cms.nav.design'),
                'wiki' => ['en' => 'Colours-Fonts-Header-Footer', 'ms' => 'BM-Warna-Fon-Header-Footer'],
            ],
            7 => [
                'icon' => 'sparkles',
                'role' => 'super_admin',
                'cta_url' => route('admin.ai-themes.index'),
                'cta_label' => __('cms.nav.ai_studio'),
                'wiki' => ['en' => 'AI-Studio', 'ms' => 'BM-Studio-AI'],
            ],
            8 => [
                'icon' => 'mail',
                'role' => 'super_admin',
                'cta_url' => route('admin.settings.edit').'#notifications-section',
                'cta_label' => __('cms.notifications.section_title'),
                'wiki' => ['en' => 'Settings-and-Alerts', 'ms' => 'BM-Tetapan-dan-Notifikasi'],
            ],
            9 => [
                'icon' => 'shield',
                'role' => 'super_admin',
                'cta_url' => route('admin.profile.edit'),
                'cta_label' => __('cms.nav.profile'),
                'wiki' => ['en' => 'Security-and-Passwords', 'ms' => 'BM-Keselamatan'],
            ],
            10 => [
                'icon' => 'server',
                'role' => 'super_admin',
                'cta_url' => route('admin.system.index'),
                'cta_label' => __('cms.nav.system'),
                'wiki' => ['en' => 'Backups-and-Restore', 'ms' => 'BM-Sandaran'],
            ],
            11 => [
                'icon' => 'history',
                'role' => 'super_admin',
                'cta_url' => route('admin.system.index'),
                'cta_label' => __('cms.nav.system'),
                'wiki' => ['en' => 'Updates-and-Undo', 'ms' => 'BM-Kemas-Kini'],
            ],
        ];
    @endphp

    <div id="guide-chapters" style="display:grid;gap:10px;">
        @foreach($chapters as $num => $meta)
            @if($meta['role'] === 'super_admin' && !$isSuperAdmin)
                @continue
            @endif
            <details class="card guide-chapter" id="guide-ch-{{ $num }}">
                <summary class="card-header">
                    <h2 class="card-title">
                        {!! cms_icon($meta['icon'], 17) !!}
                        <span>{{ $num }}. {{ __('cms.guide.ch'.$num.'_short') }}</span>
                    </h2>
                    @if($meta['role'] === 'super_admin')
                        <span class="badge badge-neutral">Super Admin</span>
                    @endif
                </summary>
                <div class="card-body">
                    <div data-guide-text>
                        <h3 class="guide-chapter-title">{{ __('cms.guide.ch'.$num.'_title') }}</h3>
                        <p class="guide-intro">{!! $formatGuide(__('cms.guide.ch'.$num.'_intro')) !!}</p>
                        <ol class="guide-steps">
                            @for($s = 1; $s <= 4; $s++)
                                <li class="guide-step">
                                    <span class="guide-step-num" aria-hidden="true">{{ $s }}</span>
                                    <div class="guide-step-text">{!! $formatGuide(__('cms.guide.ch'.$num.'_s'.$s)) !!}</div>
                                </li>
                            @endfor
                        </ol>
                    </div>
                    <div class="btn-group" style="margin-top:16px;">
                        <a href="{{ $meta['cta_url'] }}" class="btn btn-secondary btn-sm">
                            {{ $meta['cta_label'] }} &rarr;
                        </a>
                        @if($isSuperAdmin)
                            <a href="{{ $wikiUrl.'/'.$meta['wiki'][$wikiLang] }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary btn-sm">
                                {!! cms_icon('book', 14) !!} {{ __('cms.guide.wiki_more') }}
                            </a>
                        @endif
                    </div>
                </div>
            </details>
        @endforeach
    </div>

    <p id="guide-no-match" style="display:none;color:var(--text-muted);text-align:center;padding:24px;">
        {{ __('cms.guide.no_match') }}
    </p>

    <script nonce="{{ cms_csp_nonce() }}">
        (function () {
            const input = document.getElementById('guide-search');
            const chapters = Array.from(document.querySelectorAll('.guide-chapter'));
            const emptyMsg = document.getElementById('guide-no-match');
            let openBefore = null; // the chapters that were open when the search began

            input.addEventListener('input', function () {
                const q = input.value.trim().toLowerCase();
                if (q && !openBefore) openBefore = chapters.filter((chapter) => chapter.open);
                let visible = 0;
                chapters.forEach(function (chapter) {
                    const text = chapter.querySelector('.card-title').textContent + chapter.querySelector('[data-guide-text]').textContent;
                    const match = text.toLowerCase().includes(q);
                    chapter.style.display = match ? '' : 'none';
                    if (openBefore) chapter.open = q ? match : openBefore.includes(chapter);
                    if (match) visible++;
                });
                if (!q) openBefore = null;
                emptyMsg.style.display = visible ? 'none' : '';
            });

            // A link straight to a chapter opens it.
            function openLinked() {
                const chapter = chapters.find((item) => '#' + item.id === location.hash);
                if (!chapter) return;
                chapter.open = true;
                chapter.scrollIntoView();
            }
            window.addEventListener('hashchange', openLinked);
            openLinked();
        })();
    </script>
@endsection
