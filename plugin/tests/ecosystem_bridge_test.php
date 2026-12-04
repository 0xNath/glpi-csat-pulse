<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\EcosystemBridge;

$captured = [
    'realtime'   => [],
    'wallboard'  => [],
    'chatbridge' => [],
    'siem'       => [],
    'hive'       => [],
];

$bridge = new EcosystemBridge(
    [
        'enable_realtime_bridge'  => 1,
        'enable_wallboard_bridge' => 1,
        'enable_chatbridge'       => 1,
        'enable_siem_bridge'      => 1,
        'enable_hive_enrichment'  => 1,
    ],
    [
        'realtime'   => static function (string $type, array $env) use (&$captured): void {
            $captured['realtime'][] = [$type, $env];
        },
        'wallboard'  => static function (array $feed) use (&$captured): void {
            $captured['wallboard'][] = $feed;
        },
        'chatbridge' => static function (array $msg) use (&$captured): void {
            $captured['chatbridge'][] = $msg;
        },
        'siem'       => static function (array $ev) use (&$captured): void {
            $captured['siem'][] = $ev;
        },
        'hive'       => static function (array $req) use (&$captured): array {
            $captured['hive'][] = $req;
            return ['summary' => 'Response time improved', 'kb_suggestions' => ['Add VPN reset guide']];
        },
    ]
);

// 1. glpi-realtime strips raw PII
$okRt = $bridge->pushRealtimeEvent('csat.vote', [
    'ticket_id'       => 55,
    'score'           => 5,
    'requester_email' => 'secret@example.org',
    'requester_id'    => 99,
]);
csat_assert($okRt === true, 'Realtime event pushed');
csat_assert_same(1, count($captured['realtime']), 'Realtime handler called once');
csat_assert(!isset($captured['realtime'][0][1]['data']['requester_email']), 'requester_email stripped');
csat_assert(!isset($captured['realtime'][0][1]['data']['requester_id']), 'requester_id stripped');

// 2. glpi-wallboard KPI feed
$feed = $bridge->buildWallboardFeed([
    'csat_percent'  => 88.5,
    'average_score' => 4.4,
    'nps'           => 42.0,
    'total'         => 25,
    'response_rate' => 62.5,
], 2);
csat_assert_same(88.5, $feed['csat_percent'], 'Wallboard CSAT %');
csat_assert_same(2, $feed['active_weak_signals'], 'Wallboard active weak signals');
csat_assert_same('warning', $feed['status'], 'Wallboard status is warning when alerts > 0');
csat_assert_same(1, count($captured['wallboard']), 'Wallboard handler called');

// 3. glpi-chatbridge redacted coaching alert
$okChat = $bridge->sendChatbridgeAlert([
    'alert_type'      => 'vip_detractor',
    'severity'        => 'critical',
    'scope_type'      => 'ticket',
    'scope_id'        => 88,
    'summary'         => 'VIP detractor score (1/5) on ticket #88',
    'requester_name'  => 'Jane CEO',
]);
csat_assert($okChat === true, 'Chatbridge alert sent');
csat_assert_not_contains('Jane CEO', json_encode($captured['chatbridge'][0]) ?: '', 'Requester name stripped from chatbridge');

// 4. glpi-siem-bridge audit log
$okSiem = $bridge->logSiemAudit('policy_updated', ['anonymize_requesters' => 1, 'survey_token_secret' => 'MUST_NOT_LEAK']);
csat_assert($okSiem === true, 'SIEM audit logged');
csat_assert(!isset($captured['siem'][0]['context']['survey_token_secret']), 'Secrets stripped from SIEM audit');

// 5. glpi-hive anonymized weekly digest
$hiveRes = $bridge->requestHiveWeeklySummary(
    ['User john@corp.org waited too long with password=abc12345'],
    ['response_time' => 4]
);
csat_assert(is_array($hiveRes) && $hiveRes['summary'] === 'Response time improved', 'Hive summary returned');
$sentSample = (string) ($captured['hive'][0]['samples'][0] ?? '');
csat_assert_not_contains('john@corp.org', $sentSample, 'Email scrubbed before Hive');
csat_assert_not_contains('abc12345', $sentSample, 'Password scrubbed before Hive');

// 6. Fail-open when all bridges throw exceptions
$failingBridge = new EcosystemBridge(
    [
        'enable_realtime_bridge'  => 1,
        'enable_wallboard_bridge' => 1,
        'enable_chatbridge'       => 1,
        'enable_siem_bridge'      => 1,
        'enable_hive_enrichment'  => 1,
    ],
    [
        'realtime'   => static function (): void { throw new RuntimeException('boom'); },
        'wallboard'  => static function (): void { throw new RuntimeException('boom'); },
        'chatbridge' => static function (): void { throw new RuntimeException('boom'); },
        'siem'       => static function (): void { throw new RuntimeException('boom'); },
        'hive'       => static function (): array { throw new RuntimeException('boom'); },
    ]
);
csat_assert($failingBridge->pushRealtimeEvent('csat.vote', ['score' => 5]) === false, 'Realtime fails open');
csat_assert(is_array($failingBridge->buildWallboardFeed(['csat_percent' => 90], 0)), 'Wallboard fails open and returns feed');
csat_assert($failingBridge->sendChatbridgeAlert(['summary' => 'x']) === false, 'Chatbridge fails open');
csat_assert($failingBridge->logSiemAudit('test') === false, 'SIEM fails open');
csat_assert($failingBridge->requestHiveWeeklySummary(['Slow'], ['response_time' => 1]) === null, 'Hive fails open');

csat_test_finish('ecosystem_bridge_test');
