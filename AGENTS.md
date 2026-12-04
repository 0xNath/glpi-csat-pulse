# glpi-csat-pulse — Notes for Coding Agents

1-Click Ticket Satisfaction Micro-Surveys, Weak-Signal Sentiment & Trend Analysis, and Live Manager Alerts plugin for GLPI 11 & 12.

See `CLAUDE.md` for full project rules.

## Essentials
- Plugin key: `csatpulse`, namespace `GlpiPlugin\Csatpulse`, directory `plugin/`.
- Targets GLPI `11.0.0`–`12.0.99`, PHP `>= 8.2`, license `GPL-3.0-or-later`.
- Never reference `Hooks::CSRF_COMPLIANT` unguarded (removed in GLPI 12).
- Never redeclare `$rightname` on `CommonDBTM` subclasses — override `canView()` / `canCreate()`.
- Guard `Session::checkCSRF()` / `Session::getNewCSRFToken()` cleanly across GLPI 11 & 12 via `CsrfHelper`.
- Protect secrets (`survey_token_secret`, `alert_webhook_secret`) via `Hooks::SECURED_CONFIGS`.
- Strict CSP (`script-src 'self'`, `style-src 'self'`, zero inline `<script>`/`<style>`).
- Verify before committing: `php -l` on all PHP files, `node --check plugin/public/js/csatpulse.js`, and all `plugin/tests/*_test.php`.
