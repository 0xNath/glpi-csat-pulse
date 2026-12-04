<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Multilingual 1-Click Micro-Survey Catalog (6 locales)
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class SurveyI18n
{
    public const DEFAULT_LOCALE = 'en_GB';

    /** @var list<string> Supported locales matching glpi-realtime */
    public const SUPPORTED_LOCALES = [
        'en_GB',
        'fr_FR',
        'es_ES',
        'de_DE',
        'pt_BR',
        'it_IT',
    ];

    /** @var array<string, string> Native display labels for language switcher */
    private const LOCALE_NAMES = [
        'en_GB' => 'English',
        'fr_FR' => 'Français',
        'es_ES' => 'Español',
        'de_DE' => 'Deutsch',
        'pt_BR' => 'Português (BR)',
        'it_IT' => 'Italiano',
    ];

    /** @var array<string, string> Two-letter language prefix fallback map */
    private const PREFIX_MAP = [
        'en' => 'en_GB',
        'fr' => 'fr_FR',
        'es' => 'es_ES',
        'de' => 'de_DE',
        'pt' => 'pt_BR',
        'it' => 'it_IT',
    ];

    /** @var array<string, array<string, mixed>> */
    private const CATALOGS = [
        'en_GB' => [
            'html_lang'                => 'en',
            'page_title'               => 'Ticket Satisfaction Survey — CSAT Pulse',
            'heading'                  => 'Ticket Satisfaction',
            'ticket_label'             => 'Ticket #%d',
            'rating_legend'            => 'Your rating (1 to 5)',
            'rating_aria_label'        => 'Rating',
            'tags_legend'              => 'Quick tags (optional)',
            'comment_label'            => 'Optional comment',
            'comment_placeholder'      => 'Share what went well or what we can improve (please avoid passwords or secrets)...',
            'submit_button'            => 'Save feedback',
            'language_label'           => 'Language',
            'thank_you_recorded'       => 'Thank you! Your rating has been recorded.',
            'thank_you_updated'        => 'Your feedback has been updated. Thank you!',
            'error_missing_token'      => 'Missing or invalid survey link.',
            'error_invalid_or_expired' => 'This survey link is invalid or has expired.',
            'error_token_already_used' => 'This survey link has already been used.',
            'error_invalid_score'      => 'Please select a valid rating between 1 and 5.',
            'error_record_failed'      => 'Unable to record your feedback (%s).',
            'rating_labels'            => [
                1 => 'Very dissatisfied',
                2 => 'Dissatisfied',
                3 => 'Neutral',
                4 => 'Satisfied',
                5 => 'Very satisfied',
            ],
            'tags' => [
                'fast'          => 'Fast response',
                'clear'         => 'Clear explanation',
                'friendly'      => 'Friendly support',
                'helpful'       => 'Helpful support',
                'slow'          => 'Too slow',
                'workaround'    => 'Workaround only',
                'unresolved'    => 'Still unresolved',
                'communication' => 'Communication gap',
                'recurring'     => 'Recurring issue',
            ],
        ],
        'fr_FR' => [
            'html_lang'                => 'fr',
            'page_title'               => 'Enquête de satisfaction — CSAT Pulse',
            'heading'                  => 'Satisfaction du ticket',
            'ticket_label'             => 'Ticket #%d',
            'rating_legend'            => 'Votre note (de 1 à 5)',
            'rating_aria_label'        => 'Note',
            'tags_legend'              => 'Tags rapides (facultatif)',
            'comment_label'            => 'Commentaire (facultatif)',
            'comment_placeholder'      => 'Partagez ce qui a bien fonctionné ou ce que nous pouvons améliorer (merci de ne pas inclure de mots de passe ou secrets)...',
            'submit_button'            => 'Enregistrer mon avis',
            'language_label'           => 'Langue',
            'thank_you_recorded'       => 'Merci ! Votre évaluation a bien été enregistrée.',
            'thank_you_updated'        => 'Votre avis a bien été mis à jour. Merci !',
            'error_missing_token'      => 'Lien d’enquête manquant ou invalide.',
            'error_invalid_or_expired' => 'Ce lien d’enquête est invalide ou a expiré.',
            'error_token_already_used' => 'Ce lien d’enquête a déjà été utilisé.',
            'error_invalid_score'      => 'Veuillez sélectionner une note valide entre 1 et 5.',
            'error_record_failed'      => 'Impossible d’enregistrer votre avis (%s).',
            'rating_labels'            => [
                1 => 'Très insatisfait',
                2 => 'Insatisfait',
                3 => 'Neutre',
                4 => 'Satisfait',
                5 => 'Très satisfait',
            ],
            'tags' => [
                'fast'          => 'Réponse rapide',
                'clear'         => 'Explication claire',
                'friendly'      => 'Accueil aimable',
                'helpful'       => 'Support utile',
                'slow'          => 'Trop lent',
                'workaround'    => 'Contournement uniquement',
                'unresolved'    => 'Toujours non résolu',
                'communication' => 'Manque de communication',
                'recurring'     => 'Problème récurrent',
            ],
        ],
        'es_ES' => [
            'html_lang'                => 'es',
            'page_title'               => 'Encuesta de satisfacción — CSAT Pulse',
            'heading'                  => 'Satisfacción del ticket',
            'ticket_label'             => 'Ticket #%d',
            'rating_legend'            => 'Tu valoración (de 1 a 5)',
            'rating_aria_label'        => 'Valoración',
            'tags_legend'              => 'Etiquetas rápidas (opcional)',
            'comment_label'            => 'Comentario opcional',
            'comment_placeholder'      => 'Cuéntanos qué salió bien o qué podemos mejorar (por favor, no incluyas contraseñas ni secretos)...',
            'submit_button'            => 'Guardar opinión',
            'language_label'           => 'Idioma',
            'thank_you_recorded'       => '¡Gracias! Tu valoración ha sido registrada.',
            'thank_you_updated'        => 'Tu opinión ha sido actualizada. ¡Gracias!',
            'error_missing_token'      => 'Enlace de encuesta ausente o no válido.',
            'error_invalid_or_expired' => 'Este enlace de encuesta no es válido o ha caducado.',
            'error_token_already_used' => 'Este enlace de encuesta ya ha sido utilizado.',
            'error_invalid_score'      => 'Selecciona una valoración válida entre 1 y 5.',
            'error_record_failed'      => 'No se pudo registrar tu opinión (%s).',
            'rating_labels'            => [
                1 => 'Muy insatisfecho',
                2 => 'Insatisfecho',
                3 => 'Neutral',
                4 => 'Satisfecho',
                5 => 'Muy satisfecho',
            ],
            'tags' => [
                'fast'          => 'Respuesta rápida',
                'clear'         => 'Explicación clara',
                'friendly'      => 'Trato amable',
                'helpful'       => 'Soporte útil',
                'slow'          => 'Demasiado lento',
                'workaround'    => 'Solo solución temporal',
                'unresolved'    => 'Sigue sin resolverse',
                'communication' => 'Falta de comunicación',
                'recurring'     => 'Incidencia recurrente',
            ],
        ],
        'de_DE' => [
            'html_lang'                => 'de',
            'page_title'               => 'Ticket-Zufriedenheitsumfrage — CSAT Pulse',
            'heading'                  => 'Ticket-Zufriedenheit',
            'ticket_label'             => 'Ticket #%d',
            'rating_legend'            => 'Ihre Bewertung (1 bis 5)',
            'rating_aria_label'        => 'Bewertung',
            'tags_legend'              => 'Schnell-Tags (optional)',
            'comment_label'            => 'Optionaler Kommentar',
            'comment_placeholder'      => 'Teilen Sie uns mit, was gut lief oder was wir verbessern können (bitte keine Passwörter oder Geheimnisse angeben)...',
            'submit_button'            => 'Feedback speichern',
            'language_label'           => 'Sprache',
            'thank_you_recorded'       => 'Vielen Dank! Ihre Bewertung wurde gespeichert.',
            'thank_you_updated'        => 'Ihr Feedback wurde aktualisiert. Vielen Dank!',
            'error_missing_token'      => 'Fehlender oder ungültiger Umfragelink.',
            'error_invalid_or_expired' => 'Dieser Umfragelink ist ungültig oder abgelaufen.',
            'error_token_already_used' => 'Dieser Umfragelink wurde bereits verwendet.',
            'error_invalid_score'      => 'Bitte wählen Sie eine gültige Bewertung zwischen 1 und 5.',
            'error_record_failed'      => 'Ihr Feedback konnte nicht gespeichert werden (%s).',
            'rating_labels'            => [
                1 => 'Sehr unzufrieden',
                2 => 'Unzufrieden',
                3 => 'Neutral',
                4 => 'Zufrieden',
                5 => 'Sehr zufrieden',
            ],
            'tags' => [
                'fast'          => 'Schnelle Antwort',
                'clear'         => 'Klare Erklärung',
                'friendly'      => 'Freundlicher Support',
                'helpful'       => 'Hilfreicher Support',
                'slow'          => 'Zu langsam',
                'workaround'    => 'Nur Workaround',
                'unresolved'    => 'Noch ungelöst',
                'communication' => 'Kommunikationslücke',
                'recurring'     => 'Wiederkehrendes Problem',
            ],
        ],
        'pt_BR' => [
            'html_lang'                => 'pt-BR',
            'page_title'               => 'Pesquisa de Satisfação — CSAT Pulse',
            'heading'                  => 'Satisfação do chamado',
            'ticket_label'             => 'Chamado #%d',
            'rating_legend'            => 'Sua avaliação (1 a 5)',
            'rating_aria_label'        => 'Avaliação',
            'tags_legend'              => 'Tags rápidas (opcional)',
            'comment_label'            => 'Comentário opcional',
            'comment_placeholder'      => 'Conte o que funcionou bem ou o que podemos melhorar (evite senhas ou segredos)...',
            'submit_button'            => 'Salvar avaliação',
            'language_label'           => 'Idioma',
            'thank_you_recorded'       => 'Obrigado! Sua avaliação foi registrada.',
            'thank_you_updated'        => 'Sua avaliação foi atualizada. Obrigado!',
            'error_missing_token'      => 'Link da pesquisa ausente ou inválido.',
            'error_invalid_or_expired' => 'Este link de pesquisa é inválido ou expirou.',
            'error_token_already_used' => 'Este link de pesquisa já foi utilizado.',
            'error_invalid_score'      => 'Selecione uma avaliação válida entre 1 e 5.',
            'error_record_failed'      => 'Não foi possível registrar sua avaliação (%s).',
            'rating_labels'            => [
                1 => 'Muito insatisfeito',
                2 => 'Insatisfeito',
                3 => 'Neutro',
                4 => 'Satisfeito',
                5 => 'Muito satisfeito',
            ],
            'tags' => [
                'fast'          => 'Resposta rápida',
                'clear'         => 'Explicação clara',
                'friendly'      => 'Atendimento cordial',
                'helpful'       => 'Suporte prestativo',
                'slow'          => 'Muito lento',
                'workaround'    => 'Apenas paliativo',
                'unresolved'    => 'Ainda não resolvido',
                'communication' => 'Falha na comunicação',
                'recurring'     => 'Problema recorrente',
            ],
        ],
        'it_IT' => [
            'html_lang'                => 'it',
            'page_title'               => 'Sondaggio di soddisfazione — CSAT Pulse',
            'heading'                  => 'Soddisfazione del ticket',
            'ticket_label'             => 'Ticket #%d',
            'rating_legend'            => 'La tua valutazione (da 1 a 5)',
            'rating_aria_label'        => 'Valutazione',
            'tags_legend'              => 'Tag rapidi (facoltativo)',
            'comment_label'            => 'Commento facoltativo',
            'comment_placeholder'      => 'Condividi cosa è andato bene o cosa possiamo migliorare (evita password o segreti)...',
            'submit_button'            => 'Salva feedback',
            'language_label'           => 'Lingua',
            'thank_you_recorded'       => 'Grazie! La tua valutazione è stata registrata.',
            'thank_you_updated'        => 'Il tuo feedback è stato aggiornato. Grazie!',
            'error_missing_token'      => 'Link del sondaggio mancante o non valido.',
            'error_invalid_or_expired' => 'Questo link del sondaggio non è valido o è scaduto.',
            'error_token_already_used' => 'Questo link del sondaggio è già stato utilizzato.',
            'error_invalid_score'      => 'Seleziona una valutazione valida tra 1 e 5.',
            'error_record_failed'      => 'Impossibile registrare il tuo feedback (%s).',
            'rating_labels'            => [
                1 => 'Molto insoddisfatto',
                2 => 'Insoddisfatto',
                3 => 'Neutro',
                4 => 'Soddisfatto',
                5 => 'Molto soddisfatto',
            ],
            'tags' => [
                'fast'          => 'Risposta rapida',
                'clear'         => 'Spiegazione chiara',
                'friendly'      => 'Supporto cordiale',
                'helpful'       => 'Supporto utile',
                'slow'          => 'Troppo lento',
                'workaround'    => 'Solo soluzione temporanea',
                'unresolved'    => 'Ancora irrisolto',
                'communication' => 'Comunicazione carente',
                'recurring'     => 'Problema ricorrente',
            ],
        ],
    ];

    /**
     * Normalize an arbitrary locale string (e.g. "fr-FR", "fr", "pt_br") to a supported locale,
     * falling back safely to en_GB.
     */
    public static function normalizeLocale(?string $locale): string
    {
        if ($locale === null) {
            return self::DEFAULT_LOCALE;
        }
        $clean = trim($locale);
        if ($clean === '') {
            return self::DEFAULT_LOCALE;
        }

        // Convert dash to underscore and normalize case (ll_CC)
        $parts = preg_split('/[-_]/', $clean);
        if (!is_array($parts) || $parts === []) {
            return self::DEFAULT_LOCALE;
        }

        $lang = strtolower($parts[0]);
        $region = isset($parts[1]) ? strtoupper($parts[1]) : '';

        if ($region !== '') {
            $candidate = $lang . '_' . $region;
            if (in_array($candidate, self::SUPPORTED_LOCALES, true)) {
                return $candidate;
            }
        }

        return self::PREFIX_MAP[$lang] ?? self::DEFAULT_LOCALE;
    }

    /**
     * Parse an HTTP Accept-Language header and return the highest-priority supported locale.
     */
    public static function detectFromAcceptLanguage(?string $header): string
    {
        if ($header === null || trim($header) === '') {
            return self::DEFAULT_LOCALE;
        }

        $candidates = [];
        foreach (explode(',', $header) as $index => $part) {
            $segments = array_map('trim', explode(';', trim($part)));
            $tag = $segments[0] ?? '';
            if ($tag === '' || $tag === '*') {
                continue;
            }
            $q = 1.0;
            foreach (array_slice($segments, 1) as $param) {
                if (str_starts_with(strtolower($param), 'q=')) {
                    $parsedQ = (float) substr($param, 2);
                    $q = max(0.0, min(1.0, $parsedQ));
                }
            }
            if ($q <= 0.0) {
                continue;
            }
            $candidates[] = ['tag' => $tag, 'q' => $q, 'order' => $index];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['q'] !== $b['q']) {
                return $b['q'] <=> $a['q'];
            }
            return $a['order'] <=> $b['order'];
        });

        foreach ($candidates as $cand) {
            $parts = preg_split('/[-_]/', $cand['tag']);
            $lang = is_array($parts) && isset($parts[0]) ? strtolower($parts[0]) : '';
            if (isset(self::PREFIX_MAP[$lang])) {
                return self::normalizeLocale($cand['tag']);
            }
        }

        return self::DEFAULT_LOCALE;
    }

    /**
     * Resolve the best locale from explicit parameter, GLPI session language, and HTTP Accept-Language.
     */
    public static function resolveLocale(
        ?string $explicit = null,
        ?string $acceptLanguage = null,
        ?string $glpiLanguage = null
    ): string {
        if ($explicit !== null && trim($explicit) !== '') {
            return self::normalizeLocale($explicit);
        }
        if ($glpiLanguage !== null && trim($glpiLanguage) !== '') {
            $parts = preg_split('/[-_]/', trim($glpiLanguage));
            $lang = is_array($parts) && isset($parts[0]) ? strtolower($parts[0]) : '';
            if (isset(self::PREFIX_MAP[$lang])) {
                return self::normalizeLocale($glpiLanguage);
            }
        }
        if ($acceptLanguage !== null && trim($acceptLanguage) !== '') {
            return self::detectFromAcceptLanguage($acceptLanguage);
        }
        return self::DEFAULT_LOCALE;
    }

    /**
     * Return the full translation catalog for a locale (with fallback to en_GB).
     *
     * @return array<string, mixed>
     */
    public static function getCatalog(?string $locale = null): array
    {
        $resolved = self::normalizeLocale($locale);
        return self::CATALOGS[$resolved] ?? self::CATALOGS[self::DEFAULT_LOCALE];
    }

    /**
     * Translate a UI message key with optional sprintf parameters.
     *
     * @param list<int|float|string> $params
     */
    public static function t(string $key, ?string $locale = null, array $params = []): string
    {
        $catalog = self::getCatalog($locale);
        $fallback = self::CATALOGS[self::DEFAULT_LOCALE];

        $text = $catalog[$key] ?? $fallback[$key] ?? $key;
        if (!is_string($text)) {
            return $key;
        }
        if ($params === []) {
            return $text;
        }
        return vsprintf($text, $params);
    }

    /**
     * Localized label for a 1..5 star rating.
     */
    public static function ratingLabel(int $score, ?string $locale = null): string
    {
        $catalog = self::getCatalog($locale);
        $fallback = self::CATALOGS[self::DEFAULT_LOCALE];

        /** @var array<int, string> $labels */
        $labels = is_array($catalog['rating_labels'] ?? null) ? $catalog['rating_labels'] : [];
        if (isset($labels[$score])) {
            return $labels[$score];
        }

        /** @var array<int, string> $fbLabels */
        $fbLabels = is_array($fallback['rating_labels'] ?? null) ? $fallback['rating_labels'] : [];
        return $fbLabels[$score] ?? (string) $score;
    }

    /**
     * Localized label for a quick tag.
     */
    public static function tagLabel(string $tag, ?string $locale = null): string
    {
        $key = strtolower(trim($tag));
        $catalog = self::getCatalog($locale);
        $fallback = self::CATALOGS[self::DEFAULT_LOCALE];

        /** @var array<string, string> $tags */
        $tags = is_array($catalog['tags'] ?? null) ? $catalog['tags'] : [];
        if (isset($tags[$key])) {
            return $tags[$key];
        }

        /** @var array<string, string> $fbTags */
        $fbTags = is_array($fallback['tags'] ?? null) ? $fallback['tags'] : [];
        return $fbTags[$key] ?? $tag;
    }

    /**
     * Return BCP 47 html lang attribute for the given locale.
     */
    public static function htmlLang(?string $locale = null): string
    {
        $catalog = self::getCatalog($locale);
        return (string) ($catalog['html_lang'] ?? 'en');
    }

    /**
     * Return supported locales mapped to their native display names.
     *
     * @return array<string, string>
     */
    public static function supportedLocales(): array
    {
        return self::LOCALE_NAMES;
    }

    /**
     * Map an internal recorder error code to a localized user-facing message.
     */
    public static function errorMessage(string $errorCode, ?string $locale = null): string
    {
        return match ($errorCode) {
            'token_already_used' => self::t('error_token_already_used', $locale),
            'invalid_score'      => self::t('error_invalid_score', $locale),
            'invalid_token',
            'token_expired',
            'invalid_signature'  => self::t('error_invalid_or_expired', $locale),
            default              => self::t('error_record_failed', $locale, [$errorCode]),
        };
    }
}
