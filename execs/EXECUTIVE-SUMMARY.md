# HospitalityOS — Executive Summary

**Multi-tenant, multi-branch hotel operations SaaS**

|                    |                                                                                      |
| ------------------ | ------------------------------------------------------------------------------------ |
| **Product**        | HospitalityOS (Herd Multi-Branch Hotel System)                                       |
| **Category**       | Hotel Property Management System (PMS) + hospitality operations + SaaS control plane |
| **Primary market** | Nigeria, with multi-jurisdiction design (tax, currency, timezone, locale)            |
| **Document date**  | 10 December 2026                                                                     |
| **Basis**          | Repository state: code, migrations, tests, `spec.md`, `docs/`, `platform-rundown.md` |

---

## 1. What the platform is

HospitalityOS is a cloud-managed **hotel operating system**, not a single-property front-desk tool. One deployment serves independent guesthouses, growing hotels, resorts, serviced apartments, and multi-property groups. Every tenant is a commercial account; every branch inside it is an operational property with its own rooms, rates, staff, stock, cash, and business date.

Three products sit on one codebase:

1. **The PMS core** — reservations through checkout: rooms, rates, availability, guests, folios, payments, night audit, reporting.
2. **The operations suite** — housekeeping, maintenance, assets, purchasing, POS/KDS, laundry, spa, events, guest Wi-Fi, door locks.
3. **The SaaS control plane** — plans, entitlements, subscriptions, invoices, dunning, tenant lifecycle, platform console, and tenant self-service billing.

The commercial premise is that a hotel buys a **base plan**, then attaches modules (POS, channel sync, smart locks, concierge, events, advanced reporting) as **add-ons**, with hard **entitlement limits** (branches, rooms, API calls, Wi-Fi NAS devices). Feature authorization is always enforced server-side; the UI may advertise an upgrade but never grants one.

---

## 2. Who it is for

| Segment                            | Size                  | What they buy                                        |
| ---------------------------------- | --------------------- | ---------------------------------------------------- |
| Independent guesthouses            | 5–25 rooms            | Starter plan, core PMS, receipts                     |
| Growing hotels                     | 26–75 rooms           | Growth/Professional, POS, expenses, reconciliation   |
| Larger hotels and boutique resorts | 76–250 rooms          | Professional, advanced reporting, integrations       |
| Groups and management companies    | Multiple properties   | Enterprise, consolidated reporting, corporate credit |
| Event venues                       | With or without rooms | Events add-on, BEO, function spaces                  |

Primary personas are platform administrators, tenant/property owners, branch GMs, front desk, housekeeping, kitchen and laundry staff, cashiers, auditors, and — outside the staff boundary — guests using the booking engine, guest portal, and Wi-Fi portal.

The operating context is deliberately Nigerian-first: intermittent connectivity, generator power, cash-heavy shifts, bank transfers as a first-class payment method, and VAT/e-invoicing requirements that must be configurable rather than hardcoded.

---

## 3. Commercial model

### 3.1 Plans and entitlements

Plans are a **platform-owned catalogue** (`starter`, `growth`, `professional`, `enterprise`). A tenant subscribes to one base plan; branches are the unit most commercial limits are attached to.

- **Plans grant capabilities and limits**, expressed as entitlement keys (`pms.reservations`, `finance.folios`, `pos.sales`, `channels.sync`, `wifi.vouchers`, `locks.issue`, `events.bookings`, `channels.concierge`) and quantitative caps (`limits.branches.max`, `limits.rooms.max`, `limits.api.daily_calls`).
- **Add-ons** extend a plan per branch and can themselves carry sub-features.
- **Tenant overrides** allow a signed, time-limited commercial exception without editing the catalogue.
- **Entitlement resolution order** is: global safety/compliance → active subscription state → plan → paid add-on → explicit override → quantitative limits → role permission → operational prerequisite. The most restrictive security constraint always wins.

Enforcement lives in `EntitlementService` and the `entitled` middleware (`EnsureEntitled`). Without a subscription the system is permissive by default (`entitlements.enforce_without_subscription = false`) so existing tenants are never locked out by a billing migration; production should flip this once every tenant has a subscription.

### 3.2 Subscription lifecycle and dunning

Subscription states: `trialing → active → past_due → grace → restricted → cancelled`, plus paused and cancelling-at-period-end.

