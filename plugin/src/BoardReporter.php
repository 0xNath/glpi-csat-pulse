<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Executive Monthly CSAT/NPS Board Report & Safe CSV Exporter
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class BoardReporter
{
    /** @var list<string> OWASP CSV formula-injection trigger characters */
    private const CSV_DANGEROUS_PREFIXES = ['=', '+', '-', '@', "\t", "\r", "\n"];

    private PulseAnalyzer $analyzer;
    private RecoveryWorkflow $recoveryWorkflow;

    public function __construct(
        ?PulseAnalyzer $analyzer = null,
        ?RecoveryWorkflow $recoveryWorkflow = null
    ) {
        $this->analyzer = $analyzer ?? new PulseAnalyzer();
        $this->recoveryWorkflow = $recoveryWorkflow ?? new RecoveryWorkflow([], null, null, true);
    }

    /**
     * Build a structured executive monthly leadership report.
     *
     * @param list<array<string, mixed>> $responses
     * @param list<array<string, mixed>> $alerts
     * @param list<array<string, mixed>> $recoveries
     * @param array<string, mixed>       $options Keys: month (YYYY-MM), surveys_sent (int), category_names (array<int,string>), now (?int)
     * @return array<string, mixed>
     */
    public function buildReport(
        array $responses,
        array $alerts = [],
        array $recoveries = [],
        array $options = []
    ): array {
        $now = isset($options['now']) && is_int($options['now']) ? $options['now'] : time();
        $month = isset($options['month']) && is_string($options['month']) && trim($options['month']) !== ''
            ? trim($options['month'])
            : gmdate('Y-m', $now);
        $surveysSent = max(0, (int) ($options['surveys_sent'] ?? 0));
        /** @var array<int, string> $categoryNames */
        $categoryNames = isset($options['category_names']) && is_array($options['category_names'])
            ? $options['category_names']
            : [];

        $metrics = $this->analyzer->computeMetrics($responses, $surveysSent);
        $categoryTrends = $this->analyzer->computeTrends($responses, 'itilcategories_id', $now);

        $improving = [];
        $declining = [];
        foreach ($categoryTrends as $trend) {
            $catId = (int) $trend['scope_id'];
            $entry = [
                'category_id'   => $catId,
                'category_name' => $categoryNames[$catId] ?? ('Category #' . $catId),
                'avg_7d'        => (float) $trend['avg_7d'],
                'avg_30d'       => (float) $trend['avg_30d'],
                'delta'         => (float) $trend['delta'],
                'csat_30d'      => (float) $trend['csat_30d'],
                'count_7d'      => (int) $trend['count_7d'],
                'count_30d'     => (int) $trend['count_30d'],
            ];
            if ($entry['delta'] > 0.0) {
                $improving[] = $entry;
            } elseif ($entry['delta'] < 0.0) {
                $declining[] = $entry;
            }
        }

        usort($improving, static fn(array $a, array $b): int => $b['delta'] <=> $a['delta']);
        usort($declining, static fn(array $a, array $b): int => $a['delta'] <=> $b['delta']);

        $topImproving = array_slice($improving, 0, 3);
        $topDeclining = array_slice($declining, 0, 3);

        // Top friction themes with counts and share of total responses
        $totalResponses = (int) $metrics['total'];
        $frictionThemes = [];
        foreach ($metrics['top_themes'] as $theme => $count) {
            $frictionThemes[] = [
                'theme' => (string) $theme,
                'count' => (int) $count,
                'share' => $totalResponses > 0 ? round(((int) $count / $totalResponses) * 100.0, 1) : 0.0,
            ];
        }

        // Weak-signal summary
        $weakSignals = [
            'total'    => count($alerts),
            'open'     => 0,
            'critical' => 0,
            'warning'  => 0,
            'by_type'  => [],
        ];
        foreach ($alerts as $alert) {
            $status = (string) ($alert['status'] ?? 'open');
            if ($status === 'open') {
                $weakSignals['open']++;
            }
            $sev = (string) ($alert['severity'] ?? 'warning');
            if ($sev === 'critical') {
                $weakSignals['critical']++;
            } else {
                $weakSignals['warning']++;
            }
            $type = (string) ($alert['alert_type'] ?? 'unknown');
            $weakSignals['by_type'][$type] = ($weakSignals['by_type'][$type] ?? 0) + 1;
        }
        arsort($weakSignals['by_type']);

        // Service recovery conversion metrics
        $recoveryMetrics = $this->recoveryWorkflow->computeConversionMetrics($recoveries);

        return [
            'period' => [
                'month'        => $month,
                'generated_at' => gmdate('Y-m-d\TH:i:s\Z', $now),
            ],
            'summary' => [
                'total_responses' => $totalResponses,
                'surveys_sent'    => $surveysSent,
                'csat_percent'    => (float) $metrics['csat_percent'],
                'average_score'   => (float) $metrics['average_score'],
                'nps'             => (float) $metrics['nps'],
                'promoters'       => (int) $metrics['promoters'],
                'passives'        => (int) $metrics['passives'],
                'detractors'      => (int) $metrics['detractors'],
                'response_rate'   => $metrics['response_rate'],
            ],
            'category_trends' => [
                'top_improving' => $topImproving,
                'top_declining' => $topDeclining,
            ],
            'top_friction_themes' => $frictionThemes,
            'weak_signals'        => $weakSignals,
            'recovery'            => $recoveryMetrics,
        ];
    }

    /**
     * Render the executive board report as clean Markdown.
     *
     * @param array<string, mixed> $report Output of buildReport()
     */
    public function renderMarkdown(array $report): string
    {
        $period = (array) ($report['period'] ?? []);
        $summary = (array) ($report['summary'] ?? []);
        $trends = (array) ($report['category_trends'] ?? []);
        $themes = (array) ($report['top_friction_themes'] ?? []);
        $weak = (array) ($report['weak_signals'] ?? []);
        $recovery = (array) ($report['recovery'] ?? []);

        $month = (string) ($period['month'] ?? gmdate('Y-m'));
        $generated = (string) ($period['generated_at'] ?? gmdate('Y-m-d\TH:i:s\Z'));
        $responseRate = $summary['response_rate'] !== null
            ? number_format((float) $summary['response_rate'], 1) . '%'
            : 'N/A';

        $lines = [
            sprintf('# Executive CSAT / NPS Board Report — %s', $month),
            '',
            sprintf('_Generated at %s (UTC)_', $generated),
            '',
            '## Executive KPI Summary',
            '',
            '| Metric | Value |',
            '| --- | ---: |',
            sprintf('| Overall CSAT %% | %.1f%% |', (float) ($summary['csat_percent'] ?? 0.0)),
            sprintf('| Average Rating | %.2f / 5 |', (float) ($summary['average_score'] ?? 0.0)),
            sprintf('| NPS Score | %.1f |', (float) ($summary['nps'] ?? 0.0)),
            sprintf('| Response Rate | %s |', $responseRate),
            sprintf('| Total Responses | %d |', (int) ($summary['total_responses'] ?? 0)),
            sprintf(
                '| Promoters / Passives / Detractors | %d / %d / %d |',
                (int) ($summary['promoters'] ?? 0),
                (int) ($summary['passives'] ?? 0),
                (int) ($summary['detractors'] ?? 0)
            ),
            '',
            '## Top 3 Improving Categories',
            '',
        ];

        $improving = (array) ($trends['top_improving'] ?? []);
        if ($improving === []) {
            $lines[] = '_No improving category trends in this period._';
        } else {
            $lines[] = '| Category | 7d Avg | 30d Avg | Delta | 30d CSAT |';
            $lines[] = '| --- | ---: | ---: | ---: | ---: |';
            foreach ($improving as $cat) {
                $lines[] = sprintf(
                    '| %s | %.2f | %.2f | +%.2f | %.1f%% |',
                    (string) ($cat['category_name'] ?? ''),
                    (float) ($cat['avg_7d'] ?? 0.0),
                    (float) ($cat['avg_30d'] ?? 0.0),
                    (float) ($cat['delta'] ?? 0.0),
                    (float) ($cat['csat_30d'] ?? 0.0)
                );
            }
        }

        $lines[] = '';
        $lines[] = '## Top 3 Declining Categories';
        $lines[] = '';

        $declining = (array) ($trends['top_declining'] ?? []);
        if ($declining === []) {
            $lines[] = '_No declining category trends in this period._';
        } else {
            $lines[] = '| Category | 7d Avg | 30d Avg | Delta | 30d CSAT |';
            $lines[] = '| --- | ---: | ---: | ---: | ---: |';
            foreach ($declining as $cat) {
                $lines[] = sprintf(
                    '| %s | %.2f | %.2f | %.2f | %.1f%% |',
                    (string) ($cat['category_name'] ?? ''),
                    (float) ($cat['avg_7d'] ?? 0.0),
                    (float) ($cat['avg_30d'] ?? 0.0),
                    (float) ($cat['delta'] ?? 0.0),
                    (float) ($cat['csat_30d'] ?? 0.0)
                );
            }
        }

        $lines[] = '';
        $lines[] = '## Top Friction Themes';
        $lines[] = '';
        if ($themes === []) {
            $lines[] = '_No friction themes recorded._';
        } else {
            $lines[] = '| Theme | Mentions | Share |';
            $lines[] = '| --- | ---: | ---: |';
            foreach ($themes as $th) {
                $lines[] = sprintf(
                    '| %s | %d | %.1f%% |',
                    (string) ($th['theme'] ?? ''),
                    (int) ($th['count'] ?? 0),
                    (float) ($th['share'] ?? 0.0)
                );
            }
        }

        $lines[] = '';
        $lines[] = '## Weak-Signal Summary';
        $lines[] = '';
        $lines[] = sprintf(
            '- **Total alerts**: %d (Open: %d, Critical: %d, Warning: %d)',
            (int) ($weak['total'] ?? 0),
            (int) ($weak['open'] ?? 0),
            (int) ($weak['critical'] ?? 0),
            (int) ($weak['warning'] ?? 0)
        );
        $byType = (array) ($weak['by_type'] ?? []);
        foreach ($byType as $type => $cnt) {
            $lines[] = sprintf('- `%s`: %d', (string) $type, (int) $cnt);
        }

        $lines[] = '';
        $lines[] = '## Detractor Service Recovery';
        $lines[] = '';
        $lines[] = sprintf(
            '- **Total recovery cases**: %d (Open: %d, Contacted: %d, Recovered: %d, Closed: %d)',
            (int) ($recovery['total'] ?? 0),
            (int) ($recovery['open'] ?? 0),
            (int) ($recovery['contacted'] ?? 0),
            (int) ($recovery['recovered'] ?? 0),
            (int) ($recovery['closed'] ?? 0)
        );
        $lines[] = sprintf(
            '- **Recovery conversion rate**: %.1f%%',
            (float) ($recovery['conversion_rate'] ?? 0.0)
        );
        $lines[] = '';

        return implode("\n", $lines);
    }

    /**
     * Render the executive board report as pretty-printed JSON.
     *
     * @param array<string, mixed> $report Output of buildReport()
     */
    public function renderJson(array $report): string
    {
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return is_string($json) ? $json . "\n" : "{}\n";
    }

    /**
     * Render the executive board report (and optional redacted response rows) as OWASP-safe CSV.
     * Every cell is neutralized against spreadsheet formula injection (=, +, -, @, \t, \r, \n).
     *
     * @param array<string, mixed>       $report
     * @param list<array<string, mixed>> $responses Optional redacted response rows to append
     */
    public function renderCsv(array $report, array $responses = []): string
    {
        $period = (array) ($report['period'] ?? []);
        $summary = (array) ($report['summary'] ?? []);
        $trends = (array) ($report['category_trends'] ?? []);
        $themes = (array) ($report['top_friction_themes'] ?? []);
        $weak = (array) ($report['weak_signals'] ?? []);
        $recovery = (array) ($report['recovery'] ?? []);

        $rows = [];
        $rows[] = ['section', 'metric', 'value', 'detail'];

        $month = (string) ($period['month'] ?? gmdate('Y-m'));
        $rows[] = ['summary', 'month', $month, (string) ($period['generated_at'] ?? '')];
        $rows[] = ['summary', 'csat_percent', sprintf('%.1f', (float) ($summary['csat_percent'] ?? 0.0)), ''];
        $rows[] = ['summary', 'average_score', sprintf('%.2f', (float) ($summary['average_score'] ?? 0.0)), ''];
        $rows[] = ['summary', 'nps', sprintf('%.1f', (float) ($summary['nps'] ?? 0.0)), ''];
        $rows[] = [
            'summary',
            'response_rate',
            $summary['response_rate'] !== null ? sprintf('%.1f', (float) $summary['response_rate']) : 'N/A',
            sprintf('sent=%d', (int) ($summary['surveys_sent'] ?? 0)),
        ];
        $rows[] = ['summary', 'total_responses', (string) ((int) ($summary['total_responses'] ?? 0)), ''];

        foreach ((array) ($trends['top_improving'] ?? []) as $cat) {
            $rows[] = [
                'top_improving_category',
                (string) ($cat['category_name'] ?? ''),
                sprintf('%.2f', (float) ($cat['delta'] ?? 0.0)),
                sprintf('avg_7d=%.2f;avg_30d=%.2f;csat_30d=%.1f%%', (float) ($cat['avg_7d'] ?? 0.0), (float) ($cat['avg_30d'] ?? 0.0), (float) ($cat['csat_30d'] ?? 0.0)),
            ];
        }

        foreach ((array) ($trends['top_declining'] ?? []) as $cat) {
            $rows[] = [
                'top_declining_category',
                (string) ($cat['category_name'] ?? ''),
                sprintf('%.2f', (float) ($cat['delta'] ?? 0.0)),
                sprintf('avg_7d=%.2f;avg_30d=%.2f;csat_30d=%.1f%%', (float) ($cat['avg_7d'] ?? 0.0), (float) ($cat['avg_30d'] ?? 0.0), (float) ($cat['csat_30d'] ?? 0.0)),
            ];
        }

        foreach ($themes as $th) {
            $rows[] = [
                'friction_theme',
                (string) ($th['theme'] ?? ''),
                (string) ((int) ($th['count'] ?? 0)),
                sprintf('share=%.1f%%', (float) ($th['share'] ?? 0.0)),
            ];
        }

        $rows[] = [
            'weak_signals',
            'total_alerts',
            (string) ((int) ($weak['total'] ?? 0)),
            sprintf('open=%d;critical=%d;warning=%d', (int) ($weak['open'] ?? 0), (int) ($weak['critical'] ?? 0), (int) ($weak['warning'] ?? 0)),
        ];

        $rows[] = [
            'recovery',
            'conversion_rate',
            sprintf('%.1f', (float) ($recovery['conversion_rate'] ?? 0.0)),
            sprintf(
                'total=%d;open=%d;contacted=%d;recovered=%d;closed=%d',
                (int) ($recovery['total'] ?? 0),
                (int) ($recovery['open'] ?? 0),
                (int) ($recovery['contacted'] ?? 0),
                (int) ($recovery['recovered'] ?? 0),
                (int) ($recovery['closed'] ?? 0)
            ),
        ];

        foreach ($responses as $resp) {
            $rows[] = [
                'response',
                'ticket#' . (int) ($resp['tickets_id'] ?? 0),
                (string) ((int) ($resp['score'] ?? 0)),
                (string) ($resp['comment_redacted'] ?? ''),
            ];
        }

        $out = '';
        foreach ($rows as $row) {
            $encoded = [];
            foreach ($row as $cell) {
                $encoded[] = self::encodeCsvField(self::neutralizeCsvCell($cell));
            }
            $out .= implode(',', $encoded) . "\r\n";
        }

        return $out;
    }

    /**
     * OWASP CSV formula-injection neutralization:
     * Prefix any value starting with '=', '+', '-', '@', "\t", "\r", or "\n"
     * (or leading spaces followed by a formula trigger) with a single quote "'".
     */
    public static function neutralizeCsvCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str === '') {
            return '';
        }

        // Collapse embedded CR/LF inside a single cell into spaces so rows cannot be spoofed,
        // while preserving detection of leading \r or \n for prefix neutralization.
        $startsDangerous = in_array($str[0], self::CSV_DANGEROUS_PREFIXES, true);
        if (!$startsDangerous) {
            $trimmedLeft = ltrim($str, ' ');
            if ($trimmedLeft !== '' && in_array($trimmedLeft[0], ['=', '+', '-', '@'], true)) {
                $startsDangerous = true;
            }
        }

        $sanitized = str_replace(["\r\n", "\r", "\n"], ' ', $str);
        if ($startsDangerous) {
            return "'" . $sanitized;
        }

        return $sanitized;
    }

    /**
     * RFC 4180 CSV field quoting.
     */
    private static function encodeCsvField(string $value): string
    {
        if (str_contains($value, ',') || str_contains($value, '"') || str_contains($value, "\n") || str_contains($value, "\r")) {
            return '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }
}
