<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - CSAT survey response item (CommonDBTM)
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

class Response extends \CommonDBTM
{
    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_csatpulse_responses';
    }

    public static function getTypeName($nb = 0): string
    {
        return $nb > 1 ? 'CSAT Responses' : 'CSAT Response';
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
     * Fetch recent responses from the database.
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchRecent(int $days = 30, int $limit = 500): array
    {
        global $DB;

        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists(self::getTable())) {
            return [];
        }

        $since = gmdate('Y-m-d H:i:s', time() - (max(1, $days) * 86400));
        $iter = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['date_creation' => ['>=', $since]],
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
     * Anonymize stored requester hashes older than $retentionDays (RGPD purge).
     */
    public static function purgeRequesterIdentifiers(int $retentionDays = 90): int
    {
        global $DB;

        if (!isset($DB) || !is_object($DB) || !method_exists($DB, 'tableExists') || !$DB->tableExists(self::getTable())) {
            return 0;
        }

        $cutoff = gmdate('Y-m-d H:i:s', time() - (max(1, $retentionDays) * 86400));
        $DB->update(
            self::getTable(),
            [
                'requester_hash' => '',
                'anonymized'     => 1,
            ],
            [
                'date_creation' => ['<', $cutoff],
                'anonymized'    => 0,
            ]
        );

        $affected = method_exists($DB, 'affectedRows') ? (int) $DB->affectedRows() : 0;
        (new EcosystemBridge())->logSiemAudit('rgpd_anonymization_purge', [
            'retention_days' => $retentionDays,
            'affected_rows'  => $affected,
        ]);

        return $affected;
    }
}
