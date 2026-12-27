@extends('admin.layouts.app')

@php
    $guidePageTitle = $isSuperAdmin
        ? __('cms.guide.title')
        : \App\Support\Cms::clientBrandName().' — '.__('cms.guide.client_title_suffix');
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
            <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary btn-sm">
                &larr; {{ __('cms.nav.dashboard') }}
            </a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;">
                <input
                    type="search"
                    id="guide-search"
                    class="form-control"
                    style="max-width:420px;"
                    placeholder="{{ __('cms.guide.search_placeholder') }}"
                >
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    @for($i = 1; $i <= 10; $i++)
                        @if($i >= 7 && !$isSuperAdmin)
                            @continue
                        @endif
                        <a href="#guide-ch-{{ $i }}" class="btn btn-secondary btn-sm" style="font-size:12px;padding:5px 10px;">
                            {{ $i }}. {{ __('cms.guide.ch'.$i.'_short') }}
                        </a>
                    @endfor
                </div>
            </div>
        </div>
    </div>

    @php
        $chapters = [
            1 => [
                'icon' => 'edit',
                'role' => 'all',
                'cta_url' => route('admin.builder.home'),
                'cta_label' => __('cms.builder.open_builder_btn'),
            ],
            2 => [
                'icon' => 'file',
                'role' => 'all',
                'cta_url' => route('admin.pages.index'),
                'cta_label' => __('cms.nav.pages'),
            ],
            3 => [
                'icon' => 'news',
                'role' => 'all',
                'cta_url' => route('admin.posts.index'),
                'cta_label' => $blogLabel,
            ],
            4 => [
                'icon' => 'bag',
                'role' => 'all',
                'cta_url' => route('admin.products.index'),
                'cta_label' => __('cms.nav.products'),
            ],
            5 => [
                'icon' => 'image',
                'role' => 'all',
                'cta_url' => route('admin.gallery.index'),
                'cta_label' => __('cms.nav.gallery'),
            ],
            6 => [
                'icon' => 'palette',
                'role' => 'all',
                'cta_url' => route('admin.design.customize'),
                'cta_label' => __('cms.nav.design'),
            ],
            7 => [
                'icon' => 'sparkles',
                'role' => 'super_admin',
                'cta_url' => route('admin.ai-themes.index'),
                'cta_label' => __('cms.nav.ai_studio'),
            ],
            8 => [
                'icon' => 'mail',
                'role' => 'super_admin',
                'cta_url' => route('admin.settings.edit').'#notifications-section',
                'cta_label' => __('cms.notifications.section_title'),
            ],
            9 => [
                'icon' => 'shield',
                'role' => 'super_admin',
                'cta_url' => route('admin.profile.edit'),
                'cta_label' => __('cms.nav.profile'),
            ],
            10 => [
                'icon' => 'server',
                'role' => 'super_admin',
                'cta_url' => route('admin.system.index'),
                'cta_label' => __('cms.nav.system'),
                'steps' => 5,
            ],
        ];
    @endphp

    <div id="guide-chapters" style="display:grid;gap:18px;">
        @foreach($chapters as $num => $meta)
            @if($meta['role'] === 'super_admin' && !$isSuperAdmin)
                @continue
            @endif
            <section class="card guide-chapter" id="guide-ch-{{ $num }}" data-guide-card>
                <div class="card-header">
                    <h2 class="card-title">
                        {!! cms_icon($meta['icon'], 17) !!}
                        <span>{{ $num }}. {{ __('cms.guide.ch'.$num.'_title') }}</span>
                    </h2>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        @if($meta['role'] === 'super_admin')
                            <span class="badge badge-neutral">Super Admin</span>
                        @endif
                        <a href="{{ $meta['cta_url'] }}" class="btn btn-secondary btn-sm">
                            {{ $meta['cta_label'] }} &rarr;
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="guide-intro">{!! $formatGuide(__('cms.guide.ch'.$num.'_intro')) !!}</p>
                    <ol class="guide-steps">
                        @for($s = 1; $s <= ($meta['steps'] ?? 4); $s++)
                            <li class="guide-step">
                                <span class="guide-step-num" aria-hidden="true">{{ $s }}</span>
                                <div class="guide-step-text">{!! $formatGuide(__('cms.guide.ch'.$num.'_s'.$s)) !!}</div>
                            </li>
                        @endfor
                    </ol>
                </div>
            </section>
        @endforeach
    </div>

    <p id="guide-no-match" style="display:none;color:var(--text-muted);text-align:center;padding:24px;">
        {{ __('cms.guide.no_match') }}
    </p>

    <script nonce="{{ cms_csp_nonce() }}">
        (function () {
            const input = document.getElementById('guide-search');
            const cards = document.querySelectorAll('[data-guide-card]');
            const emptyMsg = document.getElementById('guide-no-match');
            if (!input) return;

            input.addEventListener('input', function () {
                const q = input.value.trim().toLowerCase();
                let visible = 0;
                cards.forEach(function (card) {
                    const match = q === '' || card.textContent.toLowerCase().includes(q);
                    card.style.display = match ? '' : 'none';
                    if (match) visible++;
                });
                if (emptyMsg) emptyMsg.style.display = visible === 0 ? '' : 'none';
            });
        })();
    </script>
@endsection
