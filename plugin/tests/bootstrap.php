<?php

declare(strict_types=1);

/**
 * Minimal zero-dependency test harness for glpi-csat-pulse unit tests.
 */

require_once __DIR__ . '/../setup.php';
plugin_csatpulse_register_autoloader();

$GLOBALS['_csatpulse_test_passed'] = 0;
$GLOBALS['_csatpulse_test_failed'] = 0;

function csat_assert(bool $condition, string $message): void
{
    if ($condition) {
        $GLOBALS['_csatpulse_test_passed']++;
    } else {
        $GLOBALS['_csatpulse_test_failed']++;
        fwrite(STDERR, "[FAIL] {$message}\n");
    }
}

function csat_assert_same(mixed $expected, mixed $actual, string $message): void
{
    if ($expected === $actual) {
        $GLOBALS['_csatpulse_test_passed']++;
    } else {
        $GLOBALS['_csatpulse_test_failed']++;
        fwrite(
            STDERR,
            sprintf(
                "[FAIL] %s\n  Expected: %s\n  Actual:   %s\n",
                $message,
                var_export($expected, true),
                var_export($actual, true)
            )
        );
    }
}

function csat_assert_contains(string $needle, string $haystack, string $message): void
{
    csat_assert(str_contains($haystack, $needle), "{$message} (missing '{$needle}')");
}

function csat_assert_not_contains(string $needle, string $haystack, string $message): void
{
    csat_assert(!str_contains($haystack, $needle), "{$message} (unexpectedly found '{$needle}')");
}

function csat_test_finish(string $suiteName): void
{
    $p = (int) $GLOBALS['_csatpulse_test_passed'];
    $f = (int) $GLOBALS['_csatpulse_test_failed'];
    echo sprintf("[%s] %d passed, %d failed\n", $suiteName, $p, $f);
    if ($f > 0) {
        exit(1);
    }
}
