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
use GlpiPlugin\Csatpulse\SurveyI18n;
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

$explicitLang = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lang']) && is_string($_POST['lang'])) {
    $explicitLang = $_POST['lang'];
} elseif (isset($_GET['lang']) && is_string($_GET['lang'])) {
    $explicitLang = $_GET['lang'];
}
$glpiLang = (isset($_SESSION['glpilanguage']) && is_string($_SESSION['glpilanguage']))
    ? $_SESSION['glpilanguage']
    : null;
$acceptLang = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) && is_string($_SERVER['HTTP_ACCEPT_LANGUAGE'])
    ? $_SERVER['HTTP_ACCEPT_LANGUAGE']
    : null;
$locale = SurveyI18n::resolveLocale($explicitLang, $acceptLang, $glpiLang);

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
    $error = SurveyI18n::t('error_missing_token', $locale);
} else {
    $recorder = new SurveyRecorder($config);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $postedScore = isset($_POST['score']) ? (int) $_POST['score'] : null;
        $postedTags = isset($_POST['tags']) && is_array($_POST['tags']) ? $_POST['tags'] : [];
        $postedComment = isset($_POST['comment']) && is_string($_POST['comment']) ? $_POST['comment'] : '';

        $result = $recorder->record($token, $postedScore, $postedTags, $postedComment);
        if (!$result['ok']) {
            $error = SurveyI18n::errorMessage((string) $result['error'], $locale);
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
            $error = SurveyI18n::t('error_invalid_or_expired', $locale);
        } else {
            $ticketId = (int) $verified['payload']['ticket_id'];
            if ($verified['payload']['score'] !== null) {
                $result = $recorder->record($token);
                if (!$result['ok']) {
                    $error = SurveyI18n::errorMessage((string) $result['error'], $locale);
                } else {
                    $currentScore = (int) ($result['record']['score'] ?? 0);
                }
            }
        }
    }
}

$locales = SurveyI18n::supportedLocales();
?>
<!DOCTYPE html>
<html lang="<?= $esc(SurveyI18n::htmlLang($locale)) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $esc(SurveyI18n::t('page_title', $locale)) ?></title>
    <link rel="stylesheet" href="../css/csatpulse.css">
</head>
<body class="csatpulse-vote-body">
    <main class="csatpulse-vote-shell">
        <nav class="csatpulse-lang-bar" aria-label="<?= $esc(SurveyI18n::t('language_label', $locale)) ?>">
            <?php foreach ($locales as $code => $label): ?>
                <?php
                $href = 'vote.php?lang=' . rawurlencode($code);
                if ($token !== '') {
                    $href .= '&token=' . rawurlencode($token);
                }
                ?>
                <a
                    href="<?= $esc($href) ?>"
                    class="csatpulse-lang-link <?= $locale === $code ? 'is-active' : '' ?>"
                    lang="<?= $esc(SurveyI18n::htmlLang($code)) ?>"
                ><?= $esc($label) ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="card csatpulse-vote-card">
            <div class="card-body">
                <div class="csatpulse-vote-header">
                    <h1 class="h3 mb-1"><?= $esc(SurveyI18n::t('heading', $locale)) ?></h1>
                    <?php if ($ticketId > 0): ?>
                        <div class="text-secondary"><?= $esc(SurveyI18n::t('ticket_label', $locale, [$ticketId])) ?></div>
                    <?php endif; ?>
                </div>

                <?php if ($error !== null): ?>
                    <div class="alert alert-danger mt-3" role="alert">
                        <?= $esc($error) ?>
                    </div>
                <?php else: ?>
                    <?php if ($result !== null && $result['ok']): ?>
                        <div class="alert alert-success mt-3" role="status">
                            <?= $esc(SurveyI18n::t($result['updated'] ? 'thank_you_updated' : 'thank_you_recorded', $locale)) ?>
                        </div>
                    <?php endif; ?>

                    <form method="post" action="vote.php" class="mt-3" data-csatpulse-vote-form="1">
                        <input type="hidden" name="token" value="<?= $esc($token) ?>">
                        <input type="hidden" name="lang" value="<?= $esc($locale) ?>">

                        <fieldset class="mb-3 csatpulse-fieldset">
                            <legend class="form-label"><?= $esc(SurveyI18n::t('rating_legend', $locale)) ?></legend>
                            <div class="csatpulse-stars" role="radiogroup" aria-label="<?= $esc(SurveyI18n::t('rating_aria_label', $locale)) ?>">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <?php $ratingText = SurveyI18n::ratingLabel($i, $locale); ?>
                                    <label
                                        class="csatpulse-star-btn <?= $currentScore === $i ? 'is-selected' : '' ?>"
                                        title="<?= $esc($ratingText) ?>"
                                    >
                                        <input
                                            type="radio"
                                            name="score"
                                            value="<?= $esc($i) ?>"
                                            aria-label="<?= $esc($i . ' - ' . $ratingText) ?>"
                                            <?= $currentScore === $i ? 'checked' : '' ?>
                                            required
                                        >
                                        <span class="csatpulse-star-num"><?= $esc($i) ?> &#9733;</span>
                                        <span class="csatpulse-star-label"><?= $esc($ratingText) ?></span>
                                    </label>
                                <?php endfor; ?>
                            </div>
                        </fieldset>

                        <fieldset class="mb-3 csatpulse-fieldset">
                            <legend class="form-label"><?= $esc(SurveyI18n::t('tags_legend', $locale)) ?></legend>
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
                                        <span><?= $esc(SurveyI18n::tagLabel($tag, $locale)) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>

                        <div class="mb-3">
                            <label for="csatpulse-comment" class="form-label"><?= $esc(SurveyI18n::t('comment_label', $locale)) ?></label>
                            <textarea
                                id="csatpulse-comment"
                                name="comment"
                                rows="3"
                                maxlength="2000"
                                class="form-control"
                                placeholder="<?= $esc(SurveyI18n::t('comment_placeholder', $locale)) ?>"
                            ><?= $esc($comment) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            <?= $esc(SurveyI18n::t('submit_button', $locale)) ?>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </main>
    <script src="../js/csatpulse.js" defer></script>
</body>
</html>
