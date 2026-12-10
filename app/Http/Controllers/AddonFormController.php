<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Support\AddonManager;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Handles submissions from ANY Declarative Zero-PHP Form Add-on.
 * Add-on authors only declare field rules in addon.json — CMS Core enforces
 * CSRF, honeypot anti-spam, rate limiting, validation, and SQLite persistence.
 */
class AddonFormController extends Controller
{
    public function submit(Request $request, string $slug): RedirectResponse
    {
        $addon = AddonManager::find($slug);
        if (! $addon || ! $addon['is_enabled'] || empty($addon['form_schema']['fields'])) {
            abort(404);
        }

        $anchor = '#addon-form-'.$slug;
        $successMessage = (string) ($addon['config']['success_message'] ?? __('cms.forms.submitted_success'));

        // Honeypot anti-spam check: silently accept without saving if bot filled hidden field
        if (trim((string) $request->input('_hp_website', '')) !== '') {
            return redirect()
                ->to(url()->previous().$anchor)
                ->with('addon_form_success_'.$slug, $successMessage);
        }

        $fieldsSchema = $addon['form_schema']['fields'];
        $rules = [];
        $attributes = [];

        foreach ($fieldsSchema as $fieldName => $def) {
            $fieldRules = [];
            $fieldRules[] = ! empty($def['required']) ? 'required' : 'nullable';

            $type = (string) ($def['type'] ?? 'text');
            if ($type === 'email') {
                $fieldRules[] = 'email';
            } elseif ($type === 'number') {
                $fieldRules[] = 'numeric';
            } else {
                $fieldRules[] = 'string';
            }

            $max = (int) ($def['max'] ?? ($type === 'textarea' ? 3000 : 255));
            $fieldRules[] = 'max:'.max(1, min($max, 5000));

            if ($type === 'select' && is_array($def['options'] ?? null)) {
                $fieldRules[] = 'in:'.implode(',', array_map('strval', array_keys($def['options'])));
            }

            $rules[$fieldName] = $fieldRules;
            $attributes[$fieldName] = (string) ($def['label'] ?? $fieldName);
        }

        $validator = Validator::make($request->all(), $rules, [], $attributes);

        if ($validator->fails()) {
            return redirect()
                ->to(url()->previous().$anchor)
                ->withInput()
                ->withErrors($validator, 'addon_form_'.$slug);
        }

        $cleanData = [];
        foreach ($validator->validated() as $key => $val) {
            $label = (string) ($fieldsSchema[$key]['label'] ?? $key);
            $cleanData[$label] = HtmlSanitizer::sanitizePlainText((string) $val);
        }

        $submission = FormSubmission::create([
            'addon_slug' => $slug,
            'form_title' => $addon['name'],
            'data' => $cleanData,
            'page_url' => (string) $request->headers->get('referer', ''),
            'is_read' => false,
        ]);

        \App\Support\NotificationService::notifyFormSubmission($submission);

        return redirect()
            ->to(url()->previous().$anchor)
            ->with('addon_form_success_'.$slug, $successMessage);
    }
}
