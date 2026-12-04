<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Install, uninstall, and runtime hooks
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Csatpulse\Config;
use GlpiPlugin\Csatpulse\SurveyToken;

/**
 * Install plugin tables and default configuration.
 */
function plugin_csatpulse_install(): bool
{
    global $DB;

    try {
        plugin_csatpulse_register_autoloader();

        if (isset($DB) && is_object($DB)) {
            $charset = method_exists('DBConnection', 'getDefaultCharset')
                ? \DBConnection::getDefaultCharset()
                : 'utf8mb4';
            $collation = method_exists('DBConnection', 'getDefaultCollation')
                ? \DBConnection::getDefaultCollation()
                : 'utf8mb4_unicode_ci';

            if (!$DB->tableExists('glpi_plugin_csatpulse_responses')) {
                $query = "CREATE TABLE `glpi_plugin_csatpulse_responses` (
                    `id` int unsigned NOT NULL AUTO_INCREMENT,
                    `tickets_id` int unsigned NOT NULL DEFAULT '0',
                    `entities_id` int unsigned NOT NULL DEFAULT '0',
                    `groups_id` int unsigned NOT NULL DEFAULT '0',
                    `itilcategories_id` int unsigned NOT NULL DEFAULT '0',
                    `requester_hash` varchar(128) NOT NULL DEFAULT '',
                    `is_vip` tinyint NOT NULL DEFAULT '0',
                    `token_nonce` varchar(64) NOT NULL,
                    `score` tinyint unsigned NOT NULL,
                    `tags` text DEFAULT NULL,
                    `comment_redacted` text DEFAULT NULL,
                    `sentiment` varchar(32) NOT NULL DEFAULT 'neutral',
                    `themes` text DEFAULT NULL,
                    `anonymized` tinyint NOT NULL DEFAULT '0',
                    `date_creation` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
                    `date_mod` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `unicity_nonce` (`token_nonce`),
                    KEY `tickets_id` (`tickets_id`),
                    KEY `entities_id` (`entities_id`),
                    KEY `groups_id` (`groups_id`),
                    KEY `itilcategories_id` (`itilcategories_id`),
                    KEY `date_creation` (`date_creation`),
                    KEY `sentiment` (`sentiment`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
                $DB->doQuery($query);
            }

            if (!$DB->tableExists('glpi_plugin_csatpulse_alerts')) {
                $query = "CREATE TABLE `glpi_plugin_csatpulse_alerts` (
                    `id` int unsigned NOT NULL AUTO_INCREMENT,
                    `alert_type` varchar(48) NOT NULL,
                    `severity` varchar(24) NOT NULL DEFAULT 'warning',
                    `scope_type` varchar(32) NOT NULL DEFAULT 'global',
                    `scope_id` int unsigned NOT NULL DEFAULT '0',
                    `dedup_key` varchar(128) NOT NULL,
                    `summary` varchar(255) NOT NULL,
                    `details_json` text DEFAULT NULL,
                    `status` varchar(24) NOT NULL DEFAULT 'open',
                    `date_creation` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `dedup_key` (`dedup_key`),
                    KEY `status` (`status`),
                    KEY `date_creation` (`date_creation`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
                $DB->doQuery($query);
            }

            if (!$DB->tableExists('glpi_plugin_csatpulse_recoveries')) {
                $query = "CREATE TABLE `glpi_plugin_csatpulse_recoveries` (
                    `id` int unsigned NOT NULL AUTO_INCREMENT,
                    `tickets_id` int unsigned NOT NULL DEFAULT '0',
                    `entities_id` int unsigned NOT NULL DEFAULT '0',
                    `groups_id` int unsigned NOT NULL DEFAULT '0',
                    `is_vip` tinyint NOT NULL DEFAULT '0',
                    `anonymized` tinyint NOT NULL DEFAULT '0',
                    `score` tinyint unsigned NOT NULL DEFAULT '0',
                    `sentiment` varchar(32) NOT NULL DEFAULT 'negative',
                    `trigger_reason` varchar(48) NOT NULL DEFAULT 'detractor_score',
                    `priority` varchar(24) NOT NULL DEFAULT 'high',
                    `sla_hours` int unsigned NOT NULL DEFAULT '24',
                    `due_at` timestamp NULL DEFAULT NULL,
                    `status` varchar(24) NOT NULL DEFAULT 'open',
                    `callback_payload_json` text DEFAULT NULL,
                    `notes` text DEFAULT NULL,
                    `date_creation` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
                    `date_contacted` timestamp NULL DEFAULT NULL,
                    `date_resolved` timestamp NULL DEFAULT NULL,
                    `date_mod` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `tickets_id` (`tickets_id`),
                    KEY `status` (`status`),
                    KEY `due_at` (`due_at`),
                    KEY `date_creation` (`date_creation`)
                ) ENGINE=InnoDB DEFAULT CHARSET={$charset} COLLATE={$collation}";
                $DB->doQuery($query);
            }
        }

        Config::installDefaults();
        return true;
    } catch (\Throwable $e) {
        if (function_exists('error_log')) {
            error_log('[csatpulse] install failed: ' . $e->getMessage());
        }
        return false;
    }
}

/**
 * Uninstall plugin tables and configuration.
 */
function plugin_csatpulse_uninstall(): bool
{
    global $DB;

    try {
        plugin_csatpulse_register_autoloader();

        if (isset($DB) && is_object($DB)) {
            foreach ([
                'glpi_plugin_csatpulse_responses',
                'glpi_plugin_csatpulse_alerts',
                'glpi_plugin_csatpulse_recoveries',
            ] as $table) {
                if ($DB->tableExists($table)) {
                    $DB->doQuery("DROP TABLE `{$table}`");
                }
            }
        }

        Config::deleteAll();
        return true;
    } catch (\Throwable $e) {
        if (function_exists('error_log')) {
            error_log('[csatpulse] uninstall failed: ' . $e->getMessage());
        }
        return false;
    }
}

/**
 * Ticket update hook: track solved tickets so survey links can be prepared
 * for notifications without blocking ticket updates.
 *
 * @param mixed $item
 */
function plugin_csatpulse_ticket_updated(mixed $item): void
{
    try {
        plugin_csatpulse_register_autoloader();
        if (!is_object($item) || !isset($item->fields) || !is_array($item->fields)) {
            return;
        }

        $status = (int) ($item->fields['status'] ?? 0);
        // GLPI Ticket::SOLVED = 5, Ticket::CLOSED = 6
        if ($status !== 5 && $status !== 6) {
            return;
        }

        $config = Config::get();
        if (empty($config['enabled']) || empty($config['survey_token_secret'])) {
            return;
        }

        // Increment sent counter in config or session hook context if needed.
        // Notification templates can call SurveyToken::buildRatingLinks() directly.
        $ticketId = (int) ($item->fields['id'] ?? 0);
        if ($ticketId > 0) {
            $token = new SurveyToken(
                (string) $config['survey_token_secret'],
                (int) ($config['token_ttl_days'] ?? 14) * 86400
            );
            $links = $token->buildRatingLinks(
                (string) ($config['base_url'] ?? ''),
                [
                    'ticket_id'    => $ticketId,
                    'entity_id'    => (int) ($item->fields['entities_id'] ?? 0),
                    'group_id'     => (int) ($item->fields['groups_id'] ?? 0),
                    'category_id'  => (int) ($item->fields['itilcategories_id'] ?? 0),
                    'requester_id' => (int) ($item->fields['users_id_recipient'] ?? 0),
                    'is_vip'       => false,
                ]
            );
            $item->input['_csatpulse_links'] = $links;
        }
    } catch (\Throwable $e) {
        if (function_exists('error_log')) {
            error_log('[csatpulse] ticket_updated hook failed open: ' . $e->getMessage());
        }
    }
}
