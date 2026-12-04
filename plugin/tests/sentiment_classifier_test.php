<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\SentimentClassifier;

$classifier = new SentimentClassifier();

// 1. Positive French response
$r1 = $classifier->classify(5, 'Merci beaucoup, intervention rapide et explication très claire !', ['fast', 'clear']);
csat_assert_same(SentimentClassifier::SENTIMENT_POSITIVE, $r1['sentiment'], 'FR 5-star positive');
csat_assert($r1['polarity'] > 0, 'Positive polarity > 0');

// 2. Negative English response with response_time + communication themes
$r2 = $classifier->classify(2, 'Too slow, I waited 3 days with no update and unclear communication.', ['slow']);
csat_assert_same(SentimentClassifier::SENTIMENT_NEGATIVE, $r2['sentiment'], 'EN 2-star negative');
csat_assert(in_array('response_time', $r2['themes'], true), 'Detected response_time theme');
csat_assert(in_array('communication', $r2['themes'], true), 'Detected communication theme');

// 3. Urgent escalation in French
$r3 = $classifier->classify(1, "C'est inacceptable, panne critique en production, je demande une escalade direction !", ['unresolved']);
csat_assert_same(SentimentClassifier::SENTIMENT_URGENT, $r3['sentiment'], 'FR urgent escalation detected');
csat_assert(in_array('workaround_only', $r3['themes'], true), 'Unresolved tag maps to workaround_only theme');

// 4. Recurrence and knowledge_gap themes
$r4 = $classifier->classify(2, 'Same issue again, third time reopened. No documentation or guide available.', ['recurring']);
csat_assert(in_array('recurrence', $r4['themes'], true), 'Detected recurrence theme');
csat_assert(in_array('knowledge_gap', $r4['themes'], true), 'Detected knowledge_gap theme');

// 5. Workaround-only in French
$r5 = $classifier->classify(3, 'Juste un contournement temporaire, pas vraiment résolu.', []);
csat_assert(in_array('workaround_only', $r5['themes'], true), 'Detected FR workaround_only theme');

// 6. Strict tag allowlist filtering
$filtered = SentimentClassifier::filterTags(['fast', '<script>alert(1)</script>', 'SLOW', 'unknown_tag', 'clear']);
csat_assert_same(['fast', 'slow', 'clear'], $filtered, 'Tag allowlist filters invalid/XSS tags');

csat_test_finish('sentiment_classifier_test');
