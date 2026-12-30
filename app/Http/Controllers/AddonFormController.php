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
        $trap = $request->input('_hp_website', '');
        if (is_array($trap) || trim((string) $trap) !== '') {
            return redirect()
                ->to(url()->previous().$anchor)
                ->with('addon_form_success_'.$slug, $successMessage);
        }

        $fieldsSchema = AddonManager::resolveFormFields($addon);
        if ($fieldsSchema === []) {
            abort(404);
        }

        $rules = [];
        $attributes = [];

        foreach ($fieldsSchema as $fieldName => $def) {
            $type = (string) ($def['type'] ?? 'text');
            if ($type === 'checkbox') {
                $rules[$fieldName] = ! empty($def['required']) ? ['accepted'] : ['nullable'];
                $attributes[$fieldName] = (string) ($def['label'] ?? $fieldName);
                continue;
            }

            $fieldRules = [];
            $fieldRules[] = ! empty($def['required']) ? 'required' : 'nullable';

            if ($type === 'number') {
                // For numbers Laravel's max: caps the value, not the length, so a budget of 1000 must not hit "max:255".
                $fieldRules[] = 'numeric';
                $fieldRules[] = 'between:-1000000000000,1000000000000';
            } else {
                $fieldRules[] = $type === 'email' ? 'email' : 'string';
                $max = (int) ($def['max'] ?? ($type === 'textarea' ? 3000 : 255));
                $fieldRules[] = 'max:'.max(1, min($max, 5000));
            }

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
                // Only this form's own fields: anything else sent along must not end up in the session.
                ->withInput(array_filter($request->only(array_keys($fieldsSchema)), is_scalar(...)))
                ->withErrors($validator, 'addon_form_'.$slug);
        }

        $validated = $validator->validated();
        $cleanData = [];
        foreach ($fieldsSchema as $key => $def) {
            // Two fields with the same label must not overwrite each other: the second becomes "Label (2)".
            $baseLabel = (string) ($def['label'] ?? $key);
            $label = $baseLabel;
            for ($n = 2; array_key_exists($label, $cleanData); $n++) {
                $label = $baseLabel.' ('.$n.')';
            }
            if (($def['type'] ?? 'text') === 'checkbox') {
                $cleanData[$label] = ! empty($validated[$key]) ? 'Yes' : 'No';
            } else {
                $cleanData[$label] = HtmlSanitizer::visitorText((string) ($validated[$key] ?? ''));
            }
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
            ->with('addon_form_success_'.$slug, $successMessage)
            ->with('cms_form_success', $successMessage);
    }
}
