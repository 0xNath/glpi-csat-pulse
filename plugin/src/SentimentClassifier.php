<?php

declare(strict_types=1);

/**
 * -------------------------------------------------------------------------
 * glpi-csat-pulse - Deterministic FR/EN sentiment & friction-theme classifier
 * Copyright (C) 2026 0xNath
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Csatpulse;

final class SentimentClassifier
{
    public const SENTIMENT_POSITIVE = 'positive';
    public const SENTIMENT_NEUTRAL = 'neutral';
    public const SENTIMENT_NEGATIVE = 'negative';
    public const SENTIMENT_URGENT = 'urgent_escalation';

    /** @var list<string> Allowed quick tags from 1-click micro-survey */
    public const ALLOWED_TAGS = [
        'fast',
        'clear',
        'friendly',
        'helpful',
        'unresolved',
        'slow',
        'workaround',
        'communication',
        'recurring',
    ];

    /** @var list<string> Root-cause friction themes */
    public const THEMES = [
        'response_time',
        'communication',
        'recurrence',
        'workaround_only',
        'knowledge_gap',
    ];

    /** @var array<string, list<string>> */
    private const THEME_KEYWORDS = [
        'response_time' => [
            'slow', 'delay', 'delayed', 'wait', 'waited', 'waiting', 'too long', 'hours', 'days', 'sla', 'late',
            'lent', 'lenteur', 'delai', 'attente', 'attendu', 'trop long', 'retard', 'tardif', 'jours',
        ],
        'communication' => [
            'no update', 'no news', 'no reply', 'unresponsive', 'rude', 'unclear', 'confusing', 'ghosted', 'silence',
            'sans nouvelle', 'aucune nouvelle', 'pas de reponse', 'incomprehensible', 'flou', 'communication', 'desagreable',
        ],
        'recurrence' => [
            'again', 'recurring', 'keeps happening', 'still broken', 'same issue', 'same problem', 'reopened', 'third time', 'second time',
            'encore', 'recurrent', 'toujours', 'meme probleme', 'revient', 'reouvert', 'a nouveau', 'bloque encore',
        ],
        'workaround_only' => [
            'workaround', 'temporary', 'bandaid', 'band-aid', 'not really fixed', 'partial', 'half fixed', 'unresolved', 'closed without',
            'contournement', 'temporaire', 'bricolage', 'pas vraiment resolu', 'non resolu', 'ferme sans', 'partiel',
        ],
        'knowledge_gap' => [
            'documentation', 'no doc', 'guide', 'how to', 'did not know', 'unknown', 'procedure', 'kb', 'faq',
            'doc', 'procedure', 'tutoriel', 'mode operatoire', 'base de connaissances', 'manque d info', 'ne savait pas',
        ],
    ];

    /** @var list<string> */
    private const URGENT_KEYWORDS = [
        'unacceptable', 'escalation', 'escalate', 'manager', 'director', 'outage', 'production down', 'critical',
        'blocked', 'urgent', 'legal', 'complaint', 'furious', 'disaster',
        'inacceptable', 'escalade', 'direction', 'responsable', 'panne', 'production arretee', 'critique',
        'bloque', 'urgence', 'reclamation', 'scandaleux', 'catastrophe',
    ];

    /** @var list<string> */
    private const NEGATIVE_KEYWORDS = [
        'bad', 'poor', 'terrible', 'awful', 'worst', 'slow', 'broken', 'unresolved', 'failed', 'frustrating', 'disappointed', 'useless',
        'mauvais', 'nul', 'mediocre', 'lent', 'casse', 'non resolu', 'echec', 'frustrant', 'decu', 'inutile', 'insatisfait',
    ];

    /** @var list<string> */
    private const POSITIVE_KEYWORDS = [
        'great', 'excellent', 'fast', 'quick', 'helpful', 'awesome', 'perfect', 'thanks', 'thank you', 'solved', 'clear', 'friendly', 'professional',
        'super', 'excellent', 'rapide', 'efficace', 'parfait', 'merci', 'resolu', 'clair', 'aimable', 'professionnel', 'top', 'bravo',
    ];

    /**
     * Classify a survey response deterministically (100% offline, zero network calls).
     *
     * @param list<string> $tags
     * @return array{sentiment: string, themes: list<string>, polarity: int}
     */
    public function classify(int $score, string $comment = '', array $tags = [], bool $isVip = false): array
    {
        $normalized = self::normalizeText($comment);
        $cleanTags = self::filterTags($tags);

        $themes = $this->detectThemes($normalized, $cleanTags);

        $urgentHits = $this->countMatches($normalized, self::URGENT_KEYWORDS);
        $negHits = $this->countMatches($normalized, self::NEGATIVE_KEYWORDS);
        $posHits = $this->countMatches($normalized, self::POSITIVE_KEYWORDS);

        // Tag signals
        if (in_array('unresolved', $cleanTags, true)) {
            $negHits += 2;
        }
        if (
            in_array('slow', $cleanTags, true)
            || in_array('recurring', $cleanTags, true)
            || in_array('workaround', $cleanTags, true)
        ) {
            $negHits += 1;
        }
        if (
            in_array('fast', $cleanTags, true)
            || in_array('clear', $cleanTags, true)
            || in_array('helpful', $cleanTags, true)
            || in_array('friendly', $cleanTags, true)
        ) {
            $posHits += 1;
        }

        // Base polarity from 1..5 score
        $polarity = match (true) {
            $score <= 1 => -3,
            $score === 2 => -2,
            $score === 3 => 0,
            $score === 4 => 2,
            default      => 3,
        };
        $polarity += $posHits - $negHits - ($urgentHits * 2);

        // Determine final sentiment label
        if (
            ($score <= 2 && $urgentHits > 0)
            || ($score === 1 && ($isVip || in_array('unresolved', $cleanTags, true)))
            || ($urgentHits >= 2 && $score <= 3)
        ) {
            $sentiment = self::SENTIMENT_URGENT;
        } elseif ($score <= 2 || $polarity <= -2) {
            $sentiment = self::SENTIMENT_NEGATIVE;
        } elseif ($score >= 4 && $polarity >= 1) {
            $sentiment = self::SENTIMENT_POSITIVE;
        } else {
            $sentiment = self::SENTIMENT_NEUTRAL;
        }

        return [
            'sentiment' => $sentiment,
            'themes'    => $themes,
            'polarity'  => $polarity,
        ];
    }

    /**
     * Filter quick tags against the strict allowlist.
     *
     * @param array<int|string, mixed> $tags
     * @return list<string>
     */
    public static function filterTags(array $tags): array
    {
        $out = [];
        foreach ($tags as $tag) {
            if (!is_string($tag)) {
                continue;
            }
            $t = strtolower(trim($tag));
            if (in_array($t, self::ALLOWED_TAGS, true)) {
                $out[$t] = $t;
            }
        }
        return array_values($out);
    }

    /**
     * @param list<string> $tags
     * @return list<string>
     */
    private function detectThemes(string $normalized, array $tags): array
    {
        $detected = [];

        if (in_array('slow', $tags, true)) {
            $detected['response_time'] = true;
        }
        if (in_array('communication', $tags, true)) {
            $detected['communication'] = true;
        }
        if (in_array('recurring', $tags, true)) {
            $detected['recurrence'] = true;
        }
        if (in_array('unresolved', $tags, true) || in_array('workaround', $tags, true)) {
            $detected['workaround_only'] = true;
        }

        if ($normalized !== '') {
            foreach (self::THEME_KEYWORDS as $theme => $keywords) {
                if ($this->countMatches($normalized, $keywords) > 0) {
                    $detected[$theme] = true;
                }
            }
        }

        return array_keys($detected);
    }

    /**
     * @param list<string> $keywords
     */
    private function countMatches(string $normalized, array $keywords): int
    {
        if ($normalized === '') {
            return 0;
        }
        $hits = 0;
        foreach ($keywords as $kw) {
            $pattern = '/(?<![a-z0-9])' . preg_quote($kw, '/') . '(?![a-z0-9])/';
            if (preg_match($pattern, $normalized) === 1) {
                $hits++;
            }
        }
        return $hits;
    }

    /**
     * Lowercase and fold common French diacritics to ASCII for reliable matching.
     */
    private static function normalizeText(string $text): string
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $map = [
            'à' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae',
            "'" => ' ', '’' => ' ',
        ];
        $folded = strtr($lower, $map);
        $clean = preg_replace('/[^a-z0-9\s-]+/', ' ', $folded);
        return trim(preg_replace('/\s+/', ' ', is_string($clean) ? $clean : $folded) ?? '');
    }
}
