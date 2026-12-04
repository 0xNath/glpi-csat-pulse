<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Manager CSAT Pulse Dashboard (Native GLPI Tabler UI)
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Csatpulse\Alert;
use GlpiPlugin\Csatpulse\CsrfHelper;
use GlpiPlugin\Csatpulse\Dashboard;

include '../../../inc/includes.php';

\Session::checkLoginUser();
if (!Dashboard::canView()) {
    \Html::displayRightError();
}

$flashMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ack_alert_id'])) {
    if (CsrfHelper::validate($_POST)) {
        $alertId = (int) $_POST['ack_alert_id'];
        if (Alert::acknowledge($alertId)) {
            $flashMessage = 'Alert #' . $alertId . ' acknowledged.';
        }
    } else {
        $flashMessage = 'Invalid CSRF token.';
    }
}

$days = isset($_GET['days']) ? max(7, min(90, (int) $_GET['days'])) : 30;
$data = Dashboard::buildViewData($days);
$metrics = $data['metrics'];
$alerts = $data['alerts'];
$recent = $data['recent_feedback'];
$csrfToken = CsrfHelper::getToken();

$esc = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

\Html::header('CSAT Pulse', $_SERVER['PHP_SELF'], 'helpdesk', Dashboard::class);
?>
<div class="container-xl csatpulse-dashboard" data-csatpulse-dashboard="1">
    <div class="page-header d-print-none mb-3">
        <div class="row align-items-center">
            <div class="col">
                <h2 class="page-title">
                    <i class="ti ti-heartbeat me-2"></i>CSAT Pulse
                </h2>
                <div class="text-secondary mt-1">
                    1-Click Ticket Satisfaction Micro-Surveys &amp; Weak-Signal Monitoring (last <?= $esc($days) ?> days)
                </div>
            </div>
            <div class="col-auto ms-auto d-flex flex-wrap gap-2">
                <a href="?days=7" class="btn btn-sm <?= $days === 7 ? 'btn-primary' : 'btn-outline-secondary' ?>">7d</a>
                <a href="?days=30" class="btn btn-sm <?= $days === 30 ? 'btn-primary' : 'btn-outline-secondary' ?>">30d</a>
                <a href="?days=90" class="btn btn-sm <?= $days === 90 ? 'btn-primary' : 'btn-outline-secondary' ?>">90d</a>
                <div class="btn-group btn-group-sm" role="group" aria-label="Board Report Exports">
                    <a href="report.php?format=md&amp;days=<?= $esc($days) ?>" class="btn btn-outline-secondary" title="Download Executive Board Report (Markdown)">
                        <i class="ti ti-file-text me-1"></i>Board MD
                    </a>
                    <a href="report.php?format=json&amp;days=<?= $esc($days) ?>" class="btn btn-outline-secondary" title="Download Executive Board Report (JSON)">
                        <i class="ti ti-braces me-1"></i>JSON
                    </a>
                    <a href="report.php?format=csv&amp;days=<?= $esc($days) ?>" class="btn btn-outline-secondary" title="Download Safe CSV Export">
                        <i class="ti ti-table-export me-1"></i>CSV
                    </a>
                </div>
                <a href="config.form.php" class="btn btn-sm btn-outline-primary">
                    <i class="ti ti-settings me-1"></i>Settings
                </a>
            </div>
        </div>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div class="alert alert-info mb-3" role="alert"><?= $esc($flashMessage) ?></div>
    <?php endif; ?>

    <!-- KPI Cards -->
    <div class="row row-deck row-cards mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">CSAT Score</div>
                    <div class="h1 mb-1 csatpulse-kpi-value" data-kpi="csat"><?= $esc(number_format((float) $metrics['csat_percent'], 1)) ?>%</div>
                    <div class="text-secondary small">
                        NPS-style: <span class="badge bg-azure-lt"><?= $esc($metrics['nps']) ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">Average Rating</div>
                    <div class="h1 mb-1 csatpulse-kpi-value" data-kpi="avg"><?= $esc(number_format((float) $metrics['average_score'], 2)) ?> / 5</div>
                    <div class="text-secondary small">
                        <?= $esc($metrics['total']) ?> responses
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">Response Rate</div>
                    <div class="h1 mb-1 csatpulse-kpi-value" data-kpi="rate">
                        <?= $metrics['response_rate'] !== null ? $esc(number_format((float) $metrics['response_rate'], 1)) . '%' : 'N/A' ?>
                    </div>
                    <div class="text-secondary small">
                        Promoters: <?= $esc($metrics['promoters']) ?> &middot; Detractors: <?= $esc($metrics['detractors']) ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">Active Weak Signals</div>
                    <div class="h1 mb-1 csatpulse-kpi-value" data-kpi="alerts"><?= $esc(count($alerts)) ?></div>
                    <div class="text-secondary small">
                        <?php if (count($alerts) > 0): ?>
                            <span class="badge bg-red-lt">Attention required</span>
                        <?php else: ?>
                            <span class="badge bg-green-lt">All clear</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row row-cards mb-4">
        <!-- Weak-Signal Alerts -->
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header">
                    <h3 class="card-title"><i class="ti ti-alert-triangle me-2"></i>Active Weak-Signal Alerts</h3>
                </div>
                <div class="list-group list-group-flush">
                    <?php if ($alerts === []): ?>
                        <div class="list-group-item text-secondary">
                            <i class="ti ti-circle-check me-1 text-green"></i>No active weak signals detected.
                        </div>
                    <?php else: ?>
                        <?php foreach ($alerts as $alert): ?>
                            <?php
                            $sev = (string) ($alert['severity'] ?? 'warning');
                            $badgeClass = $sev === 'critical' ? 'bg-red text-red-fg' : 'bg-yellow text-yellow-fg';
                            ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <span class="badge <?= $esc($badgeClass) ?> me-1"><?= $esc($sev) ?></span>
                                        <span class="badge bg-secondary-lt"><?= $esc($alert['alert_type'] ?? '') ?></span>
                                        <div class="mt-1 fw-medium"><?= $esc($alert['summary'] ?? '') ?></div>
                                        <div class="text-secondary small"><?= $esc($alert['date_creation'] ?? '') ?></div>
                                    </div>
                                    <form method="post" action="dashboard.php?days=<?= $esc($days) ?>">
                                        <input type="hidden" name="_glpi_csrf_token" value="<?= $esc($csrfToken) ?>">
                                        <input type="hidden" name="ack_alert_id" value="<?= $esc($alert['id'] ?? 0) ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Acknowledge alert">
                                            <i class="ti ti-check"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Trends Table -->
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title"><i class="ti ti-trending-up me-2"></i>7d vs 30d Trends</h3>
                    <div class="btn-group btn-group-sm" role="group" data-csatpulse-tabs="trends">
                        <button type="button" class="btn btn-primary" data-tab-target="panel-groups">Groups</button>
                        <button type="button" class="btn btn-outline-secondary" data-tab-target="panel-entities">Entities</button>
                        <button type="button" class="btn btn-outline-secondary" data-tab-target="panel-categories">Categories</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <?php
                    $panels = [
                        'panel-groups'     => ['label' => 'Group', 'rows' => $data['group_trends'], 'active' => true],
                        'panel-entities'   => ['label' => 'Entity', 'rows' => $data['entity_trends'], 'active' => false],
                        'panel-categories' => ['label' => 'Category', 'rows' => $data['category_trends'], 'active' => false],
                    ];
                    foreach ($panels as $panelId => $panel):
                    ?>
                        <table class="table table-vcenter card-table <?= $panel['active'] ? '' : 'd-none' ?>" id="<?= $esc($panelId) ?>">
                            <thead>
                                <tr>
                                    <th><?= $esc($panel['label']) ?></th>
                                    <th class="text-end">7d Avg</th>
                                    <th class="text-end">30d Avg</th>
                                    <th class="text-end">Delta</th>
                                    <th class="text-end">30d CSAT</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($panel['rows'] === []): ?>
                                    <tr><td colspan="5" class="text-secondary text-center">No trend data yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($panel['rows'] as $row): ?>
                                        <?php
                                        $delta = (float) $row['delta'];
                                        $deltaClass = $delta <= -0.8 ? 'bg-red-lt' : ($delta < 0 ? 'bg-yellow-lt' : 'bg-green-lt');
                                        $deltaPrefix = $delta > 0 ? '+' : '';
                                        ?>
                                        <tr>
                                            <td><?= $esc($panel['label']) ?> #<?= $esc($row['scope_id']) ?></td>
                                            <td class="text-end"><?= $esc(number_format((float) $row['avg_7d'], 2)) ?> (<?= $esc($row['count_7d']) ?>)</td>
                                            <td class="text-end"><?= $esc(number_format((float) $row['avg_30d'], 2)) ?> (<?= $esc($row['count_30d']) ?>)</td>
                                            <td class="text-end"><span class="badge <?= $esc($deltaClass) ?>"><?= $esc($deltaPrefix . number_format($delta, 2)) ?></span></td>
                                            <td class="text-end"><?= $esc(number_format((float) $row['csat_30d'], 1)) ?>%</td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Redacted Feedback -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="ti ti-messages me-2"></i>Recent Redacted Feedback</h3>
        </div>
        <div class="card-body">
            <?php if ($recent === []): ?>
                <div class="text-secondary">No feedback submitted yet.</div>
            <?php else: ?>
                <div class="row row-cards">
                    <?php foreach ($recent as $item): ?>
                        <?php
                        $score = (int) ($item['score'] ?? 0);
                        $sentiment = (string) ($item['sentiment'] ?? 'neutral');
                        $sentClass = match ($sentiment) {
                            'positive'          => 'bg-green-lt',
                            'urgent_escalation' => 'bg-red text-red-fg',
                            'negative'          => 'bg-orange-lt',
                            default             => 'bg-secondary-lt',
                        };
                        $themes = $item['themes'] ?? [];
                        if (is_string($themes) && $themes !== '') {
                            $decoded = json_decode($themes, true);
                            $themes = is_array($decoded) ? $decoded : [];
                        }
                        ?>
                        <div class="col-md-6">
                            <div class="card card-sm csatpulse-feedback-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div>
                                            <strong>Ticket #<?= $esc($item['tickets_id'] ?? 0) ?></strong>
                                            <?php if (!empty($item['is_vip'])): ?>
                                                <span class="badge bg-purple-lt ms-1">VIP</span>
                                            <?php endif; ?>
                                            <?php if (!empty($item['anonymized'])): ?>
                                                <span class="badge bg-azure-lt ms-1">Anonymized</span>
                                            <?php endif; ?>
                                        </div>
                                        <div>
                                            <span class="badge bg-yellow-lt me-1"><?= $esc($score) ?> / 5</span>
                                            <span class="badge <?= $esc($sentClass) ?>"><?= $esc($sentiment) ?></span>
                                        </div>
                                    </div>
                                    <?php if (!empty($item['comment_redacted'])): ?>
                                        <p class="mb-2"><?= $esc($item['comment_redacted']) ?></p>
                                    <?php else: ?>
                                        <p class="text-secondary fst-italic mb-2">No comment provided.</p>
                                    <?php endif; ?>
                                    <div class="d-flex justify-content-between align-items-center small text-secondary">
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if (is_array($themes)): ?>
                                                <?php foreach ($themes as $th): ?>
                                                    <span class="badge bg-secondary-lt"><?= $esc($th) ?></span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                        <span><?= $esc($item['date_creation'] ?? '') ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
\Html::footer();
