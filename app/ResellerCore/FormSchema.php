<?php

namespace App\ResellerCore;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FormSchema
{
    public const TYPES = [
        'text' => 'Short text', 'textarea' => 'Long text', 'email' => 'Email', 'tel' => 'Phone number',
        'number' => 'Number', 'url' => 'URL', 'select' => 'Dropdown', 'radio' => 'Radio buttons',
        'checkbox' => 'Checkbox', 'multiple' => 'Multiple selection', 'date' => 'Date',
        'section' => 'Section heading', 'help' => 'Help text', 'document' => 'Document Upload',
    ];

    public const DOCUMENT_CATEGORIES = [
        'pan' => 'PAN card', 'masked_aadhaar' => 'Masked Aadhaar card', 'driving_licence' => 'Driving licence',
        'gst_certificate' => 'GST certificate', 'registration' => 'Business registration certificate', 'other' => 'Other',
    ];

    public const DOCUMENT_FORMATS = ['jpeg' => 'JPG / JPEG', 'png' => 'PNG', 'webp' => 'WebP'];

    public const DOCUMENT_VALUES = [
        'full_name', 'pan_number', 'gstin', 'business_name', 'registered_address', 'date_of_birth',
    ];

    public const DOCUMENT_FLAGS = [
        'document_relevance' => 'Document relevance', 'document_quality' => 'Image quality',
        'document_ocr' => 'OCR extraction', 'document_autofill' => 'Automatic form filling',
    ];

    public const CHOICES = ['select', 'radio', 'multiple'];

    public const DECORATION = ['section', 'help'];

    public const LENGTH = ['text', 'textarea', 'email', 'tel', 'url'];

    public const BUSINESS_NAME = '21f28a14-559e-49c3-a844-51d079b7b021';

    public static function defaults(): array
    {
        $fields = [
            ['Business name', 'text', true], ['Business email', 'email', true],
            ['Contact number', 'tel', true], ['Website URL', 'url', false],
            ['Hosting experience', 'textarea', true], ['Expected business requirements', 'textarea', true],
            ['Reason for becoming a reseller', 'textarea', true],
        ];

        return array_map(static fn (array $field, int $index) => [
            'id' => $index === 0 ? self::BUSINESS_NAME : (string) Str::uuid(),
            'label' => $field[0], 'type' => $field[1], 'required' => $field[2], 'enabled' => true,
            'max_length' => $field[1] === 'textarea' ? 2000 : 255,
        ], $fields, array_keys($fields));
    }

