@if(\App\Support\Cms::canInlineEdit())
    @php
        $builderUrl = ! empty($builderPageId)
            ? route('admin.builder.edit', $builderPageId)
            : route('admin.builder.home');
    @endphp
    <div data-cms-builder-bar style="position:fixed;left:18px;bottom:18px;z-index:9990;display:flex;gap:8px;flex-wrap:wrap;font-family:system-ui,-apple-system,sans-serif;">
        <a href="{{ $builderUrl }}" style="display:inline-flex;align-items:center;gap:6px;background:#0f172a;color:#fff;padding:10px 16px;border-radius:999px;font-weight:700;font-size:13px;text-decoration:none;box-shadow:0 10px 25px rgba(15,23,42,0.3);">{!! cms_icon('edit', 14) !!} {{ __('cms.builder.open_builder_btn') }}</a>
        <a href="{{ route('admin.dashboard') }}" style="display:inline-flex;align-items:center;background:#fff;color:#0f172a;border:1px solid #cbd5e1;padding:10px 14px;border-radius:999px;font-weight:700;font-size:13px;text-decoration:none;box-shadow:0 6px 18px rgba(15,23,42,0.12);">{{ __('cms.inline.admin_panel') }}</a>
    </div>
@endif
