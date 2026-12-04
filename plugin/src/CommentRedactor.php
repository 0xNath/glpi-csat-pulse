<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - PII and secret redactor for free-text comments
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class CommentRedactor
{
    public const MAX_COMMENT_LENGTH = 2000;

    /** @var callable|null Optional external redactor (e.g. glpi-documentaliste SecretGuard) */
    private $externalRedactor;

    public function __construct(?callable $externalRedactor = null)
    {
        $this->externalRedactor = $externalRedactor;
    }

    /**
     * Scrub accidental secrets and PII from free-text comments before storage
     * or forwarding to AI / notifications. Fail-open if external SecretGuard throws.
     *
     * @return array{text: string, redacted_count: int, used_secret_guard: bool}
     */
    public function scrub(string $comment): array
    {
        $text = trim($comment);
        if ($text === '') {
            return [
                'text'              => '',
                'redacted_count'    => 0,
                'used_secret_guard' => false,
            ];
        }

        if (mb_strlen($text, 'UTF-8') > self::MAX_COMMENT_LENGTH) {
            $text = mb_substr($text, 0, self::MAX_COMMENT_LENGTH, 'UTF-8');
        }

        $usedSecretGuard = false;
        $redactedCount = 0;

        // 1. Optional fail-open delegation to glpi-documentaliste SecretGuard
        if ($this->externalRedactor !== null) {
            try {
                $result = ($this->externalRedactor)($text);
                if (is_string($result)) {
                    if ($result !== $text) {
                        $redactedCount++;
                    }
                    $text = $result;
                    $usedSecretGuard = true;
                }
            } catch (\Throwable) {
                // Fail-open: continue with built-in redactor.
            }
        } elseif (
            class_exists('\\GlpiPlugin\\Documentaliste\\SecretGuard')
            && method_exists('\\GlpiPlugin\\Documentaliste\\SecretGuard', 'redact')
        ) {
            try {
                /** @var mixed $result */
                $result = \GlpiPlugin\Documentaliste\SecretGuard::redact($text);
                if (is_string($result)) {
                    if ($result !== $text) {
                        $redactedCount++;
                    }
                    $text = $result;
                    $usedSecretGuard = true;
                }
            } catch (\Throwable) {
                // Fail-open: continue with built-in redactor.
            }
        }

        // 2. Built-in lightweight secret & PII patterns
        $patterns = [
            // Private key blocks
            '/-----BEGIN [A-Z0-9 ]+ PRIVATE KEY-----[\s\S]*?-----END [A-Z0-9 ]+ PRIVATE KEY-----/' => '[REDACTED_PRIVATE_KEY]',
            // JWTs (3 dot-separated base64url segments)
            '/\beyJ[A-Za-z0-9_-]{8,}\.eyJ[A-Za-z0-9_-]{8,}\.[A-Za-z0-9_-]{8,}\b/' => '[REDACTED_JWT]',
            // Bearer / Authorization tokens
            '/\b(Bearer\s+)[A-Za-z0-9._~+\/-]{16,}=*/i' => '$1[REDACTED_TOKEN]',
            // GitHub / OpenAI / AWS / Stripe / Slack common token prefixes
            '/\b(?:ghp|gho|ghu|ghs|ghr)_[A-Za-z0-9]{20,}\b/' => '[REDACTED_SECRET]',
            '/\bsk-(?:proj-|live-|test-)?[A-Za-z0-9_-]{20,}\b/' => '[REDACTED_SECRET]',
            '/\bAKIA[0-9A-Z]{16}\b/' => '[REDACTED_AWS_KEY]',
            '/\bxox[baprs]-[A-Za-z0-9-]{10,}\b/' => '[REDACTED_SECRET]',
            // Generic key=value secrets (password, passwd, pwd, secret, token, api_key, apikey)
            '/\b(password|passwd|pwd|mot[_\s-]?de[_\s-]?passe|secret|api[_\s-]?key|access[_\s-]?token)\s*[:=]\s*([^\s,;]{4,})/i' => '$1=[REDACTED_SECRET]',
            // Email addresses
            '/\b[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}\b/' => '[REDACTED_EMAIL]',
            // IBAN (FR / EU style)
            '/\b[A-Z]{2}\d{2}(?:[\s-]?[A-Z0-9]{4}){3,7}\b/' => '[REDACTED_IBAN]',
            // Phone numbers (international or French 10-digit)
            '/(?<!\w)(?:\+\d{1,3}[\s.-]?)?(?:\(0\)|0)?[1-9](?:[\s.-]?\d{2}){4}(?!\w)/' => '[REDACTED_PHONE]',
            // IPv4 addresses
            '/\b(?:(?:25[0-5]|2[0-4]\d|1?\d?\d)\.){3}(?:25[0-5]|2[0-4]\d|1?\d?\d)\b/' => '[REDACTED_IP]',
        ];

        foreach ($patterns as $regex => $replacement) {
            $count = 0;
            $updated = preg_replace($regex, $replacement, $text, -1, $count);
            if (is_string($updated) && $count > 0) {
                $text = $updated;
                $redactedCount += $count;
            }
        }

        return [
            'text'              => $text,
            'redacted_count'    => $redactedCount,
            'used_secret_guard' => $usedSecretGuard,
        ];
    }
}
