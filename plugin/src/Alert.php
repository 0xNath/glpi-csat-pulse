<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Weak-signal manager alert item (CommonDBTM)
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

class Alert extends \CommonDBTM
{
    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_csatpulse_alerts';
    }

    public static function getTypeName($nb = 0): string
    {
        return $nb > 1 ? 'CSAT Pulse Alerts' : 'CSAT Pulse Alert';
    }

    public static function canView(): bool
    {
        return class_exists('\\Session') && \Session::haveRight('ticket', READ);
    }

    public static function canCreate(): bool
    {
        return class_exists('\\Session') && \Session::haveRight('config', UPDATE);
    }

    /**
     * Fetch open weak-signal alerts.
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchOpen(int $limit = 50): array
    {
        global $DB;

        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists(self::getTable())) {
            return [];
        }

        $iter = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['status' => 'open'],
            'ORDER' => 'date_creation DESC',
            'LIMIT' => max(1, $limit),
        ]);

        $rows = [];
        foreach ($iter as $row) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Acknowledge/close an alert by ID.
     */
    public static function acknowledge(int $alertId): bool
    {
        global $DB;

        if ($alertId <= 0 || !isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists(self::getTable())) {
            return false;
        }

        $DB->update(
            self::getTable(),
            ['status' => 'acknowledged'],
            ['id' => $alertId]
        );
        return true;
    }
}
