<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Fail-open bridges for GLPI ecosystem plugins
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class EcosystemBridge
{
    /** @var array<string, mixed> */
    private array $config;

    /** @var array<string, callable> Optional injected handlers for testing or custom wiring */
    private array $handlers;

    /**
     * @param array<string, mixed> $config
     * @param array<string, callable> $handlers Keys: realtime, wallboard, chatbridge, siem, hive
     */
    public function __construct(array $config = [], array $handlers = [])
    {
        $this->config = $config !== [] ? $config : Config::get();
        $this->handlers = $handlers;
    }

    /**
     * Push a live event (`csat.vote` or `csat.alert`) to glpi-realtime. Fail-open.
     *
     * @param array<string, mixed> $payload
     */
    public function pushRealtimeEvent(string $eventType, array $payload): bool
    {
        if (empty($this->config['enable_realtime_bridge'])) {
            return false;
        }

        $envelope = [
            'event'     => $eventType,
            'plugin'    => 'csatpulse',
            'timestamp' => time(),
            'data'      => self::stripRawPii($payload),
        ];

        try {
            if (isset($this->handlers['realtime'])) {
                ($this->handlers['realtime'])($eventType, $envelope);
                return true;
            }

            if (class_exists('\\GlpiPlugin\\Realtime\\EventBus') && method_exists('\\GlpiPlugin\\Realtime\\EventBus', 'publish')) {
                \GlpiPlugin\Realtime\EventBus::publish('csatpulse', $eventType, $envelope);
                return true;
            }

            if (class_exists('\\GlpiPlugin\\Realtime\\Publisher') && method_exists('\\GlpiPlugin\\Realtime\\Publisher', 'emit')) {
                \GlpiPlugin\Realtime\Publisher::emit($eventType, $envelope);
                return true;
            }
        } catch (\Throwable) {
            // Fail-open: never block survey voting or alert processing.
        }

        return false;
    }

    /**
     * Expose live CSAT KPI + active weak-signal count feed for glpi-wallboard,
     * and optionally push to wallboard if present. Fail-open.
     *
     * @param array<string, mixed> $metrics Output of PulseAnalyzer::computeMetrics()
     * @return array<string, mixed>
     */
    public function buildWallboardFeed(array $metrics, int $activeWeakSignals): array
    {
        $feed = [
            'source'              => 'csatpulse',
            'updated_at'          => time(),
            'csat_percent'        => (float) ($metrics['csat_percent'] ?? 0.0),
            'average_score'       => (float) ($metrics['average_score'] ?? 0.0),
            'nps'                 => (float) ($metrics['nps'] ?? 0.0),
            'total_responses'     => (int) ($metrics['total'] ?? 0),
            'response_rate'       => $metrics['response_rate'] ?? null,
            'active_weak_signals' => max(0, $activeWeakSignals),
            'status'              => $activeWeakSignals > 0 ? 'warning' : 'healthy',
        ];

        if (!empty($this->config['enable_wallboard_bridge'])) {
            try {
                if (isset($this->handlers['wallboard'])) {
                    ($this->handlers['wallboard'])($feed);
                } elseif (
                    class_exists('\\GlpiPlugin\\Wallboard\\FeedRegistry')
                    && method_exists('\\GlpiPlugin\\Wallboard\\FeedRegistry', 'publish')
                ) {
                    \GlpiPlugin\Wallboard\FeedRegistry::publish('csatpulse.kpi', $feed);
                }
            } catch (\Throwable) {
                // Fail-open.
            }
        }

        return $feed;
    }

    /**
     * Post a redacted manager coaching alert to glpi-chatbridge.
     * Never leaks requester PII when anonymized. Fail-open.
     *
     * @param array<string, mixed> $alert
     */
    public function sendChatbridgeAlert(array $alert): bool
    {
        if (empty($this->config['enable_chatbridge'])) {
            return false;
        }

        $sanitized = self::stripRawPii($alert);
        $message = [
            'channel'  => 'csat-alerts',
            'severity' => (string) ($sanitized['severity'] ?? 'warning'),
            'title'    => sprintf('[CSAT Pulse] %s', (string) ($sanitized['alert_type'] ?? 'alert')),
            'summary'  => (string) ($sanitized['summary'] ?? ''),
            'scope'    => [
                'type' => (string) ($sanitized['scope_type'] ?? 'global'),
                'id'   => (int) ($sanitized['scope_id'] ?? 0),
            ],
            'details'  => is_array($sanitized['details'] ?? null) ? $sanitized['details'] : [],
        ];

        try {
            if (isset($this->handlers['chatbridge'])) {
                ($this->handlers['chatbridge'])($message);
                return true;
            }

            if (class_exists('\\GlpiPlugin\\Chatbridge\\Notifier') && method_exists('\\GlpiPlugin\\Chatbridge\\Notifier', 'send')) {
                \GlpiPlugin\Chatbridge\Notifier::send($message);
                return true;
            }
        } catch (\Throwable) {
            // Fail-open.
        }

        return false;
    }

    /**
     * Log security/governance audit events (policy changes, anonymization purges)
     * to glpi-siem-bridge. Fail-open.
     *
     * @param array<string, mixed> $context
     */
    public function logSiemAudit(string $action, array $context = []): bool
    {
        if (empty($this->config['enable_siem_bridge'])) {
            return false;
        }

        $event = [
            'category'  => 'csatpulse.audit',
            'action'    => $action,
            'timestamp' => time(),
            'context'   => self::stripRawPii($context),
        ];

        try {
            if (isset($this->handlers['siem'])) {
                ($this->handlers['siem'])($event);
                return true;
            }

            if (class_exists('\\GlpiPlugin\\Siembridge\\AuditLogger') && method_exists('\\GlpiPlugin\\Siembridge\\AuditLogger', 'log')) {
                \GlpiPlugin\Siembridge\AuditLogger::log('csatpulse', $action, $event['context']);
                return true;
            }
        } catch (\Throwable) {
            // Fail-open.
        }

        return false;
    }

    /**
     * Request optional weekly executive theme summary and KB/process improvement
     * suggestions from glpi-hive using strictly anonymized, redacted comments.
     * Fail-open: returns null when disabled, unavailable, or throwing.
     *
     * @param list<string> $redactedComments
     * @param array<string, int> $themeCounts
     * @return array<string, mixed>|null
     */
    public function requestHiveWeeklySummary(array $redactedComments, array $themeCounts): ?array
    {
        if (empty($this->config['enable_hive_enrichment'])) {
            return null;
        }

        $redactor = new CommentRedactor();
        $cleanComments = [];
        foreach ($redactedComments as $c) {
            $scrubbed = $redactor->scrub($c)['text'];
            if ($scrubbed !== '') {
                $cleanComments[] = $scrubbed;
            }
        }

        if ($cleanComments === [] && $themeCounts === []) {
            return null;
        }

        $request = [
            'task'        => 'csat_weekly_executive_summary',
            'anonymized'  => true,
            'theme_stats' => $themeCounts,
            'samples'     => array_slice($cleanComments, 0, 50),
        ];

        try {
            if (isset($this->handlers['hive'])) {
                $res = ($this->handlers['hive'])($request);
                return is_array($res) ? $res : null;
            }

            if (class_exists('\\GlpiPlugin\\Hive\\Advisor') && method_exists('\\GlpiPlugin\\Hive\\Advisor', 'summarize')) {
                /** @var mixed $res */
                $res = \GlpiPlugin\Hive\Advisor::summarize($request);
                return is_array($res) ? $res : null;
            }
        } catch (\Throwable) {
            // Fail-open.
        }

        return null;
    }

    /**
     * Strip any raw requester identifiers or secrets before emitting externally.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function stripRawPii(array $data): array
    {
        $forbiddenKeys = [
            'requester_id',
            'requester_email',
            'requester_name',
            'email',
            'phone',
            'survey_token_secret',
            'alert_webhook_secret',
            'anonymize_salt',
        ];

        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array(strtolower($k), $forbiddenKeys, true)) {
                continue;
            }
            $out[$k] = is_array($v) ? self::stripRawPii($v) : $v;
        }
        return $out;
    }
}