Configured defaults (`config/billing.php`): 30-day trial, 7 days past due, 14 days grace, 7-day invoice terms, 7.5% platform VAT, invoice prefix `HOS`. All are environment-configurable per agreement.

### 3.3 Proration, upgrades, downgrades

- **Upgrade** — immediate. The tenant is charged the prorated difference for the remainder of the current cycle and receives the new entitlements at once.
- **Downgrade** — scheduled for the renewal boundary so the tenant keeps what they paid for. Resource violations (too many branches/rooms for the lower plan) are validated in advance.
- **Add-on purchase** — prorated to the cycle end; **removal** takes effect at renewal.
- **Quoting** is explicit (`BillingService::quote`, `quotePlanChange`, `quoteAddonPurchase`): the invoice is computed from the quote, so the price shown is the price charged.
- Trialing subscriptions quote **zero** — a trial never generates a false debt.

### 3.4 Annual billing

Annual pricing is derived, not hand-maintained:

```
annual price = 12 × monthly price × (1 − annual_discount)
```

The discount is `billing.annual_discount_basis_points` (default **1500 = 15%**) and applies to recurring software only — not pass-through SMS/WhatsApp, hardware, or one-time onboarding. This keeps the catalogue consistent and makes discount experiments a config change rather than a data migration.

---

## 4. Tenant self-service billing (new capability)

Tenants can now manage their own commercial relationship without a support ticket, while the platform retains control.

**Tenant billing screen** shows the current plan, branch usage against limits, attached add-ons, and open/paid invoices, and allows:

- buying or removing **branch add-ons**;
- moving between published, non-enterprise plans;
- paying an invoice online, or claiming a bank transfer.

**Safeguards**

- Self-service is gated by `config('billing.self_service')` (default **false**). When off, the tenant screen is read-only and only the platform console can change plans.
- Online checkout appears only when the relevant provider secret key exists; otherwise bank transfer is the only path.
- Enterprise plans are platform-negotiated and excluded from tenant-side switching.
- Every change is audited with the actor, before/after state, and reason.

**Online payments.** A `BillingPaymentIntent` records one checkout attempt per invoice, with provider, reference, amount, currency and status. Paystack and Flutterwave are both supported through a common platform payment service, including hosted checkout, callback verification, and idempotent settlement.

**Bank transfers.** A `BillingPaymentClaim` records the tenant's claim (reference, amount, currency, paid-on date). A platform billing manager confirms or rejects it in the console. Confirmation runs the **same** `BillingService::reconcilePayment()` used by online payments, so amount, currency, and invoice ownership are verified before the invoice is marked paid — a claim is not trusted on assertion.

**Webhooks.** Platform payment webhooks are deliberately **separate** from the guest-folio Paystack/Flutterwave controllers:

- `POST /api/webhooks/platform/paystack`
- `POST /api/webhooks/platform/flutterwave`

Both are signature-verified, rate-limited (`throttle:inbound-webhook`), and settle inside an explicit global-admin database context. This prevents SaaS revenue events from being mixed with hotel guest money — a core accounting boundary in the specification.

---

## 5. Product capability map

### 5.1 Reservations, rooms and front office

- Reservation lifecycle with holds, modifications, cancellations, no-shows, waivers, room moves, and relocations.
- Double-booking prevention enforced transactionally; concurrency tests and a load-test group cover last-room races.
- Tape chart, availability calendar, overbooking allowances, group blocks, rooming lists, and cross-branch search.
- Guest profiles with merge, DNR, identity documents, preferences, consent, and CRM/loyalty.
- Check-in/check-out, registration cards, guest portal, online check-in, and public booking engine.

### 5.2 Rates and revenue management

- Rate plans, seasons, restrictions, promo codes, corporate and negotiated rates, guarantee policies.
- Yield rules with occupancy-based multipliers, rate overrides with approval, and AI-assisted price recommendations (approval-gated).
- Analytics for occupancy, ADR, RevPAR, channel yield, portfolio comparison, forecasting, and natural-language reporting.

### 5.3 Finance

- Guest folios with windows, split billing, routing rules, transfers, disputes, and group ledgers.
- Append-only double-entry journal; corrections are compensating entries, never edits.
- Night audit with resumable runs, anomaly detection, audit flags, and a governed business date.
- Tax engine with versioned rules, tax profiles, exemptions, statutory reports, and e-invoicing lifecycle (provider sandbox pending).
- City ledger, corporate accounts, commissions, cashier shifts, cash drops, void/refund approvals, trial balance, accounting exports, FX rates.

