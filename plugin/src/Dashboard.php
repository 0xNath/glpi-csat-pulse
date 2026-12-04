<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - GLPI menu entry & dashboard view model
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

class Dashboard extends \CommonGLPI
{
    public static function getTypeName($nb = 0): string
    {
        return 'CSAT Pulse';
    }

    public static function getMenuName(): string
    {
        return 'CSAT Pulse';
    }

    public static function getIcon(): string
    {
        return 'ti ti-heartbeat';
    }

    public static function canView(): bool
    {
        if (!class_exists('\\Session')) {
            return false;
        }
        return \Session::haveRight('ticket', READ) || \Session::haveRight('config', READ);
    }

    /**
     * @return array<string, mixed>
     */
    public static function getMenuContent(): array
    {
        if (!self::canView()) {
            return [];
        }

        $base = '/plugins/csatpulse';
        return [
            'title'   => self::getMenuName(),
            'page'    => $base . '/front/dashboard.php',
            'icon'    => self::getIcon(),
            'links'   => [
                'config' => $base . '/front/config.form.php',
            ],
        ];
    }

    /**
     * Assemble dashboard metrics, trends, active alerts, and recent redacted feedback.
     *
     * @return array<string, mixed>
     */
    public static function buildViewData(int $days = 30): array
    {
        $config = Config::get();
        $responses = Response::fetchRecent($days, 1000);
        $alerts = Alert::fetchOpen(50);

        $analyzer = new PulseAnalyzer(
            (int) ($config['streak_threshold'] ?? PulseAnalyzer::DEFAULT_STREAK_THRESHOLD),
            (float) ($config['drop_threshold'] ?? PulseAnalyzer::DEFAULT_DROP_THRESHOLD),
            Config::parseIdList((string) ($config['vip_entity_ids'] ?? ''))
        );

        $metrics = $analyzer->computeMetrics($responses, (int) ($config['surveys_sent_count'] ?? 0));
        $groupTrends = $analyzer->computeTrends($responses, 'groups_id');
        $entityTrends = $analyzer->computeTrends($responses, 'entities_id');
        $categoryTrends = $analyzer->computeTrends($responses, 'itilcategories_id');

        $bridge = new EcosystemBridge($config);
        $wallboardFeed = $bridge->buildWallboardFeed($metrics, count($alerts));

        $recoveryWorkflow = new RecoveryWorkflow($config, $bridge);
        $recoveryMetrics = $recoveryWorkflow->computeConversionMetrics();

        return [
            'metrics'          => $metrics,
            'group_trends'     => $groupTrends,
            'entity_trends'    => $entityTrends,
            'category_trends'  => $categoryTrends,
            'alerts'           => $alerts,
            'recent_feedback'  => array_slice($responses, 0, 20),
            'wallboard_feed'   => $wallboardFeed,
            'recovery_metrics' => $recoveryMetrics,
        ];
    }
}
