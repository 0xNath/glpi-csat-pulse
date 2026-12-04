<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\CommentRedactor;
use GlpiPlugin\Csatpulse\SurveyRecorder;
use GlpiPlugin\Csatpulse\SurveyToken;

$secret = '0123456789abcdef0123456789abcdef';
$now = 1764800000;
$tokenSvc = new SurveyToken($secret, 14 * 86400);

// 1. Issue and verify valid token
$tok = $tokenSvc->issue([
    'ticket_id'    => 4201,
    'entity_id'    => 3,
    'group_id'     => 11,
    'category_id'  => 9,
    'requester_id' => 77,
    'is_vip'       => true,
    'score'        => 5,
], $now);

$res = $tokenSvc->verify($tok, $now + 3600);
csat_assert($res['valid'] === true, 'Valid token verifies');
csat_assert_same(4201, $res['payload']['ticket_id'], 'ticket_id preserved');
csat_assert_same(5, $res['payload']['score'], 'score preserved');
csat_assert_same(true, $res['payload']['is_vip'], 'is_vip preserved');

// 2. Reject tampered payload or signature
[$p, $s] = explode('.', $tok);
$tamperedPayload = substr($p, 0, -1) . ($p[strlen($p) - 1] === 'A' ? 'B' : 'A') . '.' . $s;
$tamperedSig = $p . '.' . substr($s, 0, -1) . ($s[strlen($s) - 1] === 'A' ? 'B' : 'A');

csat_assert_same('invalid_signature', $tokenSvc->verify($tamperedPayload, $now)['error'], 'Tampered payload rejected');
csat_assert_same('invalid_signature', $tokenSvc->verify($tamperedSig, $now)['error'], 'Tampered signature rejected');
csat_assert_same('malformed_token', $tokenSvc->verify('not-a-valid-token', $now)['error'], 'Malformed token rejected');

// 3. Reject expired token
$expired = $tokenSvc->verify($tok, $now + (14 * 86400) + 1);
csat_assert_same(false, $expired['valid'], 'Expired token is invalid');
csat_assert_same('token_expired', $expired['error'], 'Expired token returns token_expired');

// 4. Reject out-of-bounds scores
$threw = false;
try {
    $tokenSvc->issue(['ticket_id' => 10, 'score' => 6], $now);
} catch (InvalidArgumentException) {
    $threw = true;
}
csat_assert($threw, 'Score > 5 throws InvalidArgumentException');

$threwLow = false;
try {
    $tokenSvc->issue(['ticket_id' => 10, 'score' => 0], $now);
} catch (InvalidArgumentException) {
    $threwLow = true;
}
csat_assert($threwLow, 'Score < 1 throws InvalidArgumentException');

// 5. buildRatingLinks generates 1..5 URLs sharing one nonce
$links = $tokenSvc->buildRatingLinks('https://glpi.example.org', ['ticket_id' => 500], $now);
csat_assert_same(5, count($links), 'buildRatingLinks returns 5 links');
$nonces = [];
foreach ($links as $sc => $url) {
    parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
    $v = $tokenSvc->verify((string) ($q['token'] ?? ''), $now);
    csat_assert($v['valid'], "Link for score {$sc} verifies");
    csat_assert_same($sc, $v['payload']['score'], "Link score matches {$sc}");
    $nonces[$v['payload']['nonce']] = true;
}
csat_assert_same(1, count($nonces), 'All 5 rating links share one nonce');

// 6. Replay protection vs idempotent update + RGPD anonymization
$cfgStrict = [
    'survey_token_secret'     => $secret,
    'token_ttl_days'          => 14,
    'allow_idempotent_update' => 0,
    'anonymize_requesters'    => 1,
    'anonymize_salt'          => 'rotating-rgpd-salt-123456',
];
$strictRecorder = new SurveyRecorder($cfgStrict, $tokenSvc, useMemoryStorage: true);
$first = $strictRecorder->record($tok, null, ['fast'], 'Great support!', $now);
csat_assert($first['ok'] === true && $first['updated'] === false, 'First vote succeeds');
csat_assert(str_starts_with((string) $first['record']['requester_hash'], 'anon:'), 'Requester ID hashed in RGPD mode');
csat_assert_same(69, strlen((string) $first['record']['requester_hash']), 'Anonymized hash has anon: + 64 hex chars');
csat_assert((string) $first['record']['requester_hash'] !== 'user:77', 'Raw user:77 identifier not stored');

$replay = $strictRecorder->record($tok, 4, ['clear'], 'Second try', $now + 10);
csat_assert($replay['ok'] === false, 'Replay blocked when idempotent mode is off');
csat_assert_same('token_already_used', $replay['error'], 'Replay returns token_already_used');

$cfgIdempotent = array_merge($cfgStrict, ['allow_idempotent_update' => 1]);
$idemRecorder = new SurveyRecorder($cfgIdempotent, $tokenSvc, useMemoryStorage: true);
$r1 = $idemRecorder->record($tok, 5, ['fast'], '', $now);
$r2 = $idemRecorder->record($tok, 4, ['clear'], 'Added comment', $now + 60);
csat_assert($r1['ok'] && $r2['ok'] && $r2['updated'] === true, 'Idempotent mode updates existing nonce');
csat_assert_same(4, $r2['record']['score'], 'Idempotent update stores new score');
csat_assert_same(1, count($idemRecorder->getMemoryResponses()), 'Idempotent update does not double-count');

// 7. CommentRedactor scrubs secrets & PII and fails open on external SecretGuard error
$redactor = new CommentRedactor();
$dirty = 'Contact alice@example.org or +33 6 12 34 56 78 on 10.20.30.40, password=SuperSecret99!, Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.abcdef1234567890, ghp_1234567890abcdefghij1234567890, AKIAIOSFODNN7EXAMPLE';
$clean = $redactor->scrub($dirty);
csat_assert_not_contains('alice@example.org', $clean['text'], 'Email scrubbed');
csat_assert_not_contains('10.20.30.40', $clean['text'], 'IPv4 scrubbed');
csat_assert_not_contains('SuperSecret99!', $clean['text'], 'Password scrubbed');
csat_assert_not_contains('ghp_1234567890abcdefghij1234567890', $clean['text'], 'GitHub token scrubbed');
csat_assert_not_contains('AKIAIOSFODNN7EXAMPLE', $clean['text'], 'AWS key scrubbed');
csat_assert_contains('[REDACTED_EMAIL]', $clean['text'], 'Email placeholder present');
csat_assert($clean['redacted_count'] >= 5, 'Redaction count incremented');

// External SecretGuard delegation + fail-open when throwing
$withGuard = new CommentRedactor(static fn(string $t): string => str_replace('CONFIDENTIAL-X', '[GUARD]', $t));
$guarded = $withGuard->scrub('Ticket had CONFIDENTIAL-X inside');
csat_assert($guarded['used_secret_guard'] === true, 'External SecretGuard invoked');
csat_assert_contains('[GUARD]', $guarded['text'], 'External SecretGuard output preserved');

$throwingGuard = new CommentRedactor(static function (): string {
    throw new RuntimeException('SecretGuard unavailable');
});
$failOpen = $throwingGuard->scrub('Email bob@corp.test still scrubbed');
csat_assert($failOpen['used_secret_guard'] === false, 'Throwing SecretGuard fails open');
csat_assert_not_contains('bob@corp.test', $failOpen['text'], 'Built-in redactor still runs after fail-open');

csat_test_finish('survey_token_and_redactor_test');
