<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use InvalidArgumentException;

final class Validator
{
    public function __construct(
        private readonly array $config
    ) {
    }

    public function validate(array $input): array
    {
        $fields = [];
        $errors = [];

        foreach ($this->config['fields'] as $name => $rules) {

            $label = $rules['label'] ?? $name;
            $type = $rules['type'] ?? 'text';
            $required = $rules['required'] ?? false;
            $maxLength = $rules['max_length'] ?? 255;

            $value = $input[$name] ?? '';

            // Reject arrays and unexpected input types
            if (!is_string($value)) {
                $errors[$name] = "$label contains invalid data.";
                continue;
            }

            // Reject invalid UTF-8
            if (!mb_check_encoding($value, 'UTF-8')) {
                $errors[$name] = "$label contains invalid characters.";
                continue;
            }

            $value = trim($value);

            // Required fields
            if ($value === '') {

                if ($required) {
                    $errors[$name] = "$label is required.";
                } else {
                    $fields[$name] = '';
                }

                continue;
            }

            // Maximum length
            if (mb_strlen($value, 'UTF-8') > $maxLength) {
                $errors[$name] =
                    "$label must not exceed $maxLength characters.";
                continue;
            }

            // Reject unexpected control characters
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                $errors[$name] = "$label contains invalid characters.";
                continue;
            }

            // Single-line fields must not contain line breaks
            if (
                $type !== 'textarea'
                && preg_match('/[\r\n]/', $value)
            ) {
                $errors[$name] = "$label must be a single line.";
                continue;
            }

            // Field-specific validation
            switch ($type) {

                case 'email':

                    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $errors[$name] =
                            'Please enter a valid email address.';
                        continue 2;
                    }

                    break;

                case 'tel':

                    if (!preg_match('/^[0-9+().\s\-]+$/u', $value)) {
                        $errors[$name] =
                            "$label contains invalid characters.";
                        continue 2;
                    }

                    break;

                case 'text':
                case 'textarea':

                    break;

                default:

                    throw new InvalidArgumentException(
                        "Unsupported field type: $type"
                    );
            }

            $fields[$name] = $value;
        }

        return [
            'valid'  => $errors === [],
            'fields' => $fields,
            'errors' => $errors,
        ];
    }
}