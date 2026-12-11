# Plan: finish all remaining work on the HospitalityOS platform

## Context

Earlier passes fixed fake channel sync, throttled public routes, enforced room/property plan limits, added credit notes on voids, and built screens for payment connections, door-lock gateway, edge agents, overbooking, relocations, tax compliance, concierge ROI and loyalty tiers (all committed). This plan covers everything still open. Work in the phases below; commit per item; run Pint, `vue-tsc` and the affected Pest tests each time; ask the user to run the full suite at each phase end.

## Phase 0 - Red tests (do first)

Full run: 1,093 tests, 11 failing: 9 in `tests/Feature/PublicApiKeyTest.php` (+ `PublicPaymentIntentTest` AC-043) returning 403/422, the RADIUS AC-053 test ("Target class [config] does not exist", a Unit test lacking the Laravel TestCase), the partition cutover test (`DROP transactions_legacy` blocked by dependent objects, likely RLS policies; fix in `app/Services/PartitionManager.php`, e.g. CASCADE), and a worker-based concurrency test that crashes on Windows (skip on Windows).
Diagnosis (by reading code; nothing run):

- **Public API tests (about 6 of 9):** test bug. `PublicApiKeyService::issue()` defaults `scopes` to `[]`, but quotes need `availability.view` and holds need `holds.create`. Add `'scopes' => ['availability.view','holds.create','holds.release']` to those `issue()` calls or in `postPublicApiHold()`. Not date-dependent.
- **Public API tests (3 of 9, unexplained):** "requires a quote token for holds", the metering test and `PublicPaymentIntentTest` AC-043 pass the quote step and then return 422 from `InventoryHoldService` or `PublicPaymentIntentService`. Dump `code` and `message` on the failing response to find out.
- **RADIUS AC-053:** test bug in `tests/Unit/RadiusCoatransportTest.php` (`RadiusCoaTransportTest.php:51-67`): call `Facade::clearResolvedInstances()` before `setFacadeApplication` and clean up in `afterEach`.
- **Partition cutover:** app bug in `app/Console/Commands/PartitionTransactions.php:183-188`. `relocations.compensation_transaction_id` FK is missing from the hardcoded drop list. Preferred fix: drop all inbound FKs dynamically from `pg_constraint`, and re-add or replace them on rollback.
- **Concurrent bookings load test:** test bug. `AvailabilityLoadTest.php` uses `RefreshDatabase`, so the worker processes never see the uncommitted `LOAD-*` seed and crash. Use `DatabaseTruncation`/`DatabaseMigrations` or commit the seed; also retry on "No query results". Load groups are already excluded in `composer.json`.

## Phase 1 - P0 security and correctness

1. **duowin-bridge** (`../lock-bridge`): bearer-token auth on `/encode`, `/revoke`, `/extend` (`BRIDGE_TOKEN`, `crypto.timingSafeEqual`, refuse to start unset); bind `BRIDGE_HOST` default 127.0.0.1; serial reconnect with backoff; fix double-response timer and request cross-wiring; add Dockerfile + README. App already sends `Authorization: Bearer` (`DuowinProvider.php:34`). `DoorLockGatewayController` requires `url:https`, so allow http for private hosts or document a TLS proxy.
2. **CI RLS role** (`.github/workflows/tests.yml`): after migrate, run `php artisan db:provision-runtime-role` with `DB_USERNAME=hotel_app`, `DB_MIGRATION_USERNAME=root`; keep job user `root`; fail on skipped `CrossTenantSecurityTest`.
3. **RADIUS** (`app/Services/RadiusService.php`): write `Simultaneous-Use := device_limit` to radcheck and `Mikrotik-Total-Limit` (+ gigawords via `BYTES_PER_GIGAWORD`) from `quota_mb` to radreply (skip when null/0). Keep Cleartext-Password (needed for CHAP) and document the decision; add `RADIUS_FAKE`/`MIKROTIK_FAKE` to `.env.example`; test with a faked connection.
4. **Guest link hardening** (`GuestPortalController`, `PreArrivalNotification`, `CheckInNotification`): signed URLs (`temporarySignedRoute` + `signed` middleware) on guest folio/checkin/order/pay routes, email+confirmation fallback via `searchGuest`. Remove `guestProfile` and its two tests, `guest/Profile.vue` if unreferenced (needs user approval to delete tests).
5. **Entitlements**: add keys `analytics.core`, `analytics.nl_reporting`, `analytics.warehouse`, `crm.loyalty`, `accounting.export`, `fiscal.einvoice`, `telecom.pbx`, `privacy.dsar`, `statutory.reporting`; seed in `PlanSeeder`; gate route groups in `routes/web.php` and gate `CdrController`; gate concierge inbox with `channels.concierge`; add legal-duty keys (`privacy.dsar`, `fiscal.einvoice`, `statutory.reporting`) to `restricted_keeps`. Enforce `pms.front_desk` and `finance.folios`.
6. **Tenant onboarding + enforcement flip**: extract `SubscriptionService::startTrial()` from `PlatformSubscriptionController::assignPlan`, call it in `BranchWizardController`; backfill subscriptions for existing tenants (grandfather plan chosen by user); then set `ENTITLEMENTS_ENFORCE_WITHOUT_SUBSCRIPTION=true`; add the var to `.env.example`.

