<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Stateless HMAC-SHA256 1-click micro-survey tokens
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class SurveyToken
{
    public const VERSION = 1;
    public const DEFAULT_TTL_SECONDS = 1209600; // 14 days
    public const MIN_SCORE = 1;
    public const MAX_SCORE = 5;

    private string $secret;
    private int $ttlSeconds;

    public function __construct(string $secret, int $ttlSeconds = self::DEFAULT_TTL_SECONDS)
    {
        if (strlen($secret) < 16) {
            throw new \InvalidArgumentException('Survey token secret must be at least 16 bytes.');
        }
        $this->secret = $secret;
        $this->ttlSeconds = max(60, $ttlSeconds);
    }

    /**
     * Create a tamper-proof HMAC-SHA256 signed survey token.
     *
     * @param array{
     *   ticket_id: int,
     *   entity_id?: int,
     *   group_id?: int,
     *   category_id?: int,
     *   requester_id?: int,
     *   is_vip?: bool,
     *   score?: int|null,
     *   nonce?: string|null
     * } $context
     */
    public function issue(array $context, ?int $now = null): string
    {
        $ticketId = (int) ($context['ticket_id'] ?? 0);
        if ($ticketId <= 0) {
            throw new \InvalidArgumentException('ticket_id must be a positive integer.');
        }

        $score = $context['score'] ?? null;
        if ($score !== null) {
            $score = (int) $score;
            if ($score < self::MIN_SCORE || $score > self::MAX_SCORE) {
                throw new \InvalidArgumentException('score must be between 1 and 5.');
            }
        }

        $issuedAt = $now ?? time();
        $nonce = isset($context['nonce']) && is_string($context['nonce']) && $context['nonce'] !== ''
            ? $context['nonce']
            : bin2hex(random_bytes(16));

        $payload = [
            'v'     => self::VERSION,
            'tid'   => $ticketId,
            'eid'   => max(0, (int) ($context['entity_id'] ?? 0)),
            'gid'   => max(0, (int) ($context['group_id'] ?? 0)),
            'cid'   => max(0, (int) ($context['category_id'] ?? 0)),
            'rid'   => max(0, (int) ($context['requester_id'] ?? 0)),
            'vip'   => !empty($context['is_vip']) ? 1 : 0,
            'score' => $score,
            'nonce' => $nonce,
            'iat'   => $issuedAt,
            'exp'   => $issuedAt + $this->ttlSeconds,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encoded = self::base64UrlEncode($json);
        $sig = self::base64UrlEncode(hash_hmac('sha256', $encoded, $this->secret, true));

        return $encoded . '.' . $sig;
    }

    /**
     * Verify HMAC signature, structure, score bounds, and expiry.
     *
     * @return array{
     *   valid: bool,
     *   error: string|null,
     *   payload: array<string, mixed>|null
     * }
     */
    public function verify(string $token, ?int $now = null): array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return ['valid' => false, 'error' => 'malformed_token', 'payload' => null];
        }

        [$encoded, $providedSig] = $parts;
        $expectedSig = self::base64UrlEncode(hash_hmac('sha256', $encoded, $this->secret, true));
        if (!hash_equals($expectedSig, $providedSig)) {
            return ['valid' => false, 'error' => 'invalid_signature', 'payload' => null];
        }

        $raw = self::base64UrlDecode($encoded);
        if ($raw === null) {
            return ['valid' => false, 'error' => 'invalid_encoding', 'payload' => null];
        }

        try {
            $data = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return ['valid' => false, 'error' => 'invalid_json', 'payload' => null];
        }

        if (!is_array($data)) {
            return ['valid' => false, 'error' => 'invalid_payload', 'payload' => null];
        }

        if ((int) ($data['v'] ?? 0) !== self::VERSION) {
            return ['valid' => false, 'error' => 'unsupported_version', 'payload' => null];
        }

        if ((int) ($data['tid'] ?? 0) <= 0 || empty($data['nonce']) || !is_string($data['nonce'])) {
            return ['valid' => false, 'error' => 'missing_claims', 'payload' => null];
        }

        $current = $now ?? time();
        $exp = (int) ($data['exp'] ?? 0);
        if ($exp <= 0 || $current > $exp) {
            return ['valid' => false, 'error' => 'token_expired', 'payload' => null];
        }

        if (isset($data['score']) && $data['score'] !== null) {
            $score = (int) $data['score'];
            if ($score < self::MIN_SCORE || $score > self::MAX_SCORE) {
                return ['valid' => false, 'error' => 'invalid_score', 'payload' => null];
            }
        }

        return [
            'valid'   => true,
            'error'   => null,
            'payload' => [
                'ticket_id'    => (int) $data['tid'],
                'entity_id'    => (int) ($data['eid'] ?? 0),
                'group_id'     => (int) ($data['gid'] ?? 0),
                'category_id'  => (int) ($data['cid'] ?? 0),
                'requester_id' => (int) ($data['rid'] ?? 0),
                'is_vip'       => !empty($data['vip']),
                'score'        => isset($data['score']) && $data['score'] !== null ? (int) $data['score'] : null,
                'nonce'        => (string) $data['nonce'],
                'iat'          => (int) ($data['iat'] ?? 0),
                'exp'          => $exp,
            ],
        ];
    }

    /**
     * Build 1..5 star one-click rating URLs sharing one ticket survey nonce
     * (so clicking star 5 then changing to star 4 updates idempotently instead of double-counting).
     *
     * @param array<string, mixed> $context
     * @return array<int, string>
     */
    public function buildRatingLinks(string $baseUrl, array $context, ?int $now = null): array
    {
        $sharedNonce = isset($context['nonce']) && is_string($context['nonce']) && $context['nonce'] !== ''
            ? $context['nonce']
            : bin2hex(random_bytes(16));

        $prefix = rtrim($baseUrl, '/');
        $path = $prefix !== ''
            ? $prefix . '/plugins/csatpulse/front/vote.php'
            : '/plugins/csatpulse/front/vote.php';

        $links = [];
        for ($score = self::MIN_SCORE; $score <= self::MAX_SCORE; $score++) {
            $ctx = $context;
            $ctx['score'] = $score;
            $ctx['nonce'] = $sharedNonce;
            $tok = $this->issue($ctx, $now);
            $links[$score] = $path . '?token=' . rawurlencode($tok);
        }

        return $links;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): ?string
    {
        $padded = strtr($data, '-_', '+/');
        $rem = strlen($padded) % 4;
        if ($rem > 0) {
            $padded .= str_repeat('=', 4 - $rem);
        }
        $decoded = base64_decode($padded, true);
        return $decoded === false ? null : $decoded;
    }
}
