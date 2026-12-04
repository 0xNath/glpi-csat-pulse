<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - 1-click survey vote recorder & pipeline coordinator
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class SurveyRecorder
{
    /** @var array<string, mixed> */
    private array $config;
    private SurveyToken $tokenService;
    private CommentRedactor $redactor;
    private SentimentClassifier $classifier;
    private PulseAnalyzer $analyzer;
    private AlertDispatcher $dispatcher;
    private EcosystemBridge $bridge;
    private RecoveryWorkflow $recoveryWorkflow;

    /** @var array<string, array<string, mixed>> In-memory storage for headless/unit tests */
    private array $memoryResponses = [];
    private bool $useMemoryStorage;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        array $config = [],
        ?SurveyToken $tokenService = null,
        ?CommentRedactor $redactor = null,
        ?SentimentClassifier $classifier = null,
        ?PulseAnalyzer $analyzer = null,
        ?AlertDispatcher $dispatcher = null,
        ?EcosystemBridge $bridge = null,
        bool $useMemoryStorage = false,
        ?RecoveryWorkflow $recoveryWorkflow = null
    ) {
        $this->config = $config !== [] ? $config : Config::get();
        $secret = (string) ($this->config['survey_token_secret'] ?? '');
        $ttl = max(1, (int) ($this->config['token_ttl_days'] ?? 14)) * 86400;

        $this->tokenService = $tokenService ?? new SurveyToken($secret, $ttl);
        $this->redactor = $redactor ?? new CommentRedactor();
        $this->classifier = $classifier ?? new SentimentClassifier();
        $this->bridge = $bridge ?? new EcosystemBridge($this->config);
        $this->analyzer = $analyzer ?? new PulseAnalyzer(
            (int) ($this->config['streak_threshold'] ?? PulseAnalyzer::DEFAULT_STREAK_THRESHOLD),
            (float) ($this->config['drop_threshold'] ?? PulseAnalyzer::DEFAULT_DROP_THRESHOLD),
            Config::parseIdList((string) ($this->config['vip_entity_ids'] ?? ''))
        );
        $this->dispatcher = $dispatcher ?? new AlertDispatcher($this->config, $this->bridge);
        $this->useMemoryStorage = $useMemoryStorage;
        $this->recoveryWorkflow = $recoveryWorkflow ?? new RecoveryWorkflow(
            $this->config,
            $this->bridge,
            null,
            $useMemoryStorage,
            $this->redactor
        );
    }

    /**
     * Record a 1-click survey vote (and optional quick tags + free-text comment).
     *
     * @param list<string> $tags
     * @return array{
     *   ok: bool,
     *   error: string|null,
     *   updated: bool,
     *   record: array<string, mixed>|null,
     *   alerts: list<array<string, mixed>>
     * }
     */
    public function record(
        string $token,
        ?int $overrideScore = null,
        array $tags = [],
        string $comment = '',
        ?int $now = null
    ): array {
        $current = $now ?? time();
        $verification = $this->tokenService->verify($token, $current);
        if (!$verification['valid'] || $verification['payload'] === null) {
            return [
                'ok'      => false,
                'error'   => $verification['error'] ?? 'invalid_token',
                'updated' => false,
                'record'  => null,
                'alerts'  => [],
            ];
        }

        $payload = $verification['payload'];
        $score = $overrideScore ?? $payload['score'];
        if ($score === null || $score < SurveyToken::MIN_SCORE || $score > SurveyToken::MAX_SCORE) {
            return [
                'ok'      => false,
                'error'   => 'invalid_score',
                'updated' => false,
                'record'  => null,
                'alerts'  => [],
            ];
        }

        $nonce = (string) $payload['nonce'];
        $existing = $this->findByNonce($nonce);
        $allowIdempotent = !empty($this->config['allow_idempotent_update']);

        if ($existing !== null && !$allowIdempotent) {
            return [
                'ok'      => false,
                'error'   => 'token_already_used',
                'updated' => false,
                'record'  => null,
                'alerts'  => [],
            ];
        }

        $cleanTags = SentimentClassifier::filterTags($tags);
        $scrubbed = $this->redactor->scrub($comment);
        $commentRedacted = $scrubbed['text'];

        $vipUserIds = Config::parseIdList((string) ($this->config['vip_user_ids'] ?? ''));
        $vipEntityIds = Config::parseIdList((string) ($this->config['vip_entity_ids'] ?? ''));
        $isVip = !empty($payload['is_vip'])
            || in_array((int) $payload['requester_id'], $vipUserIds, true)
            || in_array((int) $payload['entity_id'], $vipEntityIds, true);

        $classification = $this->classifier->classify($score, $commentRedacted, $cleanTags, $isVip);

        $anonymize = !empty($this->config['anonymize_requesters']);
        $requesterHash = $this->buildRequesterIdentifier((int) $payload['requester_id'], $anonymize);

        $record = [
            'tickets_id'        => (int) $payload['ticket_id'],
            'entities_id'       => (int) $payload['entity_id'],
            'groups_id'         => (int) $payload['group_id'],
            'itilcategories_id' => (int) $payload['category_id'],
            'requester_hash'    => $requesterHash,
            'is_vip'            => $isVip ? 1 : 0,
            'token_nonce'       => $nonce,
            'score'             => $score,
            'tags'              => $cleanTags,
            'comment_redacted'  => $commentRedacted,
            'sentiment'         => $classification['sentiment'],
            'themes'            => $classification['themes'],
            'anonymized'        => $anonymize ? 1 : 0,
            'date_creation'     => $existing['date_creation'] ?? gmdate('Y-m-d H:i:s', $current),
            'timestamp'         => $existing['timestamp'] ?? $current,
        ];

        $this->saveResponse($record, $existing !== null);

        // Emit live vote event to glpi-realtime (fail-open)
        $this->bridge->pushRealtimeEvent('csat.vote', [
            'ticket_id'   => $record['tickets_id'],
            'entity_id'   => $record['entities_id'],
            'group_id'    => $record['groups_id'],
            'category_id' => $record['itilcategories_id'],
            'score'       => $record['score'],
            'sentiment'   => $record['sentiment'],
            'themes'      => $record['themes'],
            'is_vip'      => (bool) $record['is_vip'],
            'updated'     => $existing !== null,
        ]);

        // Evaluate weak signals and dispatch manager alerts
        $recentResponses = $this->fetchRecentResponses(30, $current);
        $signals = $this->analyzer->detectWeakSignals($recentResponses, $record, $current);
        $dispatched = $this->dispatcher->dispatch($signals, $current)['dispatched'];

        // Trigger structured service recovery for detractors (<= 2 stars) or urgent escalations
        $recovery = $this->recoveryWorkflow->evaluateAndTrigger($record, $current);

        return [
            'ok'       => true,
            'error'    => null,
            'updated'  => $existing !== null,
            'record'   => $record,
            'alerts'   => $dispatched,
            'recovery' => $recovery,
        ];
    }

    /**
     * Anonymize or hash requester ID according to RGPD setting.
     */
    public function buildRequesterIdentifier(int $requesterId, bool $anonymize): string
    {
        if ($requesterId <= 0) {
            return '';
        }
        if (!$anonymize) {
            return 'user:' . $requesterId;
        }
        $salt = (string) ($this->config['anonymize_salt'] ?? '');
        if ($salt === '') {
            $salt = (string) ($this->config['survey_token_secret'] ?? 'csatpulse-default-salt');
        }
        return 'anon:' . hash_hmac('sha256', 'requester:' . $requesterId, $salt);
    }

    /**
     * Return stored in-memory responses (for tests).
     *
     * @return list<array<string, mixed>>
     */
    public function getMemoryResponses(): array
    {
        return array_values($this->memoryResponses);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByNonce(string $nonce): ?array
    {
        if ($this->useMemoryStorage) {
            return $this->memoryResponses[$nonce] ?? null;
        }

        global $DB;
        if (isset($DB) && is_object($DB) && method_exists($DB, 'tableExists') && $DB->tableExists('glpi_plugin_csatpulse_responses')) {
            $iter = $DB->request([
                'FROM'  => 'glpi_plugin_csatpulse_responses',
                'WHERE' => ['token_nonce' => $nonce],
                'LIMIT' => 1,
            ]);
            foreach ($iter as $row) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function saveResponse(array $record, bool $isUpdate): void
    {
        if ($this->useMemoryStorage) {
            $this->memoryResponses[(string) $record['token_nonce']] = $record;
            return;
        }

        global $DB;
        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists('glpi_plugin_csatpulse_responses')) {
            return;
        }

        $row = [
            'tickets_id'        => (int) $record['tickets_id'],
            'entities_id'       => (int) $record['entities_id'],
            'groups_id'         => (int) $record['groups_id'],
            'itilcategories_id' => (int) $record['itilcategories_id'],
            'requester_hash'    => (string) $record['requester_hash'],
            'is_vip'            => (int) $record['is_vip'],
            'token_nonce'       => (string) $record['token_nonce'],
            'score'             => (int) $record['score'],
            'tags'              => json_encode($record['tags'], JSON_UNESCAPED_SLASHES),
            'comment_redacted'  => (string) $record['comment_redacted'],
            'sentiment'         => (string) $record['sentiment'],
            'themes'            => json_encode($record['themes'], JSON_UNESCAPED_SLASHES),
            'anonymized'        => (int) $record['anonymized'],
        ];

        if ($isUpdate) {
            $DB->update(
                'glpi_plugin_csatpulse_responses',
                $row,
                ['token_nonce' => (string) $record['token_nonce']]
            );
        } else {
            $row['date_creation'] = (string) $record['date_creation'];
            $DB->insert('glpi_plugin_csatpulse_responses', $row);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchRecentResponses(int $days, int $now): array
    {
        $cutoff = $now - ($days * 86400);

        if ($this->useMemoryStorage) {
            return array_values(array_filter(
                $this->memoryResponses,
                static fn(array $r): bool => ((int) ($r['timestamp'] ?? 0)) >= $cutoff
            ));
        }

        global $DB;
        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists('glpi_plugin_csatpulse_responses')) {
            return [];
        }

        $since = gmdate('Y-m-d H:i:s', $cutoff);
        $iter = $DB->request([
            'FROM'  => 'glpi_plugin_csatpulse_responses',
            'WHERE' => ['date_creation' => ['>=', $since]],
            'ORDER' => 'date_creation DESC',
            'LIMIT' => 1000,
        ]);

        $rows = [];
        foreach ($iter as $row) {
            $rows[] = $row;
        }
        return $rows;
    }
}
