<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Executive Monthly CSAT/NPS Board Report Exporter
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Csatpulse\Alert;
use GlpiPlugin\Csatpulse\BoardReporter;
use GlpiPlugin\Csatpulse\Config;
use GlpiPlugin\Csatpulse\Dashboard;
use GlpiPlugin\Csatpulse\PulseAnalyzer;
use GlpiPlugin\Csatpulse\RecoveryWorkflow;
use GlpiPlugin\Csatpulse\Response;

include '../../../inc/includes.php';

\Session::checkLoginUser();
if (!Dashboard::canView()) {
    \Html::displayRightError();
}

$format = isset($_GET['format']) && is_string($_GET['format']) ? strtolower(trim($_GET['format'])) : 'md';
if (!in_array($format, ['md', 'json', 'csv'], true)) {
    $format = 'md';
}

$days = isset($_GET['days']) ? max(7, min(365, (int) $_GET['days'])) : 30;
$month = isset($_GET['month']) && is_string($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) === 1
    ? $_GET['month']
    : gmdate('Y-m');

$config = Config::get();
$responses = Response::fetchRecent($days, 5000);
$alerts = Alert::fetchOpen(200);
$recoveryWorkflow = new RecoveryWorkflow($config);
$recoveries = $recoveryWorkflow->listCases(null, 1000);

$analyzer = new PulseAnalyzer(
    (int) ($config['streak_threshold'] ?? PulseAnalyzer::DEFAULT_STREAK_THRESHOLD),
    (float) ($config['drop_threshold'] ?? PulseAnalyzer::DEFAULT_DROP_THRESHOLD),
    Config::parseIdList((string) ($config['vip_entity_ids'] ?? ''))
);
$reporter = new BoardReporter($analyzer, $recoveryWorkflow);
$report = $reporter->buildReport($responses, $alerts, $recoveries, [
    'month'        => $month,
    'surveys_sent' => (int) ($config['surveys_sent_count'] ?? 0),
]);

$filename = sprintf('csat-board-report-%s.%s', $month, $format);

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    } elseif ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    } else {
        header('Content-Type: text/markdown; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
    }
}

if ($format === 'json') {
    echo $reporter->renderJson($report);
} elseif ($format === 'csv') {
    echo $reporter->renderCsv($report, $responses);
} else {
    echo $reporter->renderMarkdown($report);
}
