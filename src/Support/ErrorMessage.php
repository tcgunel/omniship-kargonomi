<?php

declare(strict_types=1);

namespace Omniship\Kargonomi\Support;

/**
 * Kargonomi is a Laravel app: validation failures are 422
 * `{message, errors: {field: [msg, ...]}}`, other failures `{message}`.
 * Laravel's `message` on a 422 is "first error (and N more errors)" in
 * English; the first field message is the clearer one to show a merchant.
 */
final class ErrorMessage
{
    public static function extract(mixed $body): string
    {
        if (!is_array($body)) {
            return '';
        }

        $errors = $body['errors'] ?? null;

        if (is_array($errors)) {
            foreach ($errors as $messages) {
                if (is_string($messages) && trim($messages) !== '') {
                    return trim($messages);
                }

                if (is_array($messages)) {
                    foreach ($messages as $message) {
                        if (is_string($message) && trim($message) !== '') {
                            return trim($message);
                        }
                    }
                }
            }
        }

        foreach (['message', 'error'] as $key) {
            $value = $body[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }
}
