<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EntryType;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class EntryValidationService
{
    public function validateContent(EntryType $entryType, array $content): array
    {
        $rules = $this->buildValidationRules($entryType->field_config);

        $validator = Validator::make($content, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $this->keepImageItemKeys($entryType->field_config, $content, $validator->validated());
    }

    /**
     * validated() keeps only the nested keys that have a rule, so an
     * image_collection item would lose the url/path the upload put on it and
     * keep just the declared metadata (alt, caption). The declared keys were
     * validated above; put each item back whole.
     */
    private function keepImageItemKeys(array $fieldConfig, array $content, array $validated): array
    {
        foreach ($fieldConfig as $field) {
            $name = $field['name'] ?? null;
            if (($field['type'] ?? null) === 'image_collection'
                && $name !== null
                && array_key_exists($name, $validated)
                && is_array($content[$name] ?? null)) {
                $validated[$name] = $content[$name];
            }
        }

        return $validated;
    }

    private function buildValidationRules(array $fieldConfig): array
    {
        $rules = [];

        foreach ($fieldConfig as $field) {
            $fieldRules = [];

            if ($field['required'] ?? false) {
                $fieldRules[] = 'required';
            } else {
                $fieldRules[] = 'nullable';
            }

            match ($field['type']) {
                'text', 'textarea' => $fieldRules[] = 'string',
                'number' => $fieldRules[] = 'numeric',
                'checkbox' => $fieldRules[] = 'boolean',
                // datetime: an ISO 8601 string (e.g. 2026-10-22T23:00:00+02:00),
                // stored verbatim so the original offset survives the round trip.
                'datetime' => $fieldRules[] = 'date',
                'url' => $fieldRules[] = 'url',
                // json: a passthrough array/object (decoded JSON) stored verbatim.
                // Needed for payloads with their own nested shape - e.g. a colour
                // palette [{hex, lab:[L,a,b], share, ...}] - that the field-by-field
                // validators above would flatten to strings.
                'json' => $fieldRules[] = 'array',
                'repeatable' => $this->addRepeatableRules($rules, $field, $fieldRules),
                'image_collection' => $this->addImageCollectionRules($rules, $field, $fieldRules),
                'entry_relation' => $this->addEntryRelationRules($rules, $field, $fieldRules),
                'object' => $this->addObjectRules($rules, $field, $fieldRules),
                default => $fieldRules[] = 'string',
            };

            if (! empty($fieldRules)) {
                $rules[$field['name']] = $fieldRules;
            }
        }

        return $rules;
    }

    private function addRepeatableRules(array &$rules, array $field, array &$fieldRules): void
    {
        $name = $field['name'];
        $fieldRules[] = 'array';

        if (isset($field['min'])) {
            $fieldRules[] = 'min:'.$field['min'];
        }
        if (isset($field['max'])) {
            $fieldRules[] = 'max:'.$field['max'];
        }

        // Add rules for nested fields
        if (isset($field['fields'])) {
            foreach ($field['fields'] as $nestedField) {
                $nestedName = "{$name}.*.{$nestedField['name']}";
                $nestedRules = ($nestedField['required'] ?? false) ? ['required'] : ['nullable'];
                $nestedRules[] = match ($nestedField['type']) {
                    'text', 'textarea', 'image' => 'string',
                    'number' => 'numeric',
                    'checkbox' => 'boolean',
                    default => 'string',
                };
                $rules[$nestedName] = $nestedRules;
            }
        }
    }

    private function addImageCollectionRules(array &$rules, array $field, array &$fieldRules): void
    {
        $name = $field['name'];
        $fieldRules[] = 'array';

        if (isset($field['min'])) {
            $fieldRules[] = 'min:'.$field['min'];
        }
        if (isset($field['max'])) {
            $fieldRules[] = 'max:'.$field['max'];
        }

        // Add rules for image metadata fields
        if (isset($field['fields'])) {
            foreach ($field['fields'] as $nestedField) {
                $nestedName = "{$name}.*.{$nestedField['name']}";
                $nestedRules = ($nestedField['required'] ?? false) ? ['required'] : ['nullable'];
                $nestedRules[] = match ($nestedField['type']) {
                    'text', 'textarea' => 'string',
                    default => 'string',
                };
                $rules[$nestedName] = $nestedRules;
            }
        }
    }

    private function addEntryRelationRules(array &$rules, array $field, array &$fieldRules): void
    {
        $fieldRules[] = 'array';

        if (isset($field['min'])) {
            $fieldRules[] = 'min:'.$field['min'];
        }
        if (isset($field['max'])) {
            $fieldRules[] = 'max:'.$field['max'];
        }

        $name = $field['name'];
        $rules["{$name}.*"] = 'string|exists:entries,id';
    }

    private function addObjectRules(array &$rules, array $field, array &$fieldRules): void
    {
        $fieldRules[] = 'array';

        // Add rules for nested object fields
        if (isset($field['fields'])) {
            $name = $field['name'];
            foreach ($field['fields'] as $nestedField) {
                $nestedName = "{$name}.{$nestedField['name']}";
                $nestedRules = ($nestedField['required'] ?? false) ? ['required'] : ['nullable'];
                $nestedRules[] = match ($nestedField['type']) {
                    'text', 'textarea', 'image' => 'string',
                    'number' => 'numeric',
                    'checkbox' => 'boolean',
                    default => 'string',
                };
                $rules[$nestedName] = $nestedRules;
            }
        }
    }
}
