<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\BoardReporter;
use GlpiPlugin\Csatpulse\RecoveryWorkflow;

$now = 1765000000;
$day = 86400;

// Build synthetic 30-day dataset across 6 categories (3 improving, 3 declining)
$responses = [];

// Improving categories:
// Cat 1 (VPN): old 20d ago = 2,2,2 ; recent 2d ago = 5,5,5 (delta > 0)
foreach ([20, 19, 18] as $d) {
    $responses[] = ['tickets_id' => 1000 + $d, 'itilcategories_id' => 1, 'score' => 2, 'sentiment' => 'negative', 'themes' => ['response_time'], 'timestamp' => $now - ($d * $day), 'comment_redacted' => 'Slow VPN ticket'];
}
foreach ([3, 2, 1] as $d) {
    $responses[] = ['tickets_id' => 1100 + $d, 'itilcategories_id' => 1, 'score' => 5, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - ($d * $day), 'comment_redacted' => 'Fast fix!'];
}

// Cat 2 (Email): old = 3,3 ; recent = 5,5
foreach ([15, 14] as $d) {
    $responses[] = ['tickets_id' => 1200 + $d, 'itilcategories_id' => 2, 'score' => 3, 'sentiment' => 'neutral', 'themes' => [], 'timestamp' => $now - ($d * $day), 'comment_redacted' => 'OK'];
}
foreach ([2, 1] as $d) {
    $responses[] = ['tickets_id' => 1300 + $d, 'itilcategories_id' => 2, 'score' => 5, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - ($d * $day), 'comment_redacted' => 'Great'];
}

// Cat 3 (Hardware): old = 3,4 ; recent = 5
$responses[] = ['tickets_id' => 1401, 'itilcategories_id' => 3, 'score' => 3, 'sentiment' => 'neutral', 'themes' => [], 'timestamp' => $now - (12 * $day), 'comment_redacted' => 'Average'];
$responses[] = ['tickets_id' => 1402, 'itilcategories_id' => 3, 'score' => 4, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - (11 * $day), 'comment_redacted' => 'Good'];
$responses[] = ['tickets_id' => 1403, 'itilcategories_id' => 3, 'score' => 5, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - (1 * $day), 'comment_redacted' => 'Super'];

// Declining categories:
// Cat 4 (ERP): old = 5,5,5 ; recent = 1,1,2
foreach ([20, 19, 18] as $d) {
    $responses[] = ['tickets_id' => 2000 + $d, 'itilcategories_id' => 4, 'score' => 5, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - ($d * $day), 'comment_redacted' => 'Good'];
}
foreach ([3, 2, 1] as $d) {
    $responses[] = ['tickets_id' => 2100 + $d, 'itilcategories_id' => 4, 'score' => 1, 'sentiment' => 'urgent_escalation', 'themes' => ['recurrence', 'response_time'], 'timestamp' => $now - ($d * $day), 'comment_redacted' => '=CMD|\' /C calc\'!A0'];
}

// Cat 5 (Printers): old = 5,4 ; recent = 2,2
$responses[] = ['tickets_id' => 2201, 'itilcategories_id' => 5, 'score' => 5, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - (16 * $day), 'comment_redacted' => 'Nice'];
$responses[] = ['tickets_id' => 2202, 'itilcategories_id' => 5, 'score' => 4, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - (15 * $day), 'comment_redacted' => 'Fine'];
$responses[] = ['tickets_id' => 2203, 'itilcategories_id' => 5, 'score' => 2, 'sentiment' => 'negative', 'themes' => ['communication'], 'timestamp' => $now - (2 * $day), 'comment_redacted' => '+2+3*cmd'];
$responses[] = ['tickets_id' => 2204, 'itilcategories_id' => 5, 'score' => 2, 'sentiment' => 'negative', 'themes' => ['communication'], 'timestamp' => $now - (1 * $day), 'comment_redacted' => '@SUM(1+1)'];

// Cat 6 (Access): old = 4,4 ; recent = 3
$responses[] = ['tickets_id' => 2301, 'itilcategories_id' => 6, 'score' => 4, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - (14 * $day), 'comment_redacted' => 'OK'];
$responses[] = ['tickets_id' => 2302, 'itilcategories_id' => 6, 'score' => 4, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - (13 * $day), 'comment_redacted' => 'OK'];
$responses[] = ['tickets_id' => 2303, 'itilcategories_id' => 6, 'score' => 3, 'sentiment' => 'neutral', 'themes' => ['knowledge_gap'], 'timestamp' => $now - (1 * $day), 'comment_redacted' => '-2+3'];

$alerts = [
    ['alert_type' => 'vip_detractor', 'severity' => 'critical', 'status' => 'open'],
    ['alert_type' => 'score_drop', 'severity' => 'warning', 'status' => 'open'],
    ['alert_type' => 'negative_streak', 'severity' => 'warning', 'status' => 'acknowledged'],
];

$recoveries = [
    ['tickets_id' => 2103, 'status' => RecoveryWorkflow::STATUS_RECOVERED, 'is_vip' => 1],
    ['tickets_id' => 2102, 'status' => RecoveryWorkflow::STATUS_RECOVERED, 'is_vip' => 0],
    ['tickets_id' => 2101, 'status' => RecoveryWorkflow::STATUS_CONTACTED, 'is_vip' => 0],
    ['tickets_id' => 2203, 'status' => RecoveryWorkflow::STATUS_OPEN, 'is_vip' => 0],
];

