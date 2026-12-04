<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\AlertDispatcher;
use GlpiPlugin\Csatpulse\EcosystemBridge;
use GlpiPlugin\Csatpulse\PulseAnalyzer;

$now = 1764800000;
$analyzer = new PulseAnalyzer(streakThreshold: 3, dropThreshold: 0.8, vipEntityIds: [99]);

// 1. Metrics computation (CSAT %, avg, NPS, response rate)
$sample = [
    ['tickets_id' => 1, 'groups_id' => 10, 'entities_id' => 1, 'itilcategories_id' => 5, 'score' => 5, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - 1000],
    ['tickets_id' => 2, 'groups_id' => 10, 'entities_id' => 1, 'itilcategories_id' => 5, 'score' => 4, 'sentiment' => 'positive', 'themes' => [], 'timestamp' => $now - 900],
    ['tickets_id' => 3, 'groups_id' => 10, 'entities_id' => 1, 'itilcategories_id' => 5, 'score' => 3, 'sentiment' => 'neutral', 'themes' => ['response_time'], 'timestamp' => $now - 800],
    ['tickets_id' => 4, 'groups_id' => 10, 'entities_id' => 1, 'itilcategories_id' => 5, 'score' => 1, 'sentiment' => 'negative', 'themes' => ['response_time', 'recurrence'], 'timestamp' => $now - 700],
];
$metrics = $analyzer->computeMetrics($sample, surveysSent: 10);
csat_assert_same(4, $metrics['total'], 'Total responses = 4');
csat_assert_same(3.25, $metrics['average_score'], 'Average score = 3.25');
csat_assert_same(50.0, $metrics['csat_percent'], 'CSAT % = 50.0 (2 of 4 >= 4)');
csat_assert_same(1, $metrics['promoters'], 'Promoters = 1');
csat_assert_same(1, $metrics['detractors'], 'Detractors = 1');
csat_assert_same(0.0, $metrics['nps'], 'NPS = 0.0');
csat_assert_same(40.0, $metrics['response_rate'], 'Response rate = 40.0%');
csat_assert_same(2, $metrics['top_themes']['response_time'], 'Top theme response_time = 2');

// 2. Weak signals: VIP detractor + negative streak (3 consecutive <=2 on group 20) + 7d vs 30d drop
$history = [];
// Baseline (10-25 days ago) on group 20: six 5-star ratings
for ($i = 0; $i < 6; $i++) {
    $history[] = [
        'tickets_id'        => 100 + $i,
        'groups_id'         => 20,
        'entities_id'       => 1,
        'itilcategories_id' => 7,
        'score'             => 5,
        'sentiment'         => 'positive',
        'timestamp'         => $now - ((15 + $i) * 86400),
    ];
}
// Recent (last 3 days) on group 20: three consecutive <= 2 ratings
$history[] = ['tickets_id' => 201, 'groups_id' => 20, 'entities_id' => 1, 'itilcategories_id' => 7, 'score' => 2, 'sentiment' => 'negative', 'timestamp' => $now - 3600 * 10];
$history[] = ['tickets_id' => 202, 'groups_id' => 20, 'entities_id' => 1, 'itilcategories_id' => 7, 'score' => 1, 'sentiment' => 'negative', 'timestamp' => $now - 3600 * 5];
$latestVip = ['tickets_id' => 203, 'groups_id' => 20, 'entities_id' => 99, 'itilcategories_id' => 7, 'score' => 1, 'is_vip' => 0, 'sentiment' => 'urgent_escalation', 'timestamp' => $now - 60];
$history[] = $latestVip;

$signals = $analyzer->detectWeakSignals($history, $latestVip, $now);
$types = array_column($signals, 'alert_type');
csat_assert(in_array('vip_detractor', $types, true), 'VIP detractor signal detected via VIP entity ID 99');
csat_assert(in_array('negative_streak', $types, true), 'Negative streak signal detected');
csat_assert(in_array('score_drop', $types, true), '7d vs 30d score drop signal detected');

// 3. AlertDispatcher cooldown deduplication + HMAC-signed webhook
$webhookCalls = [];
$webhookSecret = 'webhook-secret-9876543210';
$dispatcher = new AlertDispatcher(
    [
        'alert_cooldown_minutes' => 60,
        'alert_webhook_url'      => 'https://hooks.example.org/csat',
        'alert_webhook_secret'   => $webhookSecret,
        'enable_realtime_bridge' => 0,
        'enable_chatbridge'      => 0,
    ],
    new EcosystemBridge(['enable_realtime_bridge' => 0, 'enable_chatbridge' => 0]),
    persistCallback: static fn(array $a): int => 101,
    httpSender: static function (string $url, string $body, array $headers) use (&$webhookCalls): bool {
        $webhookCalls[] = ['url' => $url, 'body' => $body, 'headers' => $headers];
        return true;
    }
);

$firstDispatch = $dispatcher->dispatch($signals, $now);
csat_assert(count($firstDispatch['dispatched']) === count($signals), 'All initial signals dispatched');
csat_assert_same(0, count($firstDispatch['suppressed']), 'None suppressed on first dispatch');

// Verify webhook HMAC signature
csat_assert(count($webhookCalls) === count($signals), 'Webhook called for each dispatched alert');
$firstHook = $webhookCalls[0];
$expectedSig = 'X-CsatPulse-Signature: sha256=' . hash_hmac('sha256', $now . '.' . $firstHook['body'], $webhookSecret);
csat_assert(in_array($expectedSig, $firstHook['headers'], true), 'Webhook HMAC signature matches');

// Re-dispatch 10 minutes later -> all suppressed by 60-minute cooldown
$secondDispatch = $dispatcher->dispatch($signals, $now + 600);
csat_assert_same(0, count($secondDispatch['dispatched']), 'Duplicate alerts suppressed during cooldown');
csat_assert_same(count($signals), count($secondDispatch['suppressed']), 'All signals in suppressed list');

// Re-dispatch 61 minutes later -> cooldown expired, dispatched again
$thirdDispatch = $dispatcher->dispatch($signals, $now + 3660);
csat_assert_same(count($signals), count($thirdDispatch['dispatched']), 'Signals dispatch again after cooldown expires');

csat_test_finish('pulse_analyzer_and_alerts_test');
