@extends('admin.layouts.app')

@section('title', $addon['name'].' — '.__('cms.studio.configure'))

@section('content')
    <div class="page-header">
        <div>
            <h1 class="page-title">{{ $addon['name'] }}</h1>
            <p class="page-subtitle">{{ $addon['description'] }}</p>
        </div>
        <a href="{{ route('admin.addons.index') }}" class="btn btn-secondary">&larr; {{ __('cms.common.back') }}</a>
    </div>

    <form method="POST" action="{{ route('admin.addons.settings.update', $addon['slug']) }}" data-save-bar>
        @csrf
        @method('PUT')

        <div class="card" style="max-width:920px;">
            <div class="card-header">
                <h2 class="card-title">{{ __('cms.studio.configure') }}</h2>
                <span class="badge {{ $addon['is_enabled'] ? 'badge-success' : 'badge-neutral' }}">
                    {{ $addon['is_enabled'] ? __('cms.status.active') : __('cms.status.inactive') }}
                </span>
            </div>
            <div class="card-body">
                @php
                    $currentSlot = (string) ($addon['slots'][0] ?? 'shortcode');
                @endphp
                <div class="form-group" style="padding:14px 16px;background:var(--surface-subtle);border:1px solid var(--border);border-radius:10px;margin-bottom:20px;">
                    <label class="form-label" for="addon-placement-slot">{!! cms_icon('layout', 15) !!} {{ __('cms.studio.placement_label') }}</label>
                    @if(auth()->user()->isSuperAdmin())
                        <select id="addon-placement-slot" name="addon_slot" class="form-select">
                            @foreach($slotOptions as $slotKey => $slotLabel)
                                <option value="{{ $slotKey }}" {{ old('addon_slot', $currentSlot) === $slotKey ? 'selected' : '' }}>{{ $slotLabel }}</option>
                            @endforeach
                        </select>
                        <span class="form-help">{{ __('cms.studio.placement_help', ['slug' => $addon['slug']]) }}</span>
                    @else
                        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:4px;">
                            @foreach($addon['slots'] as $slotKey)
                                <span class="badge badge-neutral">{{ $slotOptions[$slotKey] ?? $slotKey }}</span>
                            @endforeach
                        </div>
                        <span class="form-help">
                            @if(in_array('shortcode', $addon['slots'], true))
                                {{ __('cms.studio.placement_shortcode_hint', ['slug' => $addon['slug']]) }}
                            @else
                                {{ __('cms.studio.placement_readonly_help') }}
                            @endif
                        </span>
                    @endif
                </div>

                @foreach($addon['settings_schema'] as $key => $def)
                    @php
                        $type = $def['type'] ?? 'text';
                        $val = old('config.'.$key, $addon['config'][$key] ?? ($def['default'] ?? ''));
                    @endphp
                    <div class="form-group">
                        <label class="form-label" for="cfg-{{ $key }}">{{ $def['label'] ?? $key }}</label>

                        @if($type === 'textarea' || $type === 'repeater')
                            <textarea id="cfg-{{ $key }}" name="config[{{ $key }}]" class="form-textarea" rows="{{ $type === 'repeater' ? 6 : 4 }}">{{ $val }}</textarea>
                        @elseif($type === 'color')
                            <div style="display:flex;align-items:center;gap:12px;">
                                <input id="cfg-{{ $key }}" type="color" name="config[{{ $key }}]" value="{{ $val }}" style="width:62px;height:46px;padding:3px;border:1.5px solid var(--border);border-radius:8px;background:#fff;">
                                <span class="badge badge-neutral" style="font-family:monospace;">{{ $val }}</span>
                            </div>
                        @elseif($type === 'toggle')
                            <label class="form-check">
                                <input type="checkbox" name="config[{{ $key }}]" value="1" {{ !empty($val) ? 'checked' : '' }}>
                                <span>{{ $def['label'] ?? $key }}</span>
                            </label>
                        @else
                            <input id="cfg-{{ $key }}" type="text" name="config[{{ $key }}]" value="{{ $val }}" class="form-control">
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        @if(!empty($addon['form_schema']['fields']))
            <div class="card" style="max-width:920px;">
                <div class="card-header">
                    <h2 class="card-title">{!! cms_icon('sliders', 16) !!} {{ __('cms.forms.builder_title') }}</h2>
                    <div class="btn-group">
                        <button type="button" id="add-form-field-btn" class="btn btn-secondary btn-sm">
                            + {{ __('cms.forms.add_field') }}
                        </button>
                    </div>
                </div>
                <div class="card-body">
                    <input type="hidden" name="form_fields_present" value="1">
                    <p style="margin-top:0;margin-bottom:14px;color:var(--text-muted);font-size:0.93rem;">
                        {{ __('cms.forms.builder_desc') }}
                    </p>

                    <div id="custom-form-fields-list" style="display:grid;gap:12px;">
                        @php $fieldIdx = 0; @endphp
                        @foreach(($formFields ?? []) as $fKey => $fDef)
                            @php
                                $fType = (string) ($fDef['type'] ?? 'text');
                                $fOpts = is_array($fDef['options'] ?? null) ? implode(', ', array_values($fDef['options'])) : '';
                            @endphp
                            <div class="ff-row" data-ff-row style="border:1px solid var(--border);border-radius:10px;padding:12px;background:var(--surface-subtle);">
                                <input type="hidden" name="ff_key[{{ $fieldIdx }}]" value="{{ $fKey }}">
                                <div class="form-grid" style="gap:10px;margin-bottom:10px;">
                                    <div>
                                        <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_label') }}</label>
                                        <input type="text" name="ff_label[{{ $fieldIdx }}]" value="{{ $fDef['label'] ?? $fKey }}" class="form-control" style="padding:8px 10px;font-size:14px;" required>
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_type') }}</label>
                                        <select name="ff_type[{{ $fieldIdx }}]" class="form-select" data-ff-type style="padding:8px 10px;font-size:14px;">
                                            <option value="text" {{ $fType === 'text' ? 'selected' : '' }}>{{ __('cms.forms.type_text') }}</option>
                                            <option value="email" {{ $fType === 'email' ? 'selected' : '' }}>{{ __('cms.forms.type_email') }}</option>
                                            <option value="tel" {{ $fType === 'tel' ? 'selected' : '' }}>{{ __('cms.forms.type_tel') }}</option>
                                            <option value="number" {{ $fType === 'number' ? 'selected' : '' }}>{{ __('cms.forms.type_number') }}</option>
                                            <option value="textarea" {{ $fType === 'textarea' ? 'selected' : '' }}>{{ __('cms.forms.type_textarea') }}</option>
                                            <option value="select" {{ $fType === 'select' ? 'selected' : '' }}>{{ __('cms.forms.type_select') }}</option>
                                            <option value="checkbox" {{ $fType === 'checkbox' ? 'selected' : '' }}>{{ __('cms.forms.type_checkbox') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_placeholder') }}</label>
                                        <input type="text" name="ff_placeholder[{{ $fieldIdx }}]" value="{{ $fDef['placeholder'] ?? '' }}" class="form-control" style="padding:8px 10px;font-size:14px;" placeholder="{{ __('cms.forms.placeholder_hint') }}">
                                    </div>
                                    <div data-ff-options-wrap {{ $fType === 'select' ? '' : 'hidden' }}>
                                        <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_options') }}</label>
                                        <input type="text" name="ff_options[{{ $fieldIdx }}]" value="{{ $fOpts }}" class="form-control" style="padding:8px 10px;font-size:14px;" placeholder="{{ __('cms.forms.options_placeholder') }}">
                                    </div>
                                </div>
                                <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
                                    <label class="form-check" style="margin:0;font-size:13.5px;">
                                        <input type="checkbox" name="ff_required[{{ $fieldIdx }}]" value="1" {{ !empty($fDef['required']) ? 'checked' : '' }}>
                                        <span>{{ __('cms.forms.field_required') }}</span>
                                    </label>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-secondary btn-sm" data-ff-up title="{{ __('cms.common.move_up') }}">&uarr;</button>
                                        <button type="button" class="btn btn-secondary btn-sm" data-ff-down title="{{ __('cms.common.move_down') }}">&darr;</button>
                                        <button type="button" class="btn btn-danger-outline btn-sm" data-ff-remove>{{ __('cms.common.delete') }}</button>
                                    </div>
                                </div>
                            </div>
                            @php $fieldIdx++; @endphp
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;max-width:920px;">
            <button type="submit" class="btn btn-primary">{{ __('cms.common.save') }}</button>
            @if(!empty($hasCustomFormFields))
                <button type="submit" name="reset_form_fields" value="1" class="btn btn-danger-outline" data-confirm="{{ __('cms.forms.confirm_reset_fields') }}">
                    {{ __('cms.forms.reset_fields_btn') }}
                </button>
            @endif
        </div>
    </form>

    @if(!empty($addon['form_schema']['fields']))
        <script nonce="{{ cms_csp_nonce() }}">
        (function () {
            const list = document.getElementById('custom-form-fields-list');
            const addBtn = document.getElementById('add-form-field-btn');
            if (!list || !addBtn) return;

            let nextIdx = list.querySelectorAll('[data-ff-row]').length;

            const bindRow = (row) => {
                const typeSel = row.querySelector('[data-ff-type]');
                const optsWrap = row.querySelector('[data-ff-options-wrap]');
                if (typeSel && optsWrap) {
                    typeSel.addEventListener('change', () => {
                        optsWrap.hidden = typeSel.value !== 'select';
                    });
                }
                const upBtn = row.querySelector('[data-ff-up]');
                if (upBtn) {
                    upBtn.addEventListener('click', () => {
                        const prev = row.previousElementSibling;
                        if (prev) list.insertBefore(row, prev);
                    });
                }
                const downBtn = row.querySelector('[data-ff-down]');
                if (downBtn) {
                    downBtn.addEventListener('click', () => {
                        const next = row.nextElementSibling;
                        if (next) list.insertBefore(next, row);
                    });
                }
                const rmBtn = row.querySelector('[data-ff-remove]');
                if (rmBtn) {
                    rmBtn.addEventListener('click', () => {
                        if (list.querySelectorAll('[data-ff-row]').length <= 1) return;
                        row.remove();
                    });
                }
            };

            list.querySelectorAll('[data-ff-row]').forEach(bindRow);

            addBtn.addEventListener('click', () => {
                const idx = nextIdx++;
                const row = document.createElement('div');
                row.className = 'ff-row';
                row.setAttribute('data-ff-row', '');
                row.style.cssText = 'border:1px solid var(--border);border-radius:10px;padding:12px;background:var(--surface-subtle);';
                row.innerHTML = `
                    <input type="hidden" name="ff_key[${idx}]" value="">
                    <div class="form-grid" style="gap:10px;margin-bottom:10px;">
                        <div>
                            <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_label') }}</label>
                            <input type="text" name="ff_label[${idx}]" value="" class="form-control" style="padding:8px 10px;font-size:14px;" placeholder="{{ __('cms.common.eg', ['example' => __('cms.forms.label_example')]) }}" required>
                        </div>
                        <div>
                            <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_type') }}</label>
                            <select name="ff_type[${idx}]" class="form-select" data-ff-type style="padding:8px 10px;font-size:14px;">
                                <option value="text">{{ __('cms.forms.type_text') }}</option>
                                <option value="email">{{ __('cms.forms.type_email') }}</option>
                                <option value="tel">{{ __('cms.forms.type_tel') }}</option>
                                <option value="number">{{ __('cms.forms.type_number') }}</option>
                                <option value="textarea">{{ __('cms.forms.type_textarea') }}</option>
                                <option value="select">{{ __('cms.forms.type_select') }}</option>
                                <option value="checkbox">{{ __('cms.forms.type_checkbox') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_placeholder') }}</label>
                            <input type="text" name="ff_placeholder[${idx}]" value="" class="form-control" style="padding:8px 10px;font-size:14px;" placeholder="{{ __('cms.forms.placeholder_hint') }}">
                        </div>
                        <div data-ff-options-wrap hidden>
                            <label class="form-label" style="font-size:12.5px;margin-bottom:4px;">{{ __('cms.forms.field_options') }}</label>
                            <input type="text" name="ff_options[${idx}]" value="" class="form-control" style="padding:8px 10px;font-size:14px;" placeholder="{{ __('cms.forms.options_placeholder') }}">
                        </div>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;">
                        <label class="form-check" style="margin:0;font-size:13.5px;">
                            <input type="checkbox" name="ff_required[${idx}]" value="1">
                            <span>{{ __('cms.forms.field_required') }}</span>
                        </label>
                        <div class="btn-group">
                            <button type="button" class="btn btn-secondary btn-sm" data-ff-up title="{{ __('cms.common.move_up') }}">&uarr;</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-ff-down title="{{ __('cms.common.move_down') }}">&darr;</button>
                            <button type="button" class="btn btn-danger-outline btn-sm" data-ff-remove>{{ __('cms.common.delete') }}</button>
                        </div>
                    </div>
                `;
                bindRow(row);
                list.appendChild(row);
            });
        })();
        </script>
    @endif
@endsection
