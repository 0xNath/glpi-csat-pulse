<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - CSAT/NPS metrics, trends & weak-signal anomaly detector
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class PulseAnalyzer
{
    public const DEFAULT_STREAK_THRESHOLD = 3;
    public const DEFAULT_DROP_THRESHOLD = 0.8;
    public const MIN_DROP_RECENT_SAMPLES = 3;
    public const MIN_DROP_BASELINE_SAMPLES = 5;

    private int $streakThreshold;
    private float $dropThreshold;

    /** @var list<int> */
    private array $vipEntityIds;

    public function __construct(
        int $streakThreshold = self::DEFAULT_STREAK_THRESHOLD,
        float $dropThreshold = self::DEFAULT_DROP_THRESHOLD,
        array $vipEntityIds = []
    ) {
        $this->streakThreshold = max(2, $streakThreshold);
        $this->dropThreshold = max(0.2, $dropThreshold);
        $this->vipEntityIds = array_values(array_map('intval', $vipEntityIds));
    }

    /**
     * Compute aggregate CSAT %, average score, NPS-style breakdown, and response rate.
     *
     * @param list<array<string, mixed>> $responses
     * @return array{
     *   total: int,
     *   average_score: float,
     *   csat_percent: float,
     *   promoters: int,
     *   passives: int,
     *   detractors: int,
     *   nps: float,
     *   response_rate: float|null,
     *   sentiment_breakdown: array<string, int>,
     *   top_themes: array<string, int>
     * }
     */
    public function computeMetrics(array $responses, int $surveysSent = 0): array
    {
        $total = count($responses);
        $sum = 0;
        $satisfied = 0;
        $promoters = 0;
        $passives = 0;
        $detractors = 0;
        $sentiments = [
            SentimentClassifier::SENTIMENT_POSITIVE => 0,
            SentimentClassifier::SENTIMENT_NEUTRAL  => 0,
            SentimentClassifier::SENTIMENT_NEGATIVE => 0,
            SentimentClassifier::SENTIMENT_URGENT   => 0,
        ];
        $themes = [];

        foreach ($responses as $r) {
            $score = (int) ($r['score'] ?? 0);
            $sum += $score;
            if ($score >= 4) {
                $satisfied++;
            }
            if ($score === 5) {
                $promoters++;
            } elseif ($score >= 3) {
                $passives++;
            } else {
                $detractors++;
            }

            $sent = (string) ($r['sentiment'] ?? SentimentClassifier::SENTIMENT_NEUTRAL);
            $sentiments[$sent] = ($sentiments[$sent] ?? 0) + 1;

            $rowThemes = $r['themes'] ?? [];
            if (is_string($rowThemes) && $rowThemes !== '') {
                $decoded = json_decode($rowThemes, true);
                $rowThemes = is_array($decoded) ? $decoded : [];
            }
            if (is_array($rowThemes)) {
                foreach ($rowThemes as $theme) {
                    if (is_string($theme) && $theme !== '') {
                        $themes[$theme] = ($themes[$theme] ?? 0) + 1;
                    }
                }
            }
        }

        arsort($themes);

        $avg = $total > 0 ? round($sum / $total, 2) : 0.0;
        $csat = $total > 0 ? round(($satisfied / $total) * 100.0, 1) : 0.0;
        $nps = $total > 0
            ? round((($promoters - $detractors) / $total) * 100.0, 1)
            : 0.0;
        $responseRate = $surveysSent > 0
            ? round(min(100.0, ($total / $surveysSent) * 100.0), 1)
            : null;

        return [
            'total'               => $total,
            'average_score'       => $avg,
            'csat_percent'        => $csat,
            'promoters'           => $promoters,
            'passives'            => $passives,
            'detractors'          => $detractors,
            'nps'                 => $nps,
            'response_rate'       => $responseRate,
            'sentiment_breakdown' => $sentiments,
            'top_themes'          => $themes,
        ];
    }

    /**
     * Compute per-scope (group, entity, or category) 7d vs 30d trends.
     *
     * @param list<array<string, mixed>> $responses
     * @return list<array{
     *   scope_type: string,
     *   scope_id: int,
     *   count_7d: int,
     *   avg_7d: float,
     *   count_30d: int,
     *   avg_30d: float,
     *   csat_30d: float,
     *   delta: float
     * }>
     */
    public function computeTrends(array $responses, string $scopeField = 'groups_id', ?int $now = null): array
    {
        $current = $now ?? time();
        $cutoff7d = $current - (7 * 86400);
        $cutoff30d = $current - (30 * 86400);

        $scopeType = match ($scopeField) {
            'entities_id'       => 'entity',
            'itilcategories_id' => 'category',
            default             => 'group',
        };

        /** @var array<int, array{s7: int, c7: int, s30: int, c30: int, sat30: int}> $buckets */
        $buckets = [];
        foreach ($responses as $r) {
            $scopeId = (int) ($r[$scopeField] ?? 0);
            if ($scopeId <= 0) {
                continue;
            }
            $ts = self::extractTimestamp($r);
            if ($ts < $cutoff30d) {
                continue;
            }
            $score = (int) ($r['score'] ?? 0);
            if (!isset($buckets[$scopeId])) {
                $buckets[$scopeId] = ['s7' => 0, 'c7' => 0, 's30' => 0, 'c30' => 0, 'sat30' => 0];
            }
            $buckets[$scopeId]['s30'] += $score;
            $buckets[$scopeId]['c30']++;
            if ($score >= 4) {
                $buckets[$scopeId]['sat30']++;
            }
            if ($ts >= $cutoff7d) {
                $buckets[$scopeId]['s7'] += $score;
                $buckets[$scopeId]['c7']++;
            }
        }

        $trends = [];
        foreach ($buckets as $scopeId => $b) {
            $avg30 = $b['c30'] > 0 ? round($b['s30'] / $b['c30'], 2) : 0.0;
            $avg7 = $b['c7'] > 0 ? round($b['s7'] / $b['c7'], 2) : 0.0;
            $csat30 = $b['c30'] > 0 ? round(($b['sat30'] / $b['c30']) * 100.0, 1) : 0.0;
            $delta = ($b['c7'] > 0 && $b['c30'] > 0) ? round($avg7 - $avg30, 2) : 0.0;

            $trends[] = [
                'scope_type' => $scopeType,
                'scope_id'   => $scopeId,
                'count_7d'   => $b['c7'],
                'avg_7d'     => $avg7,
                'count_30d'  => $b['c30'],
                'avg_30d'    => $avg30,
                'csat_30d'   => $csat30,
                'delta'      => $delta,
            ];
        }

        usort($trends, static fn(array $a, array $b): int => $a['delta'] <=> $b['delta']);
        return $trends;
    }

    /**
     * Detect weak-signal anomalies from historical responses and an optional latest response:
     *  - vip_detractor: any score <= 2 from a VIP requester or critical entity
     *  - negative_streak: >= N consecutive scores <= 2 on same group or category
     *  - score_drop: rolling 7d average drops >= threshold below 30d baseline
     *
     * @param list<array<string, mixed>> $responses
     * @param array<string, mixed>|null $latest
     * @return list<array{
     *   alert_type: string,
     *   severity: string,
     *   scope_type: string,
     *   scope_id: int,
     *   dedup_key: string,
     *   summary: string,
     *   details: array<string, mixed>
     * }>
     */
    public function detectWeakSignals(array $responses, ?array $latest = null, ?int $now = null): array
    {
        $signals = [];
        $current = $now ?? time();

        // 1. VIP detractor check on latest response
        if ($latest !== null) {
            $score = (int) ($latest['score'] ?? 0);
            $entityId = (int) ($latest['entities_id'] ?? 0);
            $isVip = !empty($latest['is_vip']) || in_array($entityId, $this->vipEntityIds, true);
            if ($isVip && $score > 0 && $score <= 2) {
                $ticketId = (int) ($latest['tickets_id'] ?? 0);
                $signals[] = [
                    'alert_type' => 'vip_detractor',
                    'severity'   => 'critical',
                    'scope_type' => 'ticket',
                    'scope_id'   => $ticketId,
                    'dedup_key'  => sprintf('vip_detractor:ticket:%d', $ticketId),
                    'summary'    => sprintf('VIP detractor score (%d/5) on ticket #%d', $score, $ticketId),
                    'details'    => [
                        'ticket_id' => $ticketId,
                        'entity_id' => $entityId,
                        'group_id'  => (int) ($latest['groups_id'] ?? 0),
                        'score'     => $score,
                        'sentiment' => (string) ($latest['sentiment'] ?? SentimentClassifier::SENTIMENT_NEGATIVE),
                    ],
                ];
            }
        }

        // 2. Negative streak per technician group and per category
        foreach (['groups_id' => 'group', 'itilcategories_id' => 'category'] as $field => $scopeType) {
            /** @var array<int, list<array<string, mixed>>> $grouped */
            $grouped = [];
            foreach ($responses as $r) {
                $id = (int) ($r[$field] ?? 0);
                if ($id > 0) {
                    $grouped[$id][] = $r;
                }
            }

            foreach ($grouped as $scopeId => $items) {
                usort($items, static fn(array $a, array $b): int => self::extractTimestamp($b) <=> self::extractTimestamp($a));
                $streak = 0;
                $ticketIds = [];
                foreach ($items as $item) {
                    $sc = (int) ($item['score'] ?? 0);
                    if ($sc > 0 && $sc <= 2) {
                        $streak++;
                        $ticketIds[] = (int) ($item['tickets_id'] ?? 0);
                    } else {
                        break;
                    }
                }

                if ($streak >= $this->streakThreshold) {
                    $signals[] = [
                        'alert_type' => 'negative_streak',
                        'severity'   => $streak >= ($this->streakThreshold + 2) ? 'critical' : 'warning',
                        'scope_type' => $scopeType,
                        'scope_id'   => $scopeId,
                        'dedup_key'  => sprintf('negative_streak:%s:%d', $scopeType, $scopeId),
                        'summary'    => sprintf(
                            '%d consecutive low CSAT scores (<=2) on %s #%d',
                            $streak,
                            $scopeType,
                            $scopeId
                        ),
                        'details'    => [
                            'streak_length' => $streak,
                            'ticket_ids'    => array_slice($ticketIds, 0, 10),
                        ],
                    ];
                }
            }
        }

        // 3. Score drop: rolling 7d average drops >= threshold below 30d baseline
        foreach (['groups_id' => 'group', 'itilcategories_id' => 'category'] as $field => $scopeType) {
            $trends = $this->computeTrends($responses, $field, $current);
            foreach ($trends as $t) {
                if (
                    $t['count_7d'] >= self::MIN_DROP_RECENT_SAMPLES
                    && $t['count_30d'] >= self::MIN_DROP_BASELINE_SAMPLES
                    && ($t['avg_30d'] - $t['avg_7d']) >= $this->dropThreshold
                ) {
                    $drop = round($t['avg_30d'] - $t['avg_7d'], 2);
                    $signals[] = [
                        'alert_type' => 'score_drop',
                        'severity'   => $drop >= 1.2 ? 'critical' : 'warning',
                        'scope_type' => $scopeType,
                        'scope_id'   => $t['scope_id'],
                        'dedup_key'  => sprintf('score_drop:%s:%d', $scopeType, $t['scope_id']),
                        'summary'    => sprintf(
                            'CSAT dropped %.2f stars on %s #%d (7d avg %.2f vs 30d %.2f)',
                            $drop,
                            $scopeType,
                            $t['scope_id'],
                            $t['avg_7d'],
                            $t['avg_30d']
                        ),
                        'details'    => [
                            'avg_7d'    => $t['avg_7d'],
                            'avg_30d'   => $t['avg_30d'],
                            'drop'      => $drop,
                            'count_7d'  => $t['count_7d'],
                            'count_30d' => $t['count_30d'],
                        ],
                    ];
                }
            }
        }

        return $signals;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function extractTimestamp(array $row): int
    {
        if (isset($row['timestamp']) && is_numeric($row['timestamp'])) {
            return (int) $row['timestamp'];
        }
        if (isset($row['date_creation']) && is_string($row['date_creation'])) {
            $ts = strtotime($row['date_creation']);
            if ($ts !== false) {
                return $ts;
            }
        }
        return 0;
    }
}
