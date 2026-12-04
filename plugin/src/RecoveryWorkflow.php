<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Detractor Service-Recovery Workflow Engine
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class RecoveryWorkflow
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CONTACTED = 'contacted';
    public const STATUS_RECOVERED = 'recovered';
    public const STATUS_CLOSED = 'closed';

    /** @var list<string> */
    public const VALID_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_CONTACTED,
        self::STATUS_RECOVERED,
        self::STATUS_CLOSED,
    ];

    /** @var array<string, list<string>> Allowed lifecycle transitions */
    private const ALLOWED_TRANSITIONS = [
        self::STATUS_OPEN      => [self::STATUS_CONTACTED, self::STATUS_RECOVERED, self::STATUS_CLOSED],
        self::STATUS_CONTACTED => [self::STATUS_RECOVERED, self::STATUS_CLOSED],
        self::STATUS_RECOVERED => [self::STATUS_CLOSED],
        self::STATUS_CLOSED    => [],
    ];

    public const DETRACTOR_MAX_SCORE = 2;
    public const VIP_SLA_HOURS = 4;
    public const STANDARD_SLA_HOURS = 24;
    public const ANONYMOUS_LABEL = 'Anonymous requester (RGPD)';

    /** @var array<string, mixed> */
    private array $config;
    private EcosystemBridge $bridge;
    private CommentRedactor $redactor;

    /** @var callable|null Optional callback fn(array $taskPayload): int|bool */
    private $taskCreator;

    private bool $useMemoryStorage;

    /** @var array<int, array<string, mixed>> Keyed by tickets_id when in memory mode */
    private array $memoryCases = [];
    private int $nextMemoryId = 1;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        array $config = [],
        ?EcosystemBridge $bridge = null,
        ?callable $taskCreator = null,
        bool $useMemoryStorage = false,
        ?CommentRedactor $redactor = null
    ) {
        $this->config = $config !== [] ? $config : Config::get();
        $this->bridge = $bridge ?? new EcosystemBridge($this->config);
        $this->taskCreator = $taskCreator;
        $this->useMemoryStorage = $useMemoryStorage;
        $this->redactor = $redactor ?? new CommentRedactor();
    }

    /**
     * Determine whether a survey response should trigger a service-recovery workflow.
     *
     * @param array<string, mixed> $record
     */
    public function shouldTrigger(array $record): bool
    {
        $score = (int) ($record['score'] ?? 0);
        $sentiment = (string) ($record['sentiment'] ?? SentimentClassifier::SENTIMENT_NEUTRAL);

        if ($score > 0 && $score <= self::DETRACTOR_MAX_SCORE) {
            return true;
        }

        return $sentiment === SentimentClassifier::SENTIMENT_URGENT;
    }

    /**
     * Evaluate a recorded survey vote and trigger structured service recovery when applicable.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>|null Recovery case record or null if not triggered
     */
    public function evaluateAndTrigger(array $record, ?int $now = null): ?array
    {
        if (!$this->shouldTrigger($record)) {
            return null;
        }

        $current = $now ?? time();
        $ticketId = (int) ($record['tickets_id'] ?? $record['ticket_id'] ?? 0);
        $entityId = (int) ($record['entities_id'] ?? $record['entity_id'] ?? 0);
        $groupId = (int) ($record['groups_id'] ?? $record['group_id'] ?? 0);
        $score = (int) ($record['score'] ?? 0);
        $sentiment = (string) ($record['sentiment'] ?? SentimentClassifier::SENTIMENT_NEGATIVE);

        $vipEntityIds = Config::parseIdList((string) ($this->config['vip_entity_ids'] ?? ''));
        $isVip = !empty($record['is_vip']) || ($entityId > 0 && in_array($entityId, $vipEntityIds, true));

        $slaHours = $isVip ? self::VIP_SLA_HOURS : self::STANDARD_SLA_HOURS;
        $dueAt = $current + ($slaHours * 3600);
        $priority = ($isVip || $sentiment === SentimentClassifier::SENTIMENT_URGENT) ? 'critical' : 'high';

        $anonymized = !empty($record['anonymized']) || !empty($this->config['anonymize_requesters']);
        $requesterDisplay = $this->resolveRequesterDisplay($record, $anonymized);

        $themes = $record['themes'] ?? [];
        if (is_string($themes) && $themes !== '') {
            $decoded = json_decode($themes, true);
            $themes = is_array($decoded) ? $decoded : [];
        }
        $themesList = is_array($themes) ? array_values(array_filter($themes, 'is_string')) : [];

        $commentRedacted = $this->redactor->scrub((string) ($record['comment_redacted'] ?? ''))['text'];

        $triggerReason = $sentiment === SentimentClassifier::SENTIMENT_URGENT
            ? 'urgent_escalation'
            : 'detractor_score';

        $callbackPayload = $this->buildCallbackTaskPayload(
            $ticketId,
            $entityId,
            $groupId,
            $isVip,
            $slaHours,
            $dueAt,
            $priority,
            $score,
            $sentiment,
            $triggerReason,
            $themesList,
            $commentRedacted,
            $anonymized,
            $requesterDisplay
        );

        $existing = $ticketId > 0 ? $this->getCaseByTicket($ticketId) : null;
        $case = [
            'id'               => $existing['id'] ?? 0,
            'tickets_id'       => $ticketId,
            'entities_id'      => $entityId,
            'groups_id'        => $groupId,
            'is_vip'           => $isVip ? 1 : 0,
            'anonymized'       => $anonymized ? 1 : 0,
            'score'            => $score,
            'sentiment'        => $sentiment,
            'trigger_reason'   => $triggerReason,
            'priority'         => $priority,
            'sla_hours'        => $slaHours,
            'due_at'           => gmdate('Y-m-d H:i:s', $dueAt),
            'due_timestamp'    => $dueAt,
            'status'           => $existing['status'] ?? self::STATUS_OPEN,
            'callback_payload' => $callbackPayload,
            'notes'            => $existing['notes'] ?? '',
            'date_creation'    => $existing['date_creation'] ?? gmdate('Y-m-d H:i:s', $current),
            'date_contacted'   => $existing['date_contacted'] ?? null,
            'date_resolved'    => $existing['date_resolved'] ?? null,
            'date_mod'         => gmdate('Y-m-d H:i:s', $current),
        ];

        $savedId = $this->saveCase($case, $existing !== null);
        $case['id'] = $savedId;

        // Optional fail-open task creation (e.g. GLPI TicketTask)
        if ($existing === null && $this->taskCreator !== null) {
            try {
                ($this->taskCreator)($callbackPayload);
            } catch (\Throwable) {
                // Fail-open: never break survey recording.
            }
        }

        // Fail-open glpi-realtime live push
        $this->bridge->pushRealtimeEvent('csat.recovery.triggered', [
            'recovery_id'    => $case['id'],
            'ticket_id'      => $ticketId,
            'entity_id'      => $entityId,
            'group_id'       => $groupId,
            'is_vip'         => $isVip,
            'anonymized'     => $anonymized,
            'priority'       => $priority,
            'sla_hours'      => $slaHours,
            'due_at'         => $case['due_at'],
            'status'         => $case['status'],
            'score'          => $score,
            'sentiment'      => $sentiment,
            'trigger_reason' => $triggerReason,
        ]);

        // Fail-open glpi-chatbridge manager coaching alert (RGPD-safe)
        $this->bridge->sendChatbridgeAlert([
            'alert_type' => 'service_recovery',
            'severity'   => $priority === 'critical' ? 'critical' : 'warning',
            'scope_type' => 'ticket',
            'scope_id'   => $ticketId,
            'summary'    => $callbackPayload['summary'],
            'details'    => [
                'ticket_id'         => $ticketId,
                'group_id'          => $groupId,
                'is_vip'            => $isVip,
                'sla_hours'         => $slaHours,
                'due_at'            => $case['due_at'],
                'score'             => $score,
                'sentiment'         => $sentiment,
                'themes'            => $themesList,
                'anonymized'        => $anonymized,
                'requester_display' => $requesterDisplay,
            ],
        ]);

        return $case;
    }

    /**
     * Transition a recovery case status (`open` -> `contacted` -> `recovered` / `closed`).
     *
     * @return array{ok: bool, error: string|null, case: array<string, mixed>|null}
     */
    public function transitionStatus(
        int $ticketId,
        string $newStatus,
        string $notes = '',
        ?int $now = null
    ): array {
        $target = strtolower(trim($newStatus));
        if (!in_array($target, self::VALID_STATUSES, true)) {
            return ['ok' => false, 'error' => 'invalid_status', 'case' => null];
        }

        $case = $this->getCaseByTicket($ticketId);
        if ($case === null) {
            return ['ok' => false, 'error' => 'case_not_found', 'case' => null];
        }

        $currentStatus = (string) ($case['status'] ?? self::STATUS_OPEN);
        $allowed = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];
        if (!in_array($target, $allowed, true)) {
            return [
                'ok'    => false,
                'error' => sprintf('invalid_transition:%s->%s', $currentStatus, $target),
                'case'  => $case,
            ];
        }

        $current = $now ?? time();
        $iso = gmdate('Y-m-d H:i:s', $current);

        $case['status'] = $target;
        $case['date_mod'] = $iso;

        if ($target === self::STATUS_CONTACTED && empty($case['date_contacted'])) {
            $case['date_contacted'] = $iso;
        }
        if (($target === self::STATUS_RECOVERED || $target === self::STATUS_CLOSED) && empty($case['date_resolved'])) {
            $case['date_resolved'] = $iso;
        }

        if (trim($notes) !== '') {
            $cleanNote = $this->redactor->scrub($notes)['text'];
            $existingNotes = trim((string) ($case['notes'] ?? ''));
            $case['notes'] = $existingNotes !== '' ? $existingNotes . "\n" . $cleanNote : $cleanNote;
        }

        $this->saveCase($case, true);

        $this->bridge->pushRealtimeEvent('csat.recovery.updated', [
            'recovery_id' => (int) ($case['id'] ?? 0),
            'ticket_id'   => $ticketId,
            'status'      => $target,
            'previous'    => $currentStatus,
            'is_vip'      => !empty($case['is_vip']),
            'updated_at'  => $iso,
        ]);

        return ['ok' => true, 'error' => null, 'case' => $case];
    }

    /**
     * Fetch a recovery case by ticket ID.
     *
     * @return array<string, mixed>|null
     */
    public function getCaseByTicket(int $ticketId): ?array
    {
        if ($ticketId <= 0) {
            return null;
        }

        if ($this->useMemoryStorage) {
            return $this->memoryCases[$ticketId] ?? null;
        }

        global $DB;
        if (isset($DB) && is_object($DB) && method_exists($DB, 'tableExists') && $DB->tableExists('glpi_plugin_csatpulse_recoveries')) {
            $iter = $DB->request([
                'FROM'  => 'glpi_plugin_csatpulse_recoveries',
                'WHERE' => ['tickets_id' => $ticketId],
                'ORDER' => 'id DESC',
                'LIMIT' => 1,
            ]);
            foreach ($iter as $row) {
                if (isset($row['callback_payload_json']) && is_string($row['callback_payload_json'])) {
                    $decoded = json_decode($row['callback_payload_json'], true);
                    $row['callback_payload'] = is_array($decoded) ? $decoded : [];
                }
                return $row;
            }
        }

        return null;
    }

    /**
     * List recovery cases, optionally filtered by status.
     *
     * @return list<array<string, mixed>>
     */
    public function listCases(?string $status = null, int $limit = 100): array
    {
        if ($this->useMemoryStorage) {
            $items = array_values($this->memoryCases);
            if ($status !== null && $status !== '') {
                $items = array_values(array_filter(
                    $items,
                    static fn(array $c): bool => ($c['status'] ?? '') === $status
                ));
            }
            return array_slice($items, 0, max(1, $limit));
        }

        global $DB;
        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists('glpi_plugin_csatpulse_recoveries')) {
            return [];
        }

        $criteria = [
            'FROM'  => 'glpi_plugin_csatpulse_recoveries',
            'ORDER' => 'date_creation DESC',
            'LIMIT' => max(1, $limit),
        ];
        if ($status !== null && $status !== '') {
            $criteria['WHERE'] = ['status' => $status];
        }

        $rows = [];
        foreach ($DB->request($criteria) as $row) {
            if (isset($row['callback_payload_json']) && is_string($row['callback_payload_json'])) {
                $decoded = json_decode($row['callback_payload_json'], true);
                $row['callback_payload'] = is_array($decoded) ? $decoded : [];
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Compute recovery conversion metrics from a list of cases (or stored cases if omitted).
     *
     * @param list<array<string, mixed>>|null $cases
     * @return array{
     *   total: int,
     *   open: int,
     *   contacted: int,
     *   recovered: int,
     *   closed: int,
     *   conversion_rate: float,
     *   vip_total: int,
     *   vip_recovered: int
     * }
     */
    public function computeConversionMetrics(?array $cases = null): array
    {
        $list = $cases ?? $this->listCases(null, 1000);
        $counts = [
            self::STATUS_OPEN      => 0,
            self::STATUS_CONTACTED => 0,
            self::STATUS_RECOVERED => 0,
            self::STATUS_CLOSED    => 0,
        ];
        $vipTotal = 0;
        $vipRecovered = 0;

        foreach ($list as $c) {
            $st = (string) ($c['status'] ?? self::STATUS_OPEN);
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
            if (!empty($c['is_vip'])) {
                $vipTotal++;
                if ($st === self::STATUS_RECOVERED) {
                    $vipRecovered++;
                }
            }
        }

        $total = count($list);
        $conversionRate = $total > 0
            ? round(($counts[self::STATUS_RECOVERED] / $total) * 100.0, 1)
            : 0.0;

        return [
            'total'           => $total,
            'open'            => $counts[self::STATUS_OPEN],
            'contacted'       => $counts[self::STATUS_CONTACTED],
            'recovered'       => $counts[self::STATUS_RECOVERED],
            'closed'          => $counts[self::STATUS_CLOSED],
            'conversion_rate' => $conversionRate,
            'vip_total'       => $vipTotal,
            'vip_recovered'   => $vipRecovered,
        ];
    }

    /**
     * Build the structured manager callback task payload. Never includes raw PII when anonymized.
     *
     * @param list<string> $themes
     * @return array<string, mixed>
     */
    private function buildCallbackTaskPayload(
        int $ticketId,
        int $entityId,
        int $groupId,
        bool $isVip,
        int $slaHours,
        int $dueAt,
        string $priority,
        int $score,
        string $sentiment,
        string $triggerReason,
        array $themes,
        string $commentRedacted,
        bool $anonymized,
        string $requesterDisplay
    ): array {
        $vipBadge = $isVip ? '[VIP 4h SLA]' : '[24h SLA]';
        $summary = sprintf(
            '%s Service recovery callback required for Ticket #%d (score %d/5, %s)',
            $vipBadge,
            $ticketId,
            $score,
            $sentiment
        );

        $checklist = [
            'Review ticket timeline and redacted requester feedback',
            $anonymized
                ? 'Follow up via ticket thread without exposing anonymous survey identity'
                : 'Schedule direct manager callback with requester within SLA window',
            'Document root-cause corrective action and update recovery status',
        ];

        return [
            'task_type'         => 'manager_callback',
            'tickets_id'        => $ticketId,
            'entities_id'       => $entityId,
            'groups_id'         => $groupId,
            'is_vip'            => $isVip,
            'priority'          => $priority,
            'sla_hours'         => $slaHours,
            'due_at'            => $dueAt,
            'due_at_iso'        => gmdate('Y-m-d\TH:i:s\Z', $dueAt),
            'score'             => $score,
            'sentiment'         => $sentiment,
            'trigger_reason'    => $triggerReason,
            'themes'            => $themes,
            'comment_redacted'  => $commentRedacted,
            'anonymized'        => $anonymized,
            'requester_display' => $requesterDisplay,
            'summary'           => $summary,
            'action_checklist'  => $checklist,
        ];
    }

    /**
     * Resolve requester display string while strictly enforcing RGPD anonymization.
     *
     * @param array<string, mixed> $record
     */
    private function resolveRequesterDisplay(array $record, bool $anonymized): string
    {
        if ($anonymized) {
            return self::ANONYMOUS_LABEL;
        }

        $name = trim((string) ($record['requester_name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        $hash = trim((string) ($record['requester_hash'] ?? ''));
        if ($hash !== '' && !str_starts_with($hash, 'anon:')) {
            return $hash;
        }

        return 'Ticket requester';
    }

    /**
     * @param array<string, mixed> $case
     */
    private function saveCase(array $case, bool $isUpdate): int
    {
        if ($this->useMemoryStorage) {
            $ticketId = (int) ($case['tickets_id'] ?? 0);
            if (!$isUpdate || empty($case['id'])) {
                $case['id'] = $this->nextMemoryId++;
            }
            $this->memoryCases[$ticketId] = $case;
            return (int) $case['id'];
        }

        global $DB;
        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists('glpi_plugin_csatpulse_recoveries')) {
            return (int) ($case['id'] ?? 0);
        }

        $row = [
            'tickets_id'            => (int) $case['tickets_id'],
            'entities_id'           => (int) $case['entities_id'],
            'groups_id'             => (int) $case['groups_id'],
            'is_vip'                => (int) $case['is_vip'],
            'anonymized'            => (int) $case['anonymized'],
            'score'                 => (int) $case['score'],
            'sentiment'             => (string) $case['sentiment'],
            'trigger_reason'        => (string) $case['trigger_reason'],
            'priority'              => (string) $case['priority'],
            'sla_hours'             => (int) $case['sla_hours'],
            'due_at'                => (string) $case['due_at'],
            'status'                => (string) $case['status'],
            'callback_payload_json' => json_encode($case['callback_payload'] ?? [], JSON_UNESCAPED_SLASHES),
            'notes'                 => (string) ($case['notes'] ?? ''),
            'date_contacted'        => $case['date_contacted'] ?? null,
            'date_resolved'         => $case['date_resolved'] ?? null,
        ];

        if ($isUpdate && !empty($case['id'])) {
            $DB->update('glpi_plugin_csatpulse_recoveries', $row, ['id' => (int) $case['id']]);
            return (int) $case['id'];
        }

        $row['date_creation'] = (string) $case['date_creation'];
        $DB->insert('glpi_plugin_csatpulse_recoveries', $row);
        return method_exists($DB, 'insertId') ? (int) $DB->insertId() : 0;
    }
}
