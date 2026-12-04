<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Public 1-Click Micro-Survey Vote Page (Strict CSP)
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Csatpulse\Config;
use GlpiPlugin\Csatpulse\SentimentClassifier;
use GlpiPlugin\Csatpulse\SurveyRecorder;
use GlpiPlugin\Csatpulse\SurveyToken;

// Load GLPI without forcing user login (authentication is via HMAC-signed token).
define('GLPI_KEEP_CSRF_TOKEN', true);
if (is_file('../../../inc/includes.php')) {
    include '../../../inc/includes.php';
} elseif (is_file(__DIR__ . '/../setup.php')) {
    require_once __DIR__ . '/../setup.php';
    plugin_csatpulse_register_autoloader();
}

// Strict Content Security Policy: zero inline scripts or styles.
if (!headers_sent()) {
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
}

$esc = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

$token = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token']) && is_string($_POST['token'])) {
    $token = trim($_POST['token']);
} elseif (isset($_GET['token']) && is_string($_GET['token'])) {
    $token = trim($_GET['token']);
}

$config = Config::get();
$result = null;
$error = null;
$currentScore = null;
$selectedTags = [];
$comment = '';
$ticketId = 0;

if ($token === '' || empty($config['survey_token_secret'])) {
    $error = 'Missing or invalid survey link.';
} else {
    $recorder = new SurveyRecorder($config);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postedScore = isset($_POST['score']) ? (int) $_POST['score'] : null;
        $postedTags = isset($_POST['tags']) && is_array($_POST['tags']) ? $_POST['tags'] : [];
        $postedComment = isset($_POST['comment']) && is_string($_POST['comment']) ? $_POST['comment'] : '';

        $result = $recorder->record($token, $postedScore, $postedTags, $postedComment);
        if (!$result['ok']) {
            $error = 'Unable to record your feedback (' . (string) $result['error'] . ').';
        } else {
            $currentScore = (int) ($result['record']['score'] ?? 0);
            $selectedTags = (array) ($result['record']['tags'] ?? []);
            $comment = (string) ($result['record']['comment_redacted'] ?? '');
            $ticketId = (int) ($result['record']['tickets_id'] ?? 0);
        }
    } else {
        // 1-click GET vote: record immediately if token includes a score.
        $tokenSvc = new SurveyToken(
            (string) $config['survey_token_secret'],
            max(1, (int) ($config['token_ttl_days'] ?? 14)) * 86400
        );
        $verified = $tokenSvc->verify($token);
        if (!$verified['valid'] || $verified['payload'] === null) {
            $error = 'This survey link is invalid or has expired.';
        } else {
            $ticketId = (int) $verified['payload']['ticket_id'];
            if ($verified['payload']['score'] !== null) {
                $result = $recorder->record($token);
                if (!$result['ok']) {
                    $error = 'Unable to record your rating (' . (string) $result['error'] . ').';
                } else {
                    $currentScore = (int) ($result['record']['score'] ?? 0);
                }
            }
        }
    }
}

$tagLabels = [
    'fast'          => 'Fast response',
    'clear'         => 'Clear explanation',
    'helpful'       => 'Helpful support',
    'slow'          => 'Too slow',
    'communication' => 'Communication gap',
    'unresolved'    => 'Still unresolved',
    'recurring'     => 'Recurring issue',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket Satisfaction Survey &mdash; CSAT Pulse</title>
    <link rel="stylesheet" href="../public/css/csatpulse.css">
</head>
<body class="csatpulse-vote-body">
    <main class="csatpulse-vote-shell">
        <div class="card csatpulse-vote-card">
            <div class="card-body">
                <div class="csatpulse-vote-header">
                    <h1 class="h3 mb-1">Ticket Satisfaction</h1>
                    <?php if ($ticketId > 0): ?>
                        <div class="text-secondary">Ticket #<?= $esc($ticketId) ?></div>
                    <?php endif; ?>
                </div>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger mt-3" role="alert">
                        <?= $esc($error) ?>
                    </div>
                <?php else: ?>
                    <?php if ($result !== null && $result['ok']): ?>
                        <div class="alert alert-success mt-3" role="status">
                            <?= $result['updated'] ? 'Your feedback has been updated. Thank you!' : 'Thank you! Your rating has been recorded.' ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="vote.php" class="mt-3" data-csatpulse-vote-form="1">
                        <input type="hidden" name="token" value="<?= $esc($token) ?>">

                        <fieldset class="mb-3 csatpulse-fieldset">
                            <legend class="form-label">Your rating (1 to 5)</legend>
                            <div class="csatpulse-stars" role="radiogroup" aria-label="Rating">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <label class="csatpulse-star-btn <?= $currentScore === $i ? 'is-selected' : '' ?>">
                                        <input
                                            type="radio"
                                            name="score"
                                            value="<?= $esc($i) ?>"
                                            <?= $currentScore === $i ? 'checked' : '' ?>
                                            required
                                        >
                                        <span><?= $esc($i) ?> &#9733;</span>
                                    </label>
                                <?php endfor; ?>
                            </div>
                        </fieldset>

                        <fieldset class="mb-3 csatpulse-fieldset">
                            <legend class="form-label">Quick tags (optional)</legend>
                            <div class="csatpulse-tags">
                                <?php foreach (SentimentClassifier::ALLOWED_TAGS as $tag): ?>
                                    <?php $checked = in_array($tag, $selectedTags, true); ?>
                                    <label class="csatpulse-tag-pill <?= $checked ? 'is-selected' : '' ?>">
                                        <input
                                            type="checkbox"
                                            name="tags[]"
                                            value="<?= $esc($tag) ?>"
                                            <?= $checked ? 'checked' : '' ?>
                                        >
                                        <span><?= $esc($tagLabels[$tag] ?? $tag) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <div class="mb-3">
                            <label for="csatpulse-comment" class="form-label">Optional comment</label>
                            <textarea
                                id="csatpulse-comment"
                                name="comment"
                                rows="3"
                                maxlength="2000"
                                class="form-control"
                                placeholder="Share what went well or what we can improve (please avoid passwords or secrets)..."
                            ><?= $esc($comment) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            Save feedback
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script src="../public/js/csatpulse.js" defer></script>
</body>
</html>
