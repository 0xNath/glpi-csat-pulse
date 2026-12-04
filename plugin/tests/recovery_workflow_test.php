<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\EcosystemBridge;
use GlpiPlugin\Csatpulse\RecoveryWorkflow;
use GlpiPlugin\Csatpulse\SentimentClassifier;
use GlpiPlugin\Csatpulse\SurveyRecorder;
use GlpiPlugin\Csatpulse\SurveyToken;

$now = 1765000000;
$realtimeEvents = [];
$chatbridgeAlerts = [];
$createdTasks = [];

$config = [
    'survey_token_secret'     => 'recovery-test-secret-0123456789abcdef',
    'token_ttl_days'          => 14,
    'allow_idempotent_update' => 1,
    'anonymize_requesters'    => 0,
    'vip_entity_ids'          => '99',
    'enable_realtime_bridge'  => 1,
    'enable_chatbridge'       => 1,
    'enable_wallboard_bridge' => 0,
    'enable_siem_bridge'      => 0,
];

$bridge = new EcosystemBridge($config, [
    'realtime'   => static function (string $type, array $env) use (&$realtimeEvents): void {
        $realtimeEvents[] = ['type' => $type, 'envelope' => $env];
    },
    'chatbridge' => static function (array $msg) use (&$chatbridgeAlerts): void {
        $chatbridgeAlerts[] = $msg;
    },
]);

$taskCreator = static function (array $payload) use (&$createdTasks): int {
    $createdTasks[] = $payload;
    return count($createdTasks);
};

$workflow = new RecoveryWorkflow($config, $bridge, $taskCreator, true);

// 1. Satisfied 4-star and 5-star responses do NOT trigger recovery
$noTrigger = $workflow->evaluateAndTrigger([
    'tickets_id' => 101,
    'score'      => 5,
    'sentiment'  => SentimentClassifier::SENTIMENT_POSITIVE,
], $now);
csat_assert_same(null, $noTrigger, '5-star positive vote does not trigger recovery');

// 2. Standard detractor (score <= 2) triggers 24h SLA recovery
$stdCase = $workflow->evaluateAndTrigger([
    'tickets_id'       => 201,
    'entities_id'      => 1,
    'groups_id'        => 10,
    'is_vip'           => 0,
    'anonymized'       => 0,
    'requester_name'   => 'Alice Martin',
    'score'            => 2,
    'sentiment'        => SentimentClassifier::SENTIMENT_NEGATIVE,
    'themes'           => ['response_time'],
    'comment_redacted' => 'Waited two days without update.',
], $now);

csat_assert($stdCase !== null, '2-star detractor triggers recovery case');
csat_assert_same(RecoveryWorkflow::STANDARD_SLA_HOURS, $stdCase['sla_hours'], 'Standard detractor gets 24h SLA');
csat_assert_same($now + (24 * 3600), $stdCase['due_timestamp'], 'Standard due timestamp is +24h');
csat_assert_same(RecoveryWorkflow::STATUS_OPEN, $stdCase['status'], 'Initial recovery status is open');
csat_assert_same('high', $stdCase['priority'], 'Standard detractor priority is high');
csat_assert_same('Alice Martin', $stdCase['callback_payload']['requester_display'], 'Non-anonymized case shows requester display');
csat_assert_same(1, count($createdTasks), 'Task creator callback invoked');
csat_assert_same(1, count($realtimeEvents), 'glpi-realtime recovery event emitted');
csat_assert_same('csat.recovery.triggered', $realtimeEvents[0]['type'], 'Realtime event type is csat.recovery.triggered');
csat_assert_same(1, count($chatbridgeAlerts), 'glpi-chatbridge coaching alert emitted');

// 3. VIP detractor triggers 4h SLA critical recovery AND respects RGPD anonymization
$vipCase = $workflow->evaluateAndTrigger([
    'tickets_id'       => 202,
    'entities_id'      => 99, // VIP entity
    'groups_id'        => 12,
    'is_vip'           => 1,
    'anonymized'       => 1,
    'requester_name'   => 'VIP Secret Executive',
    'requester_email'  => 'ceo@example.com',
    'score'            => 1,
    'sentiment'        => SentimentClassifier::SENTIMENT_URGENT,
    'themes'           => ['workaround_only'],
    'comment_redacted' => 'Production outage unacceptable.',
], $now);

