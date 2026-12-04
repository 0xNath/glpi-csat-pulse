<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - 1-Click CSAT Micro-Surveys & Weak-Signal Pulse for GLPI
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Csatpulse\Config;
use GlpiPlugin\Csatpulse\Dashboard;

define('PLUGIN_CSATPULSE_VERSION', '0.2.0');
define('PLUGIN_CSATPULSE_MIN_GLPI', '11.0.0');
define('PLUGIN_CSATPULSE_MAX_GLPI', '12.0.99');

/**
 * Register plugin autoloader (works with or without Composer in GLPI plugins/).
 */
function plugin_csatpulse_register_autoloader(): void
{
    static $registered = false;
    if ($registered) {
        return;
    }
    $registered = true;

    spl_autoload_register(static function (string $class): void {
        $prefix = 'GlpiPlugin\\Csatpulse\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

/**
 * Init the hooks of the plugin. Fail-open so a runtime issue never breaks GLPI.
 */
function plugin_init_csatpulse(): void
{
    global $PLUGIN_HOOKS;

    try {
        plugin_csatpulse_register_autoloader();

        // Guarded for GLPI 12 where Hooks::CSRF_COMPLIANT was removed.
        if (defined(Hooks::class . '::CSRF_COMPLIANT')) {
            $PLUGIN_HOOKS[Hooks::CSRF_COMPLIANT]['csatpulse'] = true;
        }

        // Protect HMAC and webhook secrets in GLPI's secured config storage.
        $securedKey = defined(Hooks::class . '::SECURED_CONFIGS')
            ? Hooks::SECURED_CONFIGS
            : 'secured_configs';
        $PLUGIN_HOOKS[$securedKey]['csatpulse'] = [
            'survey_token_secret',
            'alert_webhook_secret',
        ];

        $PLUGIN_HOOKS['config_page']['csatpulse'] = 'front/config.form.php';

        // Register navigation menu entry under Assistance / Helpdesk when user has rights.
        if (class_exists('Session') && method_exists('Session', 'getLoginUserID')) {
            $userId = (int) \Session::getLoginUserID();
            if ($userId > 0 && Dashboard::canView()) {
                $PLUGIN_HOOKS['menu_toadd']['csatpulse'] = [
                    'helpdesk' => Dashboard::class,
                ];
            }
        }

        // Allow unauthenticated 1-click HMAC-signed survey voting on GLPI 11/12 Firewall.
        if (
            class_exists(\Glpi\Http\Firewall::class)
            && method_exists(\Glpi\Http\Firewall::class, 'addPluginStrategyForLegacyScripts')
        ) {
            \Glpi\Http\Firewall::addPluginStrategyForLegacyScripts(
                'csatpulse',
                '#^/front/vote\.php$#',
                \Glpi\Http\Firewall::STRATEGY_NO_CHECK
            );
        }

        // Static assets (strict CSP: external files only, no inline scripts or styles).
        // In GLPI 11/12, plugin public/ assets are mounted at /plugins/<key>/.
        $PLUGIN_HOOKS['add_css']['csatpulse'] = ['css/csatpulse.css'];
        $PLUGIN_HOOKS['add_javascript']['csatpulse'] = ['js/csatpulse.js'];

        // Notification / ticket resolution hook to attach 1-click survey links.
        $PLUGIN_HOOKS['item_update']['csatpulse'] = [
            'Ticket' => 'plugin_csatpulse_ticket_updated',
        ];
    } catch (\Throwable $e) {
        if (function_exists('error_log')) {
            error_log('[csatpulse] plugin_init_csatpulse failed open: ' . $e->getMessage());
        }
    }
}

/**
 * Plugin metadata for GLPI.
 *
 * @return array<string, mixed>
 */
function plugin_version_csatpulse(): array
{
    return [
        'name'         => 'CSAT Pulse',
        'version'      => PLUGIN_CSATPULSE_VERSION,
        'author'       => '0xNath',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://github.com/0xNath/glpi-csat-pulse',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_CSATPULSE_MIN_GLPI,
                'max' => PLUGIN_CSATPULSE_MAX_GLPI,
            ],
            'php'  => [
                'min' => '8.2.0',
            ],
        ],
    ];
}

/**
 * Pre-install prerequisite check.
 */
function plugin_csatpulse_check_prerequisites(): bool
{
    if (version_compare(PHP_VERSION, '8.2.0', '<')) {
        return false;
    }

    if (defined('GLPI_VERSION')) {
        if (
            version_compare(GLPI_VERSION, PLUGIN_CSATPULSE_MIN_GLPI, '<')
            || version_compare(GLPI_VERSION, PLUGIN_CSATPULSE_MAX_GLPI, '>')
        ) {
            return false;
        }
    }

    return true;
}

/**
 * Configuration check.
 */
function plugin_csatpulse_check_config(bool $verbose = false): bool
{
    plugin_csatpulse_register_autoloader();
    if ($verbose) {
        echo 'Installed / configured';
    }
    return true;
}
