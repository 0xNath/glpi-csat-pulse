# Architecture

## Overview

`glpi-csat-pulse` is a self-contained GLPI 11 & 12 plugin (`plugin/`, key `csatpulse`, namespace `GlpiPlugin\Csatpulse`) designed around four decoupled layers:

1. **1-Click Survey Issuance & Ingestion** (`SurveyToken`, `SurveyRecorder`, `front/vote.php`):
   - When a ticket is solved or closed (`plugin_csatpulse_ticket_updated`), `SurveyToken::buildRatingLinks()` generates five HMAC-SHA256 signed URLs (`score=1..5`) sharing a single nonce.
   - Requesters click a star directly from email or mobile and land on `front/vote.php`, which verifies the token without requiring a GLPI login session.
   - Requesters can optionally add quick tags (`fast`, `clear`, `helpful`, `unresolved`, `slow`, `communication`, `recurring`) and a free-text comment. With idempotent mode enabled, clicking another star or adding a comment updates the same nonce record cleanly instead of double-counting.

2. **Privacy & Redaction Pipeline** (`CommentRedactor`):
   - Every free-text comment passes through `CommentRedactor::scrub()` before storage or forwarding.
   - If `glpi-documentaliste` (`GlpiPlugin\Documentaliste\SecretGuard`) is installed, it is invoked fail-open first, followed by built-in regex scrubbers for keys, tokens, emails, phones, IBANs, and IPv4 addresses.

3. **Offline Analysis & Weak-Signal Engine** (`SentimentClassifier`, `PulseAnalyzer`):
   - `SentimentClassifier` performs 100% offline FR/EN classification (`positive`, `neutral`, `negative`, `urgent_escalation`) and extracts root-cause friction themes (`response_time`, `communication`, `recurrence`, `workaround_only`, `knowledge_gap`).
   - `PulseAnalyzer` computes CSAT %, average rating, NPS-style breakdown, response rate, 7d vs 30d trends per group/entity/category, and detects weak-signal anomalies (`vip_detractor`, `negative_streak`, `score_drop`).

4. **Alerting, UI & Ecosystem Bridges** (`AlertDispatcher`, `EcosystemBridge`, `Dashboard`, `front/dashboard.php`):
   - `AlertDispatcher` persists alerts to `glpi_plugin_csatpulse_alerts`, enforces per-key cooldown deduplication, delivers optional HMAC-signed webhooks, and emits to fail-open ecosystem plugins.
   - `front/dashboard.php` and `front/config.form.php` render native GLPI 11/12 Tabler views with strict CSP.

## Database Tables

- `glpi_plugin_csatpulse_responses`: stores survey responses keyed uniquely by `token_nonce`, with redacted comments, sentiment, themes, and anonymization flag.
- `glpi_plugin_csatpulse_alerts`: stores weak-signal alerts with `dedup_key`, severity, scope, summary, JSON details, and status (`open` / `acknowledged`).