### 5.4 Operations

- Housekeeping board, task assignment, inspections, mobile housekeeping, linen and lost-and-found.
- Maintenance tickets, work orders, preventive maintenance, asset health scoring.
- Purchasing: suppliers, purchase orders, goods receipts, warehouse, stock transfers, costing, variance.
- Facilities: generators, fuel logs, utility meters.
- Spa scheduling, laundry, operational checklists.

### 5.5 F&B and guest experience

- POS terminals, floor plans, tabs, modifiers, happy hours, outlets, kitchen stations, KOT routing.
- KDS with live order states, kitchen waste, menu availability.
- In-room tablet ordering in kiosk mode with automatic pairing and session wipe.
- Guest portal, post-stay surveys, sentiment, upsell offers, loyalty ledger.

### 5.6 Connectivity and physical operations

- **Guest Wi-Fi** — tiers (free and paid), voucher provisioning on check-in, revocation on checkout, MikroTik `.rsc` generation, cloud FreeRADIUS over WireGuard, accounting ingestion, CoA/disconnect, edge agent for WAN resilience.
- **Door locks** — Assa Abloy, Dormakaba, Duowin (with local Node bridge), Salto, TTLock, mobile keys, audit logs.
- **Telecom** — PBX/CDR, call records, telecom rates.
- **Channels** — mappings, sync, replay, reconciliation runs, reliability dashboard.
- **Concierge** — WhatsApp Cloud API webhook with signature verification, AI provider abstraction, intent engine, reply suggestions, knowledge base, human handoff, marketing consent.

### 5.7 Platform and developer surface

- Platform console: tenants, catalogue, subscriptions, claims, onboarding applications, integrations, health, security, reports, statement views.
- Public API with API keys, per-consumer scopes, daily usage metering, webhooks, idempotency keys, and a generated developer docs page.
- SSO and SCIM endpoints, support-access sessions with time bounds and audit.

---

## 6. Tenancy, roles and isolation

The hierarchy is **Platform → Tenant → Branch → operational records**.

- **Branch scoping** is enforced in layers: `SetBranchContext`, `BranchAccess`/`EnsuresBranchAccess`, `ApiBranchScope`, Sanctum token branch scope, and the `branch.scope` middleware.
- **Row-level security** is the database backstop. Tenant-owned tables carry a forced `hms_tenant_isolation` policy:

```sql
tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint
  OR current_setting('app.is_global_admin', true) = 'true'
```

- `TenantDatabaseContext` sets and restores that context inside transactions for web requests, queue jobs, webhooks and platform operations — including nested runs.
- `RowLevelSecurityCoverageTest` is a **guard**, not documentation: any new table carrying tenant or property data must ship with a forced policy, and the allow-list of unisolated legacy tables may only shrink.

Roles are Spatie roles with scoped presets: Global Admin, Platform Head, Catalog Manager, Billing Admin, Property Owner, Branch GM, Front Desk, Housekeeper, Kitchen Staff, Laundry Attendant, Cashier, Auditor, and Developer. Permissions are granular `group.action` keys, not coarse module toggles.

A recent concrete example of the isolation model working: platform payment intents and claims were added without policies, the coverage test failed on the next full run, and the fix was a follow-up migration adding forced RLS — **not** an allow-list entry. Platform claim review then had to resolve claims inside an authorized global-admin context so that a Billing Admin who is not a global admin can still confirm a transfer. That behaviour is now covered by a regression test.

---

## 7. Security, privacy and audit

| Control                 | Implementation                                                                                    |
| ----------------------- | ------------------------------------------------------------------------------------------------- |
| Authentication          | Laravel Fortify; session auth with HttpOnly cookies, CSRF protection                              |
| MFA                     | TOTP two-factor with recovery codes, enforced for privileged roles                                |
| Passkeys                | WebAuthn passkey model and routes (hardware qualification pending)                                |
| Authorization           | Spatie permissions + Laravel policies + branch scope + entitlements                               |
| Tenant isolation        | Forced PostgreSQL RLS + application scoping + dedicated cross-tenant tests                        |
| Audit                   | Business-level audit log, platform audit events, activity log, door-lock and support-access audit |
| Secret handling         | Per-branch secrets, encrypted provider credentials, environment-managed keys                      |
| Privacy                 | GDPR/NDPA tooling: DSAR requests, export, anonymization, retention policies, consent records      |
| Platform support access | Time-bound, reason-logged, customer-approved support sessions                                     |
| Webhooks                | HMAC/signature verification, throttling, idempotent processing                                    |
| Financial integrity     | Append-only ledger, approvals for voids/refunds/overrides, night-audit anomaly rules              |

