<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Plugin configuration form (Native GLPI Tabler UI)
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Csatpulse\Config;
use GlpiPlugin\Csatpulse\CsrfHelper;
use GlpiPlugin\Csatpulse\Dashboard;
use GlpiPlugin\Csatpulse\EcosystemBridge;

include '../../../inc/includes.php';

\Session::checkRight('config', UPDATE);

$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_csatpulse_config'])) {
    if (!CsrfHelper::validate($_POST)) {
        $message = 'Invalid CSRF token.';
        $messageType = 'danger';
    } else {
        $current = Config::get();
        $updates = [
            'enabled'                 => !empty($_POST['enabled']) ? 1 : 0,
            'base_url'                => trim((string) ($_POST['base_url'] ?? '')),
            'alert_webhook_url'       => trim((string) ($_POST['alert_webhook_url'] ?? '')),
            'token_ttl_days'          => max(1, min(90, (int) ($_POST['token_ttl_days'] ?? 14))),
            'anonymize_requesters'    => !empty($_POST['anonymize_requesters']) ? 1 : 0,
            'allow_idempotent_update' => !empty($_POST['allow_idempotent_update']) ? 1 : 0,
            'streak_threshold'        => max(2, min(20, (int) ($_POST['streak_threshold'] ?? 3))),
            'drop_threshold'          => max(0.2, min(4.0, (float) ($_POST['drop_threshold'] ?? 0.8))),
            'alert_cooldown_minutes'  => max(5, min(1440, (int) ($_POST['alert_cooldown_minutes'] ?? 60))),
            'vip_entity_ids'          => trim((string) ($_POST['vip_entity_ids'] ?? '')),
            'vip_user_ids'            => trim((string) ($_POST['vip_user_ids'] ?? '')),
            'enable_realtime_bridge'  => !empty($_POST['enable_realtime_bridge']) ? 1 : 0,
            'enable_wallboard_bridge' => !empty($_POST['enable_wallboard_bridge']) ? 1 : 0,
            'enable_chatbridge'       => !empty($_POST['enable_chatbridge']) ? 1 : 0,
            'enable_siem_bridge'      => !empty($_POST['enable_siem_bridge']) ? 1 : 0,
            'enable_hive_enrichment'  => !empty($_POST['enable_hive_enrichment']) ? 1 : 0,
        ];

        // Only overwrite secrets if a new non-empty value was submitted.
        if (!empty($_POST['survey_token_secret']) && is_string($_POST['survey_token_secret'])) {
            $updates['survey_token_secret'] = trim($_POST['survey_token_secret']);
        }
        if (!empty($_POST['alert_webhook_secret']) && is_string($_POST['alert_webhook_secret'])) {
            $updates['alert_webhook_secret'] = trim($_POST['alert_webhook_secret']);
        }
        if (!empty($_POST['rotate_anonymize_salt'])) {
            $updates['anonymize_salt'] = bin2hex(random_bytes(32));
        }

        Config::set($updates);

        // Log policy change to glpi-siem-bridge (fail-open, never logs secret values).
        (new EcosystemBridge(array_merge($current, $updates)))->logSiemAudit('policy_updated', [
            'anonymize_requesters'   => $updates['anonymize_requesters'],
            'token_ttl_days'         => $updates['token_ttl_days'],
            'streak_threshold'       => $updates['streak_threshold'],
            'drop_threshold'         => $updates['drop_threshold'],
            'alert_cooldown_minutes' => $updates['alert_cooldown_minutes'],
            'rotated_salt'           => !empty($_POST['rotate_anonymize_salt']),
        ]);

        $message = 'CSAT Pulse configuration saved.';
    }
}

$cfg = Config::get();
$csrfToken = CsrfHelper::getToken();
$esc = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

