<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Live manager alert dispatcher with cooldown deduplication
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class AlertDispatcher
{
    private int $cooldownSeconds;
    private EcosystemBridge $bridge;
    private string $webhookUrl;
    private string $webhookSecret;

    /** @var callable|null Optional persistence callback fn(array $alert): int */
    private $persistCallback;

    /** @var callable|null Optional lookup callback fn(string $dedupKey, int $sinceTs): bool */
    private $recentLookupCallback;

    /** @var callable|null Optional HTTP sender fn(string $url, string $body, array $headers): bool */
    private $httpSender;

    /** @var array<string, int> In-memory cooldown tracker when no DB callback is provided */
    private array $memorySentAt = [];

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        array $config = [],
        ?EcosystemBridge $bridge = null,
        ?callable $persistCallback = null,
        ?callable $recentLookupCallback = null,
        ?callable $httpSender = null
    ) {
        $cfg = $config !== [] ? $config : Config::get();
        $this->cooldownSeconds = max(60, ((int) ($cfg['alert_cooldown_minutes'] ?? 60)) * 60);
        $this->bridge = $bridge ?? new EcosystemBridge($cfg);
        $this->webhookUrl = trim((string) ($cfg['alert_webhook_url'] ?? ''));
        $this->webhookSecret = (string) ($cfg['alert_webhook_secret'] ?? '');
        $this->persistCallback = $persistCallback;
        $this->recentLookupCallback = $recentLookupCallback;
        $this->httpSender = $httpSender;
    }

    /**
     * Dispatch weak-signal alerts while enforcing cooldown deduplication.
     *
     * @param list<array<string, mixed>> $signals
     * @return array{dispatched: list<array<string, mixed>>, suppressed: list<array<string, mixed>>}
     */
    public function dispatch(array $signals, ?int $now = null): array
    {
        $current = $now ?? time();
        $dispatched = [];
        $suppressed = [];

        foreach ($signals as $signal) {
            $dedupKey = (string) ($signal['dedup_key'] ?? '');
            if ($dedupKey === '') {
                $dedupKey = sprintf(
                    '%s:%s:%d',
                    (string) ($signal['alert_type'] ?? 'unknown'),
                    (string) ($signal['scope_type'] ?? 'global'),
                    (int) ($signal['scope_id'] ?? 0)
                );
                $signal['dedup_key'] = $dedupKey;
            }

            if ($this->isInCooldown($dedupKey, $current)) {
                $suppressed[] = $signal;
                continue;
            }

            $this->recordSent($dedupKey, $current);

            // Persist alert
            $alertId = $this->persistAlert($signal, $current);
            $signal['id'] = $alertId;
            $signal['dispatched_at'] = $current;

            // Emit to ecosystem bridges (fail-open)
            $this->bridge->pushRealtimeEvent('csat.alert', $signal);
            $this->bridge->sendChatbridgeAlert($signal);

            // Optional signed webhook delivery
            if ($this->webhookUrl !== '') {
                $this->deliverWebhook($signal, $current);
            }

            $dispatched[] = $signal;
        }

        return [
            'dispatched' => $dispatched,
            'suppressed' => $suppressed,
        ];
    }

    private function isInCooldown(string $dedupKey, int $now): bool
    {
        $since = $now - $this->cooldownSeconds;

        if (isset($this->memorySentAt[$dedupKey]) && $this->memorySentAt[$dedupKey] > $since) {
            return true;
        }

        if ($this->recentLookupCallback !== null) {
            try {
                return (bool) ($this->recentLookupCallback)($dedupKey, $since);
            } catch (\Throwable) {
                return false;
            }
        }

        global $DB;
        if (isset($DB) && is_object($DB) && method_exists($DB, 'tableExists') && $DB->tableExists('glpi_plugin_csatpulse_alerts')) {
            try {
                $sinceDate = gmdate('Y-m-d H:i:s', $since);
                $iter = $DB->request([
                    'COUNT' => 'cpt',
                    'FROM'  => 'glpi_plugin_csatpulse_alerts',
                    'WHERE' => [
                        'dedup_key'     => $dedupKey,
                        'date_creation' => ['>', $sinceDate],
                    ],
                ]);
                foreach ($iter as $row) {
                    return ((int) ($row['cpt'] ?? 0)) > 0;
                }
            } catch (\Throwable) {
                return false;
            }
        }

        return false;
    }

    private function recordSent(string $dedupKey, int $now): void
    {
        $this->memorySentAt[$dedupKey] = $now;
    }

    /**
     * @param array<string, mixed> $signal
     */
    private function persistAlert(array $signal, int $now): int
    {
        if ($this->persistCallback !== null) {
            try {
                return (int) ($this->persistCallback)($signal);
            } catch (\Throwable) {
                return 0;
            }
        }

        global $DB;
        if (isset($DB) && is_object($DB) && method_exists($DB, 'tableExists') && $DB->tableExists('glpi_plugin_csatpulse_alerts')) {
            try {
                $DB->insert('glpi_plugin_csatpulse_alerts', [
                    'alert_type'    => (string) ($signal['alert_type'] ?? 'unknown'),
                    'severity'      => (string) ($signal['severity'] ?? 'warning'),
                    'scope_type'    => (string) ($signal['scope_type'] ?? 'global'),
                    'scope_id'      => (int) ($signal['scope_id'] ?? 0),
                    'dedup_key'     => (string) ($signal['dedup_key'] ?? ''),
                    'summary'       => mb_substr((string) ($signal['summary'] ?? ''), 0, 255, 'UTF-8'),
                    'details_json'  => json_encode($signal['details'] ?? [], JSON_UNESCAPED_SLASHES),
                    'status'        => 'open',
                    'date_creation' => gmdate('Y-m-d H:i:s', $now),
                ]);
                return method_exists($DB, 'insertId') ? (int) $DB->insertId() : 0;
            } catch (\Throwable) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * @param array<string, mixed> $signal
     */
    private function deliverWebhook(array $signal, int $now): bool
    {
        if (!str_starts_with($this->webhookUrl, 'https://') && !str_starts_with($this->webhookUrl, 'http://')) {
            return false;
        }

        $body = json_encode([
            'event'     => 'csat.alert',
            'timestamp' => $now,
            'alert'     => $signal,
        ], JSON_UNESCAPED_SLASHES);
        if (!is_string($body)) {
            return false;
        }

        $headers = [
            'Content-Type: application/json',
            'X-CsatPulse-Timestamp: ' . $now,
        ];
        if ($this->webhookSecret !== '') {
            $sig = hash_hmac('sha256', $now . '.' . $body, $this->webhookSecret);
            $headers[] = 'X-CsatPulse-Signature: sha256=' . $sig;
        }

        try {
            if ($this->httpSender !== null) {
                return (bool) ($this->httpSender)($this->webhookUrl, $body, $headers);
            }

            $ctx = stream_context_create([
                'http' => [
                    'method'        => 'POST',
                    'header'        => implode("\r\n", $headers),
                    'content'       => $body,
                    'timeout'       => 3,
                    'ignore_errors' => true,
                ],
            ]);
            return @file_get_contents($this->webhookUrl, false, $ctx) !== false;
        } catch (\Throwable) {
            return false;
        }
    }
}
