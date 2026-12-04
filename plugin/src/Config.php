<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Plugin configuration store
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class Config
{
    public const CONTEXT = 'plugin:csatpulse';

    /** @var list<string> Keys encrypted at rest by GLPI via Hooks::SECURED_CONFIGS */
    public const SECURED_KEYS = [
        'survey_token_secret',
        'alert_webhook_secret',
    ];

    /** @var array<string, mixed>|null In-memory override for tests or headless runs */
    private static ?array $memoryStore = null;

    /**
     * Default configuration values.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'enabled'                 => 1,
            'base_url'                => '',
            'survey_token_secret'     => '',
            'alert_webhook_secret'    => '',
            'alert_webhook_url'       => '',
            'token_ttl_days'          => 14,
            'anonymize_requesters'    => 0,
            'anonymize_salt'          => '',
            'allow_idempotent_update' => 1,
            'streak_threshold'        => 3,
            'drop_threshold'          => 0.8,
            'alert_cooldown_minutes'  => 60,
            'vip_entity_ids'          => '',
            'vip_user_ids'            => '',
            'enable_realtime_bridge'  => 1,
            'enable_wallboard_bridge' => 1,
            'enable_chatbridge'       => 1,
            'enable_siem_bridge'      => 1,
            'enable_hive_enrichment'  => 0,
            'surveys_sent_count'      => 0,
        ];
    }

    /**
     * Install defaults if not already set (generating random secrets).
     */
    public static function installDefaults(): void
    {
        $current = self::get();
        $defaults = self::defaults();

        if (empty($current['survey_token_secret'])) {
            $defaults['survey_token_secret'] = bin2hex(random_bytes(32));
        }
        if (empty($current['anonymize_salt'])) {
            $defaults['anonymize_salt'] = bin2hex(random_bytes(32));
        }

        $toSave = [];
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $current) || $current[$key] === '') {
                $toSave[$key] = $value;
            }
        }

        if ($toSave !== []) {
            self::set($toSave);
        }
    }

    /**
     * Read merged configuration.
     *
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        if (self::$memoryStore !== null) {
            return array_merge(self::defaults(), self::$memoryStore);
        }

        if (class_exists('\\Config') && method_exists('\\Config', 'getConfigurationValues')) {
            /** @var array<string, mixed> $stored */
            $stored = \Config::getConfigurationValues(self::CONTEXT);
            if (!is_array($stored)) {
                $stored = [];
            }
            if (class_exists(\GLPIKey::class)) {
                $glpiKey = new \GLPIKey();
                if (method_exists($glpiKey, 'decrypt')) {
                    foreach (self::SECURED_KEYS as $securedKey) {
                        if (!isset($stored[$securedKey]) || !is_string($stored[$securedKey]) || $stored[$securedKey] === '') {
                            continue;
                        }
                        try {
                            $decrypted = @$glpiKey->decrypt($stored[$securedKey]);
                            if (is_string($decrypted) && $decrypted !== '') {
                                $stored[$securedKey] = $decrypted;
                            }
                        } catch (\Throwable) {
                            // Preserve stored value if not encrypted with GLPIKey (e.g. legacy/test value).
                        }
                    }
                }
            }
            return array_merge(self::defaults(), $stored);
        }

        return self::defaults();
    }

    /**
     * Save configuration values.
     *
     * @param array<string, mixed> $values
     */
    public static function set(array $values): void
    {
        $allowed = self::defaults();
        $filtered = [];
        foreach ($values as $key => $value) {
            if (array_key_exists($key, $allowed)) {
                $filtered[$key] = $value;
            }
        }

        if (self::$memoryStore !== null) {
            self::$memoryStore = array_merge(self::$memoryStore, $filtered);
            return;
        }

        if (class_exists('\\Config') && method_exists('\\Config', 'setConfigurationValues')) {
            \Config::setConfigurationValues(self::CONTEXT, $filtered);
        }
    }

    /**
     * Remove all plugin configuration keys.
     */
    public static function deleteAll(): void
    {
        if (self::$memoryStore !== null) {
            self::$memoryStore = [];
            return;
        }

        if (class_exists('\\Config') && method_exists('\\Config', 'deleteConfigurationValues')) {
            \Config::deleteConfigurationValues(self::CONTEXT, array_keys(self::defaults()));
        }
    }

    /**
     * Parse comma-separated positive integer IDs.
     *
     * @return list<int>
     */
    public static function parseIdList(string $raw): array
    {
        $ids = [];
        foreach (explode(',', $raw) as $part) {
            $id = (int) trim($part);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * Enable or reset in-memory store (for unit tests).
     *
     * @param array<string, mixed>|null $initial
     */
    public static function useMemoryStore(?array $initial = null): void
    {
        self::$memoryStore = $initial;
    }
}