    public static function normalize(array $fields, array $previous): array
    {
        $maxLength = config('reseller.max_answer_length');
        $validated = Validator::make(['fields' => $fields], [
            'fields' => ['present', 'array', 'max:' . config('reseller.max_fields')],
            'fields.*' => ['array:id,label,type,placeholder,help,required,enabled,min_length,max_length,min_value,max_value,options,document_category,document_other,document_formats,document_max_mb,document_relevance,document_quality,document_ocr,document_autofill,document_mapping'],
            'fields.*.id' => ['nullable', 'uuid'],
            'fields.*.label' => ['required', 'string', 'max:160'],
            'fields.*.type' => ['required', Rule::in(array_keys(self::TYPES))],
            'fields.*.placeholder' => ['nullable', 'string', 'max:160'],
            'fields.*.help' => ['nullable', 'string', 'max:1000'],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.enabled' => ['required', 'boolean'],
            'fields.*.min_length' => ['nullable', 'integer', 'min:0', 'max:' . $maxLength],
            'fields.*.max_length' => ['nullable', 'integer', 'min:1', 'max:' . $maxLength],
            'fields.*.min_value' => ['nullable', 'numeric', 'between:-1000000000,1000000000'],
            'fields.*.max_value' => ['nullable', 'numeric', 'between:-1000000000,1000000000'],
            'fields.*.options' => ['nullable', 'string', 'max:5000'],
            'fields.*.document_category' => ['nullable', Rule::in(array_keys(self::DOCUMENT_CATEGORIES))],
            'fields.*.document_other' => ['nullable', 'string', 'max:120'],
            'fields.*.document_formats' => ['nullable', 'array', 'list', 'max:3'],
            'fields.*.document_formats.*' => ['string', 'distinct:strict', Rule::in(array_keys(self::DOCUMENT_FORMATS))],
            'fields.*.document_max_mb' => ['nullable', 'integer', 'between:1,5'],
            'fields.*.document_relevance' => ['nullable', 'boolean'],
            'fields.*.document_quality' => ['nullable', 'boolean'],
            'fields.*.document_ocr' => ['nullable', 'boolean'],
            'fields.*.document_autofill' => ['nullable', 'boolean'],
            'fields.*.document_mapping' => ['nullable', 'string', 'max:700'],
        ])->validate()['fields'];

        $known = array_column($previous, 'id');
        $used = [];
        $result = [];
        foreach ($validated as $field) {
            $id = $field['id'] ?? null;
            if (!$id || !in_array($id, $known, true) || isset($used[$id])) {
                $id = (string) Str::uuid();
            }
            $used[$id] = true;
            $field['id'] = $id;
            $field['options'] = array_values(array_filter(array_map('trim', preg_split('/\R/u', $field['options'] ?? '') ?: []), fn ($option) => $option !== ''));
            if (in_array($field['type'], self::CHOICES, true)) {
                Validator::make(['options' => $field['options']], [
                    'options' => ['required', 'array', 'max:' . config('reseller.max_options')],
                    'options.*' => ['string', 'distinct:strict', 'max:160'],
                ])->validate();
            } else {
                $field['options'] = [];
            }
            foreach (['length', 'value'] as $bound) {
                if (isset($field['min_' . $bound], $field['max_' . $bound]) && $field['min_' . $bound] > $field['max_' . $bound]) {
                    throw ValidationException::withMessages(['data.fields' => 'A field minimum cannot exceed its maximum.']);
                }
            }
            if ($field['type'] === 'document') {
                if (empty($field['document_category']) || empty($field['document_formats']) || empty($field['document_max_mb'])
                    || ($field['document_category'] === 'other' && !trim($field['document_other'] ?? ''))) {
                    throw ValidationException::withMessages(['data.fields' => 'Each document field requires a category, formats, and a maximum size.']);
                }
            } else {
                $field = array_filter($field, fn ($key) => !str_starts_with($key, 'document_'), ARRAY_FILTER_USE_KEY);
            }
            $result[] = $field;
        }

        $targets = array_column(array_filter($result, fn ($field) => $field['enabled']
            && in_array($field['type'], ['text', 'textarea', 'date'], true)), 'type', 'id');
        foreach ($result as &$field) {
            if ($field['type'] !== 'document') {
                continue;
            }

            $mapping = [];
            foreach (preg_split('/\R/u', trim($field['document_mapping'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $line) {
                [$value, $target] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
                if (!in_array($value, self::DOCUMENT_VALUES, true) || isset($mapping[$value])
                    || !isset($targets[$target]) || in_array($target, $mapping, true)
                    || ($targets[$target] === 'date' && $value !== 'date_of_birth')
                    || ($field['document_category'] === 'masked_aadhaar' && in_array($value, ['pan_number', 'gstin'], true))) {
                    throw ValidationException::withMessages(['data.fields' => 'Each extraction mapping must name a supported value and target a unique compatible field ID.']);
                }
                $mapping[$value] = $target;
            }
            $field['document_mapping'] = $mapping;
        }

        return $result;
    }

    public static function requiresDocumentProcessing(array $fields): bool
    {
        foreach ($fields as $field) {
            if ($field['enabled'] && $field['type'] === 'document') {
                return true;
            }
        }

        return false;
    }

    public static function draftAnswers(array $fields, array $answers): array
    {
        $allowed = array_column(array_filter($fields, fn ($field) => $field['enabled']
            && !in_array($field['type'], [...self::DECORATION, 'document'], true)), 'id');
        $draft = [];
        foreach (array_intersect_key($answers, array_flip($allowed)) as $key => $value) {
            if (is_scalar($value) && strlen((string) $value) <= config('reseller.max_answer_length')) {
                $draft[$key] = $value;
            } elseif (is_array($value) && array_is_list($value) && count($value) <= config('reseller.max_options')
                && !array_filter($value, fn ($option) => !is_string($option) || strlen($option) > 160)) {
                $draft[$key] = $value;
            }
        }

        return $draft;
    }

    public static function answers(array $fields, array $answers): array
    {
        $rules = ['answers' => ['array']];
        $labels = [];
        $ids = [];
        foreach ($fields as $field) {
            $type = $field['type'];
            if (!$field['enabled'] || in_array($type, [...self::DECORATION, 'document'], true)) {
                continue;
            }
            $key = 'answers.' . $field['id'];
            $ids[] = $field['id'];
            $labels[$key] = $field['label'];
            $rules[$key] = [$field['required'] ? 'required' : 'nullable'];
            $rules[$key] = array_merge($rules[$key], match ($type) {
                'email' => ['string', 'email:rfc'],
                'tel' => ['string', 'regex:/^\+?[0-9(). \-]{5,32}$/D'],
                'url' => ['string', 'url:http,https'],
                'number' => ['numeric', 'min:' . ($field['min_value'] ?? -1000000000), 'max:' . ($field['max_value'] ?? 1000000000)],
                'select', 'radio' => ['string', Rule::in($field['options'])],
                'checkbox' => [$field['required'] ? 'accepted' : 'boolean'],
                'multiple' => ['array', 'list', 'max:' . config('reseller.max_options')],
                'date' => ['date_format:Y-m-d'],
                'text', 'textarea' => ['string'],
            });
            if (in_array($type, self::LENGTH, true)) {
                $rules[$key][] = 'max:' . ($field['max_length'] ?? config('reseller.max_answer_length'));
                if (isset($field['min_length'])) {
                    $rules[$key][] = 'min:' . $field['min_length'];
                }
            }
            if ($type === 'multiple') {
                $rules[$key . '.*'] = ['required', 'string', 'distinct:strict', Rule::in($field['options'])];
            }
        }
        if (array_diff(array_keys($answers), $ids)) {
            throw ValidationException::withMessages(['answers' => 'The application includes an unknown field. Reload the form.']);
        }

        return Validator::make(['answers' => $answers], $rules, [], $labels)->validate()['answers'];
    }
}
