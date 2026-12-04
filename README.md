# glpi-csat-pulse

[![CI](https://github.com/0xNath/glpi-csat-pulse/actions/workflows/ci.yml/badge.svg)](https://github.com/0xNath/glpi-csat-pulse/actions/workflows/ci.yml)
![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11%20%7C%2012-blue)
![PHP >= 8.2](https://img.shields.io/badge/PHP-%3E%3D%208.2-777bb4)
![License: GPLv3+](https://img.shields.io/badge/License-GPLv3%2B-green)

**1-Click Ticket Satisfaction Micro-Surveys, Weak-Signal Sentiment & Trend Analysis, and Live Manager Alerts for GLPI 11 & 12.**

## Why glpi-csat-pulse?

Traditional GLPI satisfaction surveys require users to log back into GLPI, causing low response rates and delayed visibility into service desk friction. **glpi-csat-pulse** embeds tamper-proof, 1-click HMAC-signed rating links directly into ticket resolution notifications, analyzes comments offline in French and English, and alerts managers in real time when weak signals emerge.

## Core Features

- **Stateless HMAC-SHA256 1-Click Micro-Surveys**:
  - Embeds 1–5 star rating links in ticket resolution notifications; works on mobile/email without re-login.
  - Strict `hash_equals()` signature verification, configurable expiry window (default 14 days), nonce replay protection / idempotent updates, and score bounds validation (`1..5`).
  - Optional RGPD anonymization mode (hashes requester identifiers with a rotatable salt).
  - Zero secret leakage: scrubs accidental credentials/PII from free-text comments via fail-open `glpi-documentaliste` `SecretGuard` or the built-in redactor.
- **Deterministic Offline Sentiment & Weak-Signal Engine**:
  - 100% offline FR/EN classifier detecting `positive`, `neutral`, `negative`, and `urgent_escalation` alongside root-cause themes (`response_time`, `communication`, `recurrence`, `workaround_only`, `knowledge_gap`).
  - Rolling CSAT %, average score, NPS-style promoter/detractor breakdown, response rate, and 7d vs 30d trends per group, entity, and category.
  - Automatic weak-signal detection:
    - **Negative streak**: ≥ 3 consecutive scores ≤ 2 on the same technician group or category.
    - **VIP detractor**: any score ≤ 2 from a VIP requester or critical entity.
    - **Score drop**: rolling 7-day average drops ≥ 0.8 stars below the 30-day baseline.
- **Multilingual 1-Click Micro-Survey Catalog (6 Locales)**:
  - Full localization of the 1-click voting UI, 1–5 rating labels, quick tags (`fast`, `clear`, `friendly`, `unresolved`, `slow`, `workaround`, `helpful`, `communication`, `recurring`), and thank-you/error messages across `en_GB`, `fr_FR`, `es_ES`, `de_DE`, `pt_BR`, and `it_IT` (with safe fallback to `en_GB`).
- **Detractor Service-Recovery Workflow Engine**:
  - Automatically triggers structured manager callback tasks whenever a ticket receives a detractor score (`<= 2` stars) or `urgent_escalation` sentiment (SLA **4h** for VIP / **24h** standard).
  - Strictly enforces RGPD anonymization (never exposes requester name or email when anonymized), emits fail-open `glpi-chatbridge` coaching alerts and `glpi-realtime` live events, and tracks recovery status (`open` → `contacted` → `recovered` / `closed`).
- **Executive Monthly CSAT/NPS Board Report & Safe CSV Exporter**:
  - One-click Markdown, JSON, and CSV exports directly from the dashboard (`front/report.php`): overall CSAT %, NPS score, response rate, top 3 improving vs declining categories, top friction themes, weak-signal summary, and recovery conversion rate.
  - OWASP CSV formula-injection neutralization (`=`, `+`, `-`, `@`, `\t`, `\r`, `\n`) on every exported cell.
- **Live Manager Alerts & Fail-Open Ecosystem Bridges**:
  - Cooldown-deduplicated alerts with optional HMAC-signed webhooks.
  - Fail-open integrations with `glpi-realtime`, `glpi-wallboard`, `glpi-chatbridge`, `glpi-siem-bridge`, `glpi-hive`, and `glpi-documentaliste`.
- **Native GLPI 11/12 Tabler UI & Strict CSP**:
  - Built with native Tabler components (`--tblr-*`, `card`, `badge`, `table`, `ti ti-*`) and strict CSP (`script-src 'self'`, `style-src 'self'`, zero inline scripts/styles).

## Screenshots

Captured directly from a live GLPI 12.0.2 instance:

### Manager CSAT Pulse Dashboard
![CSAT Pulse Dashboard](docs/img/pulse-dashboard.png)

### 1-Click Public Micro-Survey Vote Page (Unauthenticated HMAC Token)
![CSAT Pulse 1-Click Vote Page](docs/img/vote-page.png)

## Installation

1. Copy `plugin/` into `<GLPI>/plugins/csatpulse`.
2. In GLPI, go to **Setup → Plugins**, install and enable **CSAT Pulse**.
3. Open **Assistance → CSAT Pulse → Settings** (`front/config.form.php`) to set your public GLPI base URL, thresholds, VIP lists, and optional ecosystem bridges.

## Documentation

- [Architecture](docs/architecture.md)
- [Security & RGPD](docs/security.md)
- [Ecosystem Integrations](docs/integrations.md)
- [Roadmap](docs/roadmap.md)

## License

GNU General Public License v3.0 or later ([LICENSE](LICENSE)).