\Html::header('CSAT Pulse Configuration', $_SERVER['PHP_SELF'], 'config', Dashboard::class);
?>
<div class="container-xl csatpulse-config">
    <div class="page-header d-print-none mb-3">
        <div class="row align-items-center">
            <div class="col">
                <h2 class="page-title"><i class="ti ti-settings me-2"></i>CSAT Pulse Configuration</h2>
            </div>
            <div class="col-auto">
                <a href="dashboard.php" class="btn btn-sm btn-outline-secondary">
                    <i class="ti ti-arrow-left me-1"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-<?= $esc($messageType) ?> mb-3" role="alert"><?= $esc($message) ?></div>
    <?php endif; ?>

    <form method="post" action="config.form.php" class="card">
        <input type="hidden" name="_glpi_csrf_token" value="<?= $esc($csrfToken) ?>">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="enabled" value="1" <?= !empty($cfg['enabled']) ? 'checked' : '' ?>>
                        <span class="form-check-label">Enable 1-click CSAT micro-surveys</span>
                    </label>
                </div>
                <div class="col-md-6">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="allow_idempotent_update" value="1" <?= !empty($cfg['allow_idempotent_update']) ? 'checked' : '' ?>>
                        <span class="form-check-label">Allow idempotent score/comment update on same token</span>
                    </label>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="csat-base-url">Public GLPI Base URL</label>
                    <input type="url" id="csat-base-url" name="base_url" class="form-control" value="<?= $esc($cfg['base_url']) ?>" placeholder="https://glpi.example.org">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="csat-ttl">Survey Token Expiry (days)</label>
                    <input type="number" id="csat-ttl" name="token_ttl_days" class="form-control" min="1" max="90" value="<?= $esc($cfg['token_ttl_days']) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="csat-secret">Survey HMAC Secret (leave blank to keep current)</label>
                    <input type="password" id="csat-secret" name="survey_token_secret" class="form-control" autocomplete="new-password" placeholder="<?= !empty($cfg['survey_token_secret']) ? 'Configured (secured)' : 'Not configured' ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="csat-webhook-secret">Alert Webhook HMAC Secret (leave blank to keep current)</label>
                    <input type="password" id="csat-webhook-secret" name="alert_webhook_secret" class="form-control" autocomplete="new-password" placeholder="<?= !empty($cfg['alert_webhook_secret']) ? 'Configured (secured)' : 'Optional' ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="csat-webhook-url">Alert Webhook URL (optional)</label>
                    <input type="url" id="csat-webhook-url" name="alert_webhook_url" class="form-control" value="<?= $esc($cfg['alert_webhook_url']) ?>" placeholder="https://hooks.example.org/csat">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="csat-cooldown">Alert Cooldown (minutes)</label>
                    <input type="number" id="csat-cooldown" name="alert_cooldown_minutes" class="form-control" min="5" max="1440" value="<?= $esc($cfg['alert_cooldown_minutes']) ?>">
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="csat-streak">Negative Streak Threshold</label>
                    <input type="number" id="csat-streak" name="streak_threshold" class="form-control" min="2" max="20" value="<?= $esc($cfg['streak_threshold']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="csat-drop">7d vs 30d Score Drop Threshold</label>
                    <input type="number" step="0.1" id="csat-drop" name="drop_threshold" class="form-control" min="0.2" max="4.0" value="<?= $esc($cfg['drop_threshold']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="csat-vip-entities">VIP Entity IDs (comma-separated)</label>
                    <input type="text" id="csat-vip-entities" name="vip_entity_ids" class="form-control" value="<?= $esc($cfg['vip_entity_ids']) ?>" placeholder="2,5">
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="csat-vip-users">VIP Requester User IDs (comma-separated)</label>
                    <input type="text" id="csat-vip-users" name="vip_user_ids" class="form-control" value="<?= $esc($cfg['vip_user_ids']) ?>" placeholder="12,42">
                </div>
                <div class="col-md-6 d-flex flex-column justify-content-end gap-2">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="anonymize_requesters" value="1" <?= !empty($cfg['anonymize_requesters']) ? 'checked' : '' ?>>
                        <span class="form-check-label">RGPD anonymization mode (hash requester IDs with rotating salt)</span>
                    </label>
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="rotate_anonymize_salt" value="1">
                        <span class="form-check-label">Rotate anonymization salt on save</span>
                    </label>
                </div>

                <div class="col-12"><hr class="my-2"></div>
                <div class="col-12"><h4 class="mb-2">Ecosystem Integrations (Fail-Open)</h4></div>

                <div class="col-md-4">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="enable_realtime_bridge" value="1" <?= !empty($cfg['enable_realtime_bridge']) ? 'checked' : '' ?>>
                        <span class="form-check-label">glpi-realtime live events</span>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="enable_wallboard_bridge" value="1" <?= !empty($cfg['enable_wallboard_bridge']) ? 'checked' : '' ?>>
                        <span class="form-check-label">glpi-wallboard KPI feed</span>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="enable_chatbridge" value="1" <?= !empty($cfg['enable_chatbridge']) ? 'checked' : '' ?>>
                        <span class="form-check-label">glpi-chatbridge coaching alerts</span>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="enable_siem_bridge" value="1" <?= !empty($cfg['enable_siem_bridge']) ? 'checked' : '' ?>>
                        <span class="form-check-label">glpi-siem-bridge audit log</span>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="enable_hive_enrichment" value="1" <?= !empty($cfg['enable_hive_enrichment']) ? 'checked' : '' ?>>
                        <span class="form-check-label">glpi-hive weekly anonymized digest</span>
                    </label>
                </div>
            </div>
        </div>
        <div class="card-footer text-end">
            <button type="submit" name="save_csatpulse_config" value="1" class="btn btn-primary">
                <i class="ti ti-device-floppy me-1"></i>Save Configuration
            </button>
        </div>
    </form>
</div>
<?php
\Html::footer();
