# Ecosystem Integrations

All integrations in `EcosystemBridge` and `CommentRedactor` are **strictly fail-open**: if a companion plugin is not installed, disabled, or throws an exception, `glpi-csat-pulse` continues operating without interruption.

## Supported Companion Plugins

| Plugin | Integration Point | Behavior |
|---|---|---|
| `glpi-realtime` | `EcosystemBridge::pushRealtimeEvent()` | Pushes live `csat.vote` and `csat.alert` events (with raw PII stripped) so manager dashboards update in real time. |
| `glpi-wallboard` | `EcosystemBridge::buildWallboardFeed()` | Exposes and publishes a live KPI feed (`csat_percent`, `average_score`, `nps`, `response_rate`, `active_weak_signals`, `status`). |
| `glpi-chatbridge` | `EcosystemBridge::sendChatbridgeAlert()` | Sends redacted manager coaching alerts on VIP detractors, negative streaks, and score drops without exposing requester PII. |
| `glpi-siem-bridge` | `EcosystemBridge::logSiemAudit()` | Records governance audit events on policy updates (`policy_updated`) and RGPD purges (`rgpd_anonymization_purge`). |
| `glpi-hive` | `EcosystemBridge::requestHiveWeeklySummary()` | Optional weekly executive theme summary and KB/process improvement suggestions using strictly anonymized, redacted comments. |
| `glpi-documentaliste` | `CommentRedactor::scrub()` | Delegates free-text comment scrubbing to `SecretGuard::redact()` before running built-in redaction rules. |

## Signed Alert Webhooks

When `alert_webhook_url` is configured, `AlertDispatcher` sends a JSON POST payload with:
- `X-CsatPulse-Timestamp`: UNIX timestamp
- `X-CsatPulse-Signature`: `sha256=<hmac_sha256(timestamp + "." + body, alert_webhook_secret)>` (when `alert_webhook_secret` is set)
