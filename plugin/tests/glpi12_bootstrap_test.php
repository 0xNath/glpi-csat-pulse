<?php

declare(strict_types=1);

/**
 * GLPI 12 bootstrap & runtime regression test:
 * - Hooks::CSRF_COMPLIANT is intentionally UNDEFINED (removed in GLPI 12).
 * - Hooks::SECURED_CONFIGS registers survey_token_secret and alert_webhook_secret.
 * - CommonDBTM subclasses do NOT redeclare $rightname.
 * - Strict CSP check on all front/*.php pages (zero inline <script>/<style> or onclick=).
 */

namespace Glpi\Plugin {
    if (!class_exists(Hooks::class)) {
        final class Hooks
        {
            // Intentionally omit CSRF_COMPLIANT to simulate GLPI 12.0.2!
            public const SECURED_CONFIGS = 'secured_configs';
        }
    }
}

namespace {
    if (!defined('READ')) {
        define('READ', 1);
    }
    if (!defined('UPDATE')) {
        define('UPDATE', 2);
    }
    if (!defined('GLPI_VERSION')) {
        define('GLPI_VERSION', '12.0.2');
    }

    if (!class_exists('CommonGLPI')) {
        class CommonGLPI {}
    }
    if (!class_exists('CommonDBTM')) {
        class CommonDBTM
        {
            public static $rightname = '';
        }
    }
    if (!class_exists('Session')) {
        class Session
        {
            public static function getLoginUserID(): int
            {
                return 7;
            }
            public static function haveRight(string $module, int $right): bool
            {
                return true;
            }
            public static function validateCSRF(array $data): bool
            {
                return ($data['_glpi_csrf_token'] ?? '') === 'valid-glpi12-token';
            }
            public static function getNewCSRFToken(): string
            {
                return 'valid-glpi12-token';
            }
        }
    }

    if (!class_exists('Config', false)) {
        final class Config
        {
            /** @var array<string, array<string, mixed>> */
            public static array $store = [];

            /** @return array<string, mixed> */
            public static function getConfigurationValues(string $context): array
            {
                return self::$store[$context] ?? [];
            }

            /** @param array<string, mixed> $values */
            public static function setConfigurationValues(string $context, array $values): void
            {
                self::$store[$context] = array_merge(self::$store[$context] ?? [], $values);
            }
        }
    }
    if (!class_exists('GLPIKey', false)) {
        final class GLPIKey
        {
            public function decrypt(?string $value): ?string
            {
                if ($value === null || $value === '') {
                    return $value;
                }
                return str_starts_with($value, 'ENC:') ? substr($value, 4) : '';
            }
        }
    }

    require_once __DIR__ . '/bootstrap.php';

    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS = [];

    // 1. plugin_init_csatpulse() must succeed with Hooks::CSRF_COMPLIANT undefined
    csat_assert(!defined(\Glpi\Plugin\Hooks::class . '::CSRF_COMPLIANT'), 'CSRF_COMPLIANT is undefined in GLPI 12 stub');
    plugin_init_csatpulse();

    csat_assert(
        isset($PLUGIN_HOOKS['secured_configs']['csatpulse']),
        'Hooks::SECURED_CONFIGS registered for csatpulse'
    );
    csat_assert_same(
        ['survey_token_secret', 'alert_webhook_secret'],
        $PLUGIN_HOOKS['secured_configs']['csatpulse'],
        'Both HMAC secrets registered in SECURED_CONFIGS'
    );
    csat_assert(
        isset($PLUGIN_HOOKS['menu_toadd']['csatpulse']['helpdesk']),
        'Dashboard menu registered under helpdesk'
    );
    csat_assert_same(
        'front/config.form.php',
        $PLUGIN_HOOKS['config_page']['csatpulse'] ?? null,
        'Config page hook registered'
    );

    // 2. Version metadata & prerequisites on GLPI 12.0.2
    $version = plugin_version_csatpulse();
    csat_assert_same('11.0.0', $version['requirements']['glpi']['min'], 'Min GLPI is 11.0.0');
    csat_assert_same('12.0.99', $version['requirements']['glpi']['max'], 'Max GLPI is 12.0.99');
    csat_assert_same('8.2.0', $version['requirements']['php']['min'], 'Min PHP is 8.2.0');
    csat_assert_same('GPL-3.0-or-later', $version['license'], 'License is GPL-3.0-or-later');
    csat_assert(plugin_csatpulse_check_prerequisites(), 'Prerequisites pass on GLPI 12.0.2 and PHP >= 8.2');

    // 3. CommonDBTM subclasses MUST NOT redeclare $rightname
    foreach ([\GlpiPlugin\Csatpulse\Response::class, \GlpiPlugin\Csatpulse\Alert::class] as $cls) {
        $ref = new ReflectionClass($cls);
        $prop = $ref->getProperty('rightname');
        csat_assert_same(
            'CommonDBTM',
            $prop->getDeclaringClass()->getName(),
            "{$cls} must not redeclare \$rightname"
        );
        csat_assert($cls::canView(), "{$cls}::canView() works");
        csat_assert($cls::canCreate(), "{$cls}::canCreate() works");
    }

    // 4. CsrfHelper works cleanly on GLPI 12
    $tok = \GlpiPlugin\Csatpulse\CsrfHelper::getToken();
    csat_assert_same('valid-glpi12-token', $tok, 'CsrfHelper returns GLPI token');
    csat_assert(
        \GlpiPlugin\Csatpulse\CsrfHelper::validate(['_glpi_csrf_token' => $tok]),
        'CsrfHelper validates valid token'
    );
    csat_assert(
        !\GlpiPlugin\Csatpulse\CsrfHelper::validate(['_glpi_csrf_token' => 'wrong']),
        'CsrfHelper rejects invalid token'
    );

    // 5. Strict CSP static check on front/*.php
    $frontFiles = glob(__DIR__ . '/../front/*.php') ?: [];
    csat_assert(count($frontFiles) >= 3, 'At least 3 front PHP views exist');
    foreach ($frontFiles as $file) {
        $src = (string) file_get_contents($file);
        $base = basename($file);
        csat_assert(preg_match('/<script\b(?![^>]*\bsrc=)/i', $src) !== 1, "{$base} has no inline <script>");
        csat_assert(preg_match('/<style\b/i', $src) !== 1, "{$base} has no inline <style>");
        csat_assert(preg_match('/\bon(?:click|change|submit|load)\s*=/i', $src) !== 1, "{$base} has no inline event handlers");
    }

    // 6. Config::get() transparently decrypts SECURED_CONFIGS via GLPIKey and falls back on plaintext
    \GlpiPlugin\Csatpulse\Config::useMemoryStore(null);
    \Config::setConfigurationValues(\GlpiPlugin\Csatpulse\Config::CONTEXT, [
        'survey_token_secret'  => 'ENC:real-survey-hmac-secret',
        'alert_webhook_secret' => 'plaintext-webhook-secret',
        'base_url'             => 'https://glpi.example.org',
    ]);
    $loadedCfg = \GlpiPlugin\Csatpulse\Config::get();
    csat_assert_same('real-survey-hmac-secret', $loadedCfg['survey_token_secret'], 'survey_token_secret decrypted via GLPIKey');
    csat_assert_same('plaintext-webhook-secret', $loadedCfg['alert_webhook_secret'], 'Plaintext fallback works for alert_webhook_secret');
    csat_assert_same('https://glpi.example.org', $loadedCfg['base_url'], 'Non-secured config untouched');

    csat_test_finish('glpi12_bootstrap_test');
}