## Phase 2 - Features with existing backends

7. **Offline supervisor conflict queue**: migration adding `resolved_by/resolved_at/resolution_note` to `offline_commands`; `OfflineConflictController` (index/accept/reject) + service reusing `OfflineSyncService` apply logic; permission `offline.review` in `RoleSeeder`; `resources/js/pages/offline/Conflicts.vue`; extend `OfflineSyncTest.php`.
8. **Online self check-in**: signed `guest.checkin` page (`guest/Checkin.vue`) collecting ETA + ID upload via `IdentityService::capture` (needs a guest-origin path, currently takes a `User`); request status on the reservation; staff approve/reject on the arrivals page (permission `reservations.review_online_checkin`); en/fr keys.
9. **Concierge**: listener `NotifyStaffOfConciergeHandoff` + `ConciergeHandoffNotification`; move `deliver()` to a queued job (`tries=4`, backoff, retry only 429/5xx); store the outbound `whatsapp_message_id` (fixes the dead delivery-status job); use `sendTemplate` outside the 24h window and for marketing.
10. **E-invoice**: schedule `EInvoiceProvider::reconcile()`, age-based alerts, block B2B on invalid TIN.
11. **Retention**: registry of purge handlers (wifi_sessions, call_records, concierge, marketing consents, activity_log) in `app/Services/Retention/`, dispatched by `RetentionRunJob`; whitelist `data_class` in `RetentionPolicyController`; tenant-scope `retention_policies`.
12. **Mandatory MFA** for privileged staff roles (Fortify login flow).
13. **Public API**: `POST /public/v1/reservations` confirm endpoint; events `payment.verified` (`PaymentService`), `hold.expired` (`InventoryHoldService::releaseExpired`), `reservation.modified`; RFC 9457 `application/problem+json` renderer in `bootstrap/app.php`; `Deprecation`/`Sunset` middleware; update `GenerateApiDocs` and tests.
14. **Platform billing**: `UsageMeterService`, overage lines in `BillingService::generateInvoice`, proration and trial handling, plan-change records.

## Phase 3 - Integrations (need decisions or partners)

OTA channel manager driver; PBX vendor driver (wire `PbxDriverManager`); mobile-key vendor (replace `FakeMobileKeyVendor`); NRS e-invoice adapter; extra lock vendors (Datacomm, ZKTeco, Hyphen) and manual-record mode for all providers; LLM drivers for forecasting/NL reports; SMS provider; Zoho + CSV journal export; warehouse connector.

## Phase 4 - Larger spec modules

Ops modules (expenses, utilities/diesel, shifts/checklists/incidents, linen); SSO/SCIM/impersonation; portfolio roll-up; DVA/bank reconciliation; city-ledger dunning; offline PWA beyond check-in; Meta embedded signup (concierge Phase 5/6); per-tenant sandbox; TS SDK.

## Phase 5 - Hygiene

Delete `tests/Feature/ConciergeAi.php` and `debug-output.txt` (add `tests/Feature/*.txt` to `.gitignore`); remove or repoint `playwright.config.js` after checking the Pest browser plugin; tests for untested jobs (Anomaly, Forecast, HkSchedule, NightlyReconciliation, PushAri, WhatsApp jobs); add missing env vars (BILLING__, OFFLINE__, CONCIERGE_AI__*BASE_URL, RADIUS*_, SESSION_SECURE_COOKIE, SANCTUM_*, PASSKEYS_USER_HANDLE_SECRET); confirm `fr.ts` is typed `LocaleDict` (parity then CI-enforced); loading/error states on pages; reduce `any`/`@ts-ignore`; add `storage/framework/load-*` to `.gitignore`; run PHPStan level 10.

## Verification

Per item: `php artisan test --compact <file>` (PowerShell; bash has no PHP), `vendor/bin/pint --dirty --format agent`, `npm run types:check`, `php artisan wayfinder:generate` after route changes. Phase end: full `php artisan test --compact --exclude-group=browser`, then ask the user to run the complete suite.