csat_assert($vipCase !== null, 'VIP detractor triggers recovery case');
csat_assert_same(RecoveryWorkflow::VIP_SLA_HOURS, $vipCase['sla_hours'], 'VIP detractor gets 4h SLA');
csat_assert_same($now + (4 * 3600), $vipCase['due_timestamp'], 'VIP due timestamp is +4h');
csat_assert_same('critical', $vipCase['priority'], 'VIP detractor priority is critical');
csat_assert_same(1, $vipCase['anonymized'], 'Anonymized flag preserved');
csat_assert_same(
    RecoveryWorkflow::ANONYMOUS_LABEL,
    $vipCase['callback_payload']['requester_display'],
    'Anonymized callback payload hides requester name'
);
$vipJson = json_encode($vipCase);
csat_assert_not_contains('VIP Secret Executive', (string) $vipJson, 'Requester name never leaks when anonymized');
csat_assert_not_contains('ceo@example.com', (string) $vipJson, 'Requester email never leaks when anonymized');
$lastChatJson = json_encode($chatbridgeAlerts[count($chatbridgeAlerts) - 1]);
csat_assert_not_contains('VIP Secret Executive', (string) $lastChatJson, 'Chatbridge alert never leaks anonymized requester');

// 4. Urgent escalation triggers recovery even with 3-star score
$urgentCase = $workflow->evaluateAndTrigger([
    'tickets_id' => 203,
    'entities_id' => 1,
    'score'      => 3,
    'sentiment'  => SentimentClassifier::SENTIMENT_URGENT,
], $now);
csat_assert($urgentCase !== null, 'urgent_escalation sentiment triggers recovery even at score 3');
csat_assert_same('urgent_escalation', $urgentCase['trigger_reason'], 'Trigger reason recorded as urgent_escalation');

// 5. Status lifecycle transitions: open -> contacted -> recovered -> closed
$t1 = $workflow->transitionStatus(201, RecoveryWorkflow::STATUS_CONTACTED, 'Called requester, token=sk-secret12345678901234567890', $now + 1800);
csat_assert($t1['ok'], 'Transition open -> contacted succeeds');
csat_assert_same(RecoveryWorkflow::STATUS_CONTACTED, $t1['case']['status'], 'Status updated to contacted');
csat_assert($t1['case']['date_contacted'] !== null, 'date_contacted recorded');
csat_assert_not_contains('sk-secret12345678901234567890', (string) $t1['case']['notes'], 'Notes scrubbed of secrets');

$t2 = $workflow->transitionStatus(201, RecoveryWorkflow::STATUS_RECOVERED, 'Issue permanently fixed', $now + 3600);
csat_assert($t2['ok'], 'Transition contacted -> recovered succeeds');
csat_assert_same(RecoveryWorkflow::STATUS_RECOVERED, $t2['case']['status'], 'Status updated to recovered');

$t3 = $workflow->transitionStatus(202, RecoveryWorkflow::STATUS_CLOSED, 'Closed after review', $now + 3600);
csat_assert($t3['ok'], 'Transition open -> closed succeeds');

// Invalid transition from closed -> open must be rejected
$bad = $workflow->transitionStatus(202, RecoveryWorkflow::STATUS_OPEN);
csat_assert(!$bad['ok'], 'Closed case cannot reopen');
csat_assert_contains('invalid_transition', (string) $bad['error'], 'Invalid transition error reported');

// 6. Conversion metrics
$conv = $workflow->computeConversionMetrics();
csat_assert_same(3, $conv['total'], '3 total recovery cases');
csat_assert_same(1, $conv['open'], '1 open case');
csat_assert_same(1, $conv['recovered'], '1 recovered case');
csat_assert_same(1, $conv['closed'], '1 closed case');
csat_assert_same(33.3, $conv['conversion_rate'], 'Conversion rate is 33.3% (1/3)');

// 7. End-to-end integration with SurveyRecorder
$tokenSvc = new SurveyToken($config['survey_token_secret'], 14 * 86400);
$tok = $tokenSvc->issue(['ticket_id' => 555, 'entity_id' => 99, 'score' => 1], $now);
$recorder = new SurveyRecorder($config, $tokenSvc, null, null, null, null, $bridge, true);
$recRes = $recorder->record($tok, null, ['unresolved'], 'Critical outage!', $now);
csat_assert($recRes['ok'], 'SurveyRecorder records vote');
csat_assert(is_array($recRes['recovery']), 'SurveyRecorder automatically triggers RecoveryWorkflow for detractor');
csat_assert_same(4, $recRes['recovery']['sla_hours'], 'VIP entity ticket gets 4h SLA via SurveyRecorder');

// 8. Fail-open behavior when bridges or taskCreator throw
$brokenBridge = new EcosystemBridge($config, [
    'realtime'   => static function (): void {
        throw new RuntimeException('realtime down');
    },
    'chatbridge' => static function (): void {
        throw new RuntimeException('chatbridge down');
    },
]);
$brokenTask = static function (): void {
    throw new RuntimeException('task creator down');
};
$resilient = new RecoveryWorkflow($config, $brokenBridge, $brokenTask, true);
$resCase = $resilient->evaluateAndTrigger(['tickets_id' => 777, 'score' => 1, 'sentiment' => 'negative'], $now);
csat_assert($resCase !== null && $resCase['status'] === 'open', 'RecoveryWorkflow fails open when bridges/taskCreator throw');

csat_test_finish('recovery_workflow_test');