Two boundaries are treated as non-negotiable:

1. **Hotel guest money and SaaS subscription money never share a merchant ledger.** Guest folio payments belong to the hotel; subscription invoices belong to the platform.
2. **No payment is "successful" because a browser said so.** Provider verification or platform reconciliation is required.

---

## 8. Architecture and technology

**Modular monolith, deliberately.** Domain boundaries are enforced in code; only external I/O, RADIUS, and hardware bridges run as separate processes. This avoids premature distributed-transaction complexity while keeping extraction options open.

| Layer           | Technology                                                                   |
| --------------- | ---------------------------------------------------------------------------- |
| Backend         | Laravel 13, PHP 8.3+ (project runs 8.4), PHPStan/Larastan level 10, Pint     |
| Frontend        | Vue 3.5, TypeScript, Inertia v3, Vite, Tailwind CSS v4, reka-ui/shadcn-vue   |
| State / offline | Pinia; WatermelonDB with LokiJS/IndexedDB for offline-safe commands          |
| Database        | PostgreSQL 17, forced RLS, transactional inventory authority                 |
| Cache / queue   | Redis/Valkey, Laravel Horizon                                                |
| Realtime        | Laravel Reverb + Echo (KDS, tablet orders, room status, menus)               |
| Auth            | Sanctum (API), Fortify (web), SSO/SCIM for enterprise                        |
| Documents       | Snappy/wkhtmltopdf PDFs, Maatwebsite Excel, S3-compatible object storage     |
| Observability   | Sentry, health endpoints, Horizon metrics, structured logs                   |
| Testing         | Pest 5, Playwright browser journeys, PHPStan, Pint, load group               |
| Delivery        | Docker Compose locally, CI pipeline, Laravel Cloud/container deployment path |

**Scale of the codebase:** roughly 190 Eloquent models, ~200 HTTP controllers, 200+ Vue pages, and 300+ PHP test files. The domain is large but consistently organised: controllers orchestrate, services hold business rules, models carry scopes and relationships.

**Key invariants encoded in the design**

- Room inventory is authoritative and transactional; OTA/channel state is eventually consistent and visibly reconciled.
- Financial posting is balanced and append-only; corrections are compensating entries.
- Every external side effect is idempotent and auditable.
- Tenant context is bound explicitly for web, queue, export, cache, WebSocket and edge traffic.
- Money is stored in integer minor units with an explicit currency; decimals are never floats.

---

## 9. Operations and deployment

- **Local:** Docker Compose (PostgreSQL, Redis, app, workers) plus Herd/`composer run dev` for the Vite + queue + Reverb loop.
- **Runtime units:** web app, queue workers (Horizon), scheduler, Reverb, PostgreSQL, Redis, optional RADIUS/edge agent, reporting workers.
- **Disaster recovery:** documented runbook, backup configuration via `spatie/laravel-backup`, DR drill records surfaced in system health.
- **Health:** `/health` endpoint, platform health screen, integration health, channel reliability, connection status.
- **Release flow:** `composer test` runs Pint check, PHPStan, then the Pest suite; `npm run types:check` and `npm run build` gate the frontend. Wayfinder generates typed route helpers so the frontend cannot drift from backend routes.

---

## 10. Implementation status

### Delivered and covered by tests

Core PMS, front desk, folios and ledger, night audit, tax engine, housekeeping, maintenance, POS/KDS/tablet, inventory and transfers, city ledger, groups/BEO, analytics and forecasting, RBAC/MFA, audit, GDPR tooling, public API and webhooks, hotspot/RADIUS, locks, concierge core, platform console, plans/entitlements/subscriptions/dunning, and the new tenant billing flow with online and bank-transfer settlement.

### Delivered but externally gated

