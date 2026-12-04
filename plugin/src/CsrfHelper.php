<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - GLPI 11 & 12 safe CSRF helper
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class CsrfHelper
{
    /**
     * Generate a CSRF token cleanly across GLPI 11 & 12 without fatal errors.
     */
    public static function getToken(): string
    {
        if (class_exists('\\Session')) {
            if (method_exists('\\Session', 'getNewCSRFToken')) {
                try {
                    $token = @\Session::getNewCSRFToken();
                    if (is_string($token) && $token !== '') {
                        return $token;
                    }
                } catch (\Throwable) {
                    // Fall through to session fallback.
                }
            }
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (empty($_SESSION['_csatpulse_csrf']) || !is_string($_SESSION['_csatpulse_csrf'])) {
                $_SESSION['_csatpulse_csrf'] = bin2hex(random_bytes(32));
            }
            return $_SESSION['_csatpulse_csrf'];
        }

        return '';
    }

    /**
     * Validate a submitted CSRF token cleanly across GLPI 11 & 12.
     *
     * @param array<string, mixed> $post
     */
    public static function validate(array $post): bool
    {
        $submitted = isset($post['_glpi_csrf_token']) && is_string($post['_glpi_csrf_token'])
            ? $post['_glpi_csrf_token']
            : '';

        if ($submitted === '') {
            return false;
        }

        if (class_exists('\\Session')) {
            if (method_exists('\\Session', 'validateCSRF')) {
                try {
                    return (bool) @\Session::validateCSRF($post);
                } catch (\Throwable) {
                    return false;
                }
            }
            if (method_exists('\\Session', 'checkCSRF')) {
                try {
                    @\Session::checkCSRF($post);
                    return true;
                } catch (\Throwable) {
                    return false;
                }
            }
        }

        if (
            session_status() === PHP_SESSION_ACTIVE
            && isset($_SESSION['_csatpulse_csrf'])
            && is_string($_SESSION['_csatpulse_csrf'])
        ) {
            return hash_equals($_SESSION['_csatpulse_csrf'], $submitted);
        }

        return false;
    }
}
