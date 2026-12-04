<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use GlpiPlugin\Csatpulse\SentimentClassifier;
use GlpiPlugin\Csatpulse\SurveyI18n;

// 1. All 6 locales exist and are complete
$expectedLocales = ['en_GB', 'fr_FR', 'es_ES', 'de_DE', 'pt_BR', 'it_IT'];
csat_assert_same($expectedLocales, SurveyI18n::SUPPORTED_LOCALES, 'Exactly 6 supported locales');
csat_assert_same(6, count(SurveyI18n::supportedLocales()), 'supportedLocales() returns 6 display names');

$requiredUiKeys = [
    'page_title',
    'heading',
    'ticket_label',
    'rating_legend',
    'rating_aria_label',
    'tags_legend',
    'comment_label',
    'comment_placeholder',
    'submit_button',
    'language_label',
    'thank_you_recorded',
    'thank_you_updated',
    'error_missing_token',
    'error_invalid_or_expired',
    'error_token_already_used',
    'error_invalid_score',
    'error_record_failed',
];
$requiredTags = ['fast', 'clear', 'unresolved', 'slow', 'friendly', 'workaround', 'helpful', 'communication', 'recurring'];

foreach ($expectedLocales as $loc) {
    $catalog = SurveyI18n::getCatalog($loc);
    foreach ($requiredUiKeys as $key) {
        csat_assert(
            isset($catalog[$key]) && is_string($catalog[$key]) && trim($catalog[$key]) !== '',
            "{$loc} has non-empty UI key '{$key}'"
        );
    }
    for ($score = 1; $score <= 5; $score++) {
        $label = SurveyI18n::ratingLabel($score, $loc);
        csat_assert($label !== '' && $label !== (string) $score, "{$loc} has rating label for score {$score}");
    }
    foreach ($requiredTags as $tag) {
        $tLabel = SurveyI18n::tagLabel($tag, $loc);
        csat_assert($tLabel !== '' && $tLabel !== $tag, "{$loc} has localized tag label for '{$tag}'");
    }
}

// 2. Normalization & safe fallback to en_GB
csat_assert_same('fr_FR', SurveyI18n::normalizeLocale('fr-FR'), 'Dash locale fr-FR normalizes to fr_FR');
csat_assert_same('pt_BR', SurveyI18n::normalizeLocale('pt_br'), 'Lowercase pt_br normalizes to pt_BR');
csat_assert_same('de_DE', SurveyI18n::normalizeLocale('de'), 'Two-letter de normalizes to de_DE');
csat_assert_same('es_ES', SurveyI18n::normalizeLocale('es-MX'), 'Variant es-MX falls back to es_ES');
csat_assert_same('it_IT', SurveyI18n::normalizeLocale('it'), 'Two-letter it normalizes to it_IT');
csat_assert_same('en_GB', SurveyI18n::normalizeLocale('ja_JP'), 'Unsupported locale ja_JP safely falls back to en_GB');
csat_assert_same('en_GB', SurveyI18n::normalizeLocale(''), 'Empty locale falls back to en_GB');
csat_assert_same('en_GB', SurveyI18n::normalizeLocale(null), 'Null locale falls back to en_GB');

// 3. Accept-Language detection respects quality weights
csat_assert_same(
    'de_DE',
    SurveyI18n::detectFromAcceptLanguage('ja-JP,ja;q=0.9,de-AT;q=0.8,fr;q=0.7'),
    'Accept-Language selects highest-priority supported locale (de_DE)'
);
csat_assert_same(
    'fr_FR',
    SurveyI18n::detectFromAcceptLanguage('en-US;q=0.5,fr-FR;q=0.9'),
    'Accept-Language honors q-values over order'
);
csat_assert_same(
    'en_GB',
    SurveyI18n::detectFromAcceptLanguage('zh-CN,ru;q=0.8'),
    'Accept-Language falls back to en_GB when no supported language matches'
);

// 4. Priority resolution (explicit > GLPI session > Accept-Language > en_GB)
csat_assert_same('it_IT', SurveyI18n::resolveLocale('it_IT', 'fr-FR', 'de_DE'), 'Explicit locale wins');
csat_assert_same('es_ES', SurveyI18n::resolveLocale(null, 'fr-FR', 'es_ES'), 'GLPI session language beats Accept-Language');
csat_assert_same('pt_BR', SurveyI18n::resolveLocale(null, 'pt-BR,en;q=0.5', null), 'Accept-Language used when explicit and session absent');

// 5. Formatted strings, error codes, and HTML lang attributes
csat_assert_same('Ticket #42', SurveyI18n::t('ticket_label', 'fr_FR', [42]), 'Ticket label formats ticket ID');
csat_assert_same('Chamado #42', SurveyI18n::t('ticket_label', 'pt_BR', [42]), 'Portuguese ticket label formats ticket ID');
csat_assert_same('pt-BR', SurveyI18n::htmlLang('pt_BR'), 'pt_BR maps to BCP 47 pt-BR');
csat_assert_same('fr', SurveyI18n::htmlLang('fr_FR'), 'fr_FR maps to BCP 47 fr');
csat_assert_contains('expir', mb_strtolower(SurveyI18n::errorMessage('token_expired', 'fr_FR'), 'UTF-8'), 'FR expired error message');
csat_assert_contains('utilis', mb_strtolower(SurveyI18n::errorMessage('token_already_used', 'fr_FR'), 'UTF-8'), 'FR already used error message');

// 6. New quick tags (friendly, workaround) accepted by SentimentClassifier
$filtered = SentimentClassifier::filterTags(['fast', 'friendly', 'workaround', 'invalid']);
csat_assert_same(['fast', 'friendly', 'workaround'], $filtered, 'SentimentClassifier accepts friendly and workaround tags');

csat_test_finish('survey_i18n_test');
