<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;

/**
 * Same-app redirect target taken from the auth forms' hidden "redirect"
 * input. Only absolute application paths are trusted: a single leading
 * slash, never a protocol-relative "//", a backslash variant ("\/" and
 * "\/" navigate cross-origin in browsers), whitespace or control
 * characters. Anything else returns null and the caller falls back to its
 * own default destination.
 */
final class SafeRedirect
{
    /**
     * The sanitized redirect target, or null when absent or unsafe.
     */
    public static function target(Request $request, string $input = 'redirect'): ?string
    {
        $target = trim((string) $request->input($input));

        if ($target === '' || ! str_starts_with($target, '/')) {
            return null;
        }

        if (str_starts_with($target, '//') || str_starts_with($target, '/\\')) {
            return null;
        }

        if (preg_match('/[\s\x00-\x1F\x7F]/', $target) === 1) {
            return null;
        }

        return $target;
    }
}