$reporter = new BoardReporter();
$report = $reporter->buildReport($responses, $alerts, $recoveries, [
    'month'          => '2026-12',
    'surveys_sent'   => 50,
    'now'            => $now,
    'category_names' => [
        1 => 'VPN & Remote Access',
        2 => 'Messaging & Email',
        3 => 'Workstation Hardware',
        4 => '=ERP_Formula_Name',
        5 => 'Printers',
        6 => 'Identity & Access',
    ],
]);

// 1. Report structure and KPI accuracy
csat_assert_same('2026-12', $report['period']['month'], 'Report month matches');
csat_assert_same(count($responses), $report['summary']['total_responses'], 'Total responses matches');
csat_assert($report['summary']['csat_percent'] > 0.0, 'CSAT % computed');
csat_assert($report['summary']['response_rate'] !== null, 'Response rate computed when surveys_sent > 0');

// 2. Top 3 improving & declining categories
csat_assert_same(3, count($report['category_trends']['top_improving']), 'Top 3 improving categories returned');
csat_assert_same(3, count($report['category_trends']['top_declining']), 'Top 3 declining categories returned');
csat_assert_same(1, $report['category_trends']['top_improving'][0]['category_id'], 'VPN is #1 improving category');
csat_assert_same(4, $report['category_trends']['top_declining'][0]['category_id'], 'ERP is #1 declining category');

// 3. Top friction themes, weak signals & recovery conversion rate
csat_assert_same('response_time', $report['top_friction_themes'][0]['theme'], 'Top friction theme is response_time');
csat_assert_same(3, $report['weak_signals']['total'], '3 total weak-signal alerts');
csat_assert_same(2, $report['weak_signals']['open'], '2 open weak-signal alerts');
csat_assert_same(1, $report['weak_signals']['critical'], '1 critical weak-signal alert');
csat_assert_same(50.0, $report['recovery']['conversion_rate'], 'Recovery conversion rate is 50.0% (2/4)');

// 4. Markdown rendering
$md = $reporter->renderMarkdown($report);
csat_assert_contains('# Executive CSAT / NPS Board Report — 2026-12', $md, 'Markdown has title');
csat_assert_contains('## Top 3 Improving Categories', $md, 'Markdown has improving section');
csat_assert_contains('## Top 3 Declining Categories', $md, 'Markdown has declining section');
csat_assert_contains('## Top Friction Themes', $md, 'Markdown has friction themes section');
csat_assert_contains('## Weak-Signal Summary', $md, 'Markdown has weak-signal section');
csat_assert_contains('50.0%', $md, 'Markdown includes recovery conversion rate');

// 5. JSON rendering
$json = $reporter->renderJson($report);
$decoded = json_decode($json, true);
csat_assert(is_array($decoded), 'JSON output decodes cleanly');
csat_assert_same('2026-12', $decoded['period']['month'] ?? null, 'JSON preserves period.month');
csat_assert_same(50.0, (float) ($decoded['recovery']['conversion_rate'] ?? -1), 'JSON preserves recovery conversion rate');

// 6. OWASP CSV formula-injection neutralization unit checks
csat_assert_same("'=SUM(A1:A2)", BoardReporter::neutralizeCsvCell('=SUM(A1:A2)'), 'Neutralizes leading =');
csat_assert_same("'+2+3", BoardReporter::neutralizeCsvCell('+2+3'), 'Neutralizes leading +');
csat_assert_same("'-2+3", BoardReporter::neutralizeCsvCell('-2+3'), 'Neutralizes leading -');
csat_assert_same("'@SUM(1+1)", BoardReporter::neutralizeCsvCell('@SUM(1+1)'), 'Neutralizes leading @');
csat_assert_same("'\t=CMD()", BoardReporter::neutralizeCsvCell("\t=CMD()"), 'Neutralizes leading tab');
csat_assert_same("' =CMD()", BoardReporter::neutralizeCsvCell("\r=CMD()"), 'Neutralizes leading CR');
csat_assert_same("' =CMD()", BoardReporter::neutralizeCsvCell("\n=CMD()"), 'Neutralizes leading LF');
csat_assert_same("'  =1+1", BoardReporter::neutralizeCsvCell('  =1+1'), 'Neutralizes space-padded formula');
csat_assert_same('Normal text', BoardReporter::neutralizeCsvCell('Normal text'), 'Normal text left untouched');

// 7. Full CSV rendering neutralizes malicious category names and comments
$csv = $reporter->renderCsv($report, $responses);
csat_assert_contains("'=ERP_Formula_Name", $csv, 'Malicious category name neutralized in CSV');
csat_assert_contains("'=CMD|", $csv, 'Malicious =CMD comment neutralized in CSV');
csat_assert_contains("'+2+3*cmd", $csv, 'Malicious + comment neutralized in CSV');
csat_assert_contains("'@SUM(1+1)", $csv, 'Malicious @ comment neutralized in CSV');
csat_assert_contains("'-2+3", $csv, 'Malicious - comment neutralized in CSV');
csat_assert_not_contains(",=CMD|", $csv, 'Raw un-neutralized =CMD never appears in CSV');

csat_test_finish('board_reporter_test');