| Capability                  | Gate                                                        |
| --------------------------- | ----------------------------------------------------------- |
| OTA/channel integrations    | Partner access not selected; only log/failing drivers today |
| Live NRS/FIRS e-invoicing   | No provider sandbox credential                              |
| Flutterwave settlement      | Sandbox-tested; merchant onboarding external                |
| WhatsApp concierge go-live  | Meta app credentials                                        |
| TTLock / physical locks     | Hardware lab qualification                                  |
| Passkeys                    | FIDO2 hardware verification                                 |
| Live RADIUS/CoA/accounting  | Real FreeRADIUS/NAS lab                                     |
| Physical POS hardware       | Card readers, printers, cash drawers                        |
| DPIA and retention sign-off | Legal/privacy review                                        |

### Verification status

The last recorded full run was **1855 passed, 1 skipped, 1 failed** — the failure being RLS coverage for the two new billing payment tables. That gap is now closed with a forced-RLS migration and regression test, and the targeted suites pass:

- `RowLevelSecurityCoverageTest` + `BillingPaymentClaimTest` — 6 passed
- `TenantBillingPaymentTest`, `PlatformPaymentWebhookTest`, `TenantBillingPageTest`, `PlatformSubscriptionTest` — 20 passed
- Plan change, proration, annual billing, entitlement upsell, credit application, SaaS branch scope — green
- Pint clean; `npm run types:check` and `npm run build` pass

A **fresh full-suite run is the outstanding verification step** for this billing release.

---

## 11. Risks and mitigations

| Risk                                 | Impact   | Mitigation already in place                                               |
| ------------------------------------ | -------- | ------------------------------------------------------------------------- |
| Tenant data leakage                  | Critical | Forced RLS, coverage test, cross-tenant security suites, scoped tokens    |
| Overbooking from concurrency         | Critical | Transactional inventory authority, row locks, race tests, load group      |
| Payment misallocation                | Critical | Separate guest/platform ledgers, provider verification, reconciliation    |
| Webhook forgery or replay            | High     | Signature verification, throttling, idempotent settlement                 |
| "Paid" claim without money           | High     | Claims are reviewed and reconciled, never auto-accepted                   |
| Billing lockout of live hotels       | High     | Grace states, safety-aware restriction, permissive entitlement default    |
| Annual pricing drift                 | Medium   | Derived pricing and a single configurable discount basis                  |
| OTA/partner dependency               | High     | Partner-first strategy, manual reconciliation, no premature public claims |
| Offline data loss                    | High     | Offline-safe command set, conflict states, visible pending status         |
| Hardware promises outrunning reality | High     | Explicit lab-gated status, honest "requested/applied/verified" states     |

---

## 12. Recommended next 90 days

1. **Verify** — run the full Pest suite end-to-end and record the baseline.
2. **Harden billing** — turn on `billing.self_service` for a pilot tenant, exercise upgrade/downgrade/annual/claim flows in staging with real provider test keys.
3. **Close accounting gates** — tax-adviser sign-off on platform VAT treatment (gate G-1) and the guest-vs-SaaS merchant model (gate G-6/7).
4. **Onboard one pilot property group** — two branches, POS, hotspot, and a paid add-on, to validate entitlement limits and portfolio reporting under real usage.
5. **Pick one external integration** — Flutterwave live onboarding or Meta WhatsApp credentials — and take it from sandbox to production.
6. **Operational readiness** — rehearse backup/restore and the DR runbook, and confirm alerting on dunning, webhook failures, and channel discrepancies.

---

## 13. Why this platform wins

- **Multi-branch is native, not bolted on.** Branch scoping, branch-level billing, branch add-ons, consolidated portfolio reporting, and branch-aware isolation are first-class.
- **The commercial layer is real.** Plans, entitlements, proration, dunning, annual discounting, self-service, and two payment rails are implemented and tested — not a pricing page with a Stripe link.
- **It fits the actual operating environment.** Cash shifts, bank transfers, generator logs, utility meters, offline-safe commands, and intermittent connectivity are modelled in the product.
- **Security is enforced at the database, not just the UI.** Forced RLS plus an automated coverage guard means isolation regressions fail CI.
- **The integration surface is honest.** Sandbox-tested capabilities are labelled as such, and hardware- or partner-dependent features are gated behind explicit qualification rather than advertised as complete.

HospitalityOS is positioned as an **operating system for multi-property hospitality businesses in Nigeria and comparable markets**: broad enough to run the whole property, controlled enough to sell per branch, and disciplined enough to keep guest money, platform revenue, and tenant data strictly separated.
