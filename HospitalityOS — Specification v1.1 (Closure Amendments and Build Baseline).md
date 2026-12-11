# HospitalityOS — Specification v1.1

_Closure amendments and build baseline · Amends specification v1.0 · 26 October 2026 · Status: complete for build start_

## 1. Closure statement

This document closes specification v1.0. Together they form baseline v1.1. Where the two conflict, this document prevails; v1.0 sections not listed in §13 remain in force exactly as written.

**Scope is unchanged and nothing is deferred.** Every module in v1.0 Phases 1–5, plus the public developer API (§4) and NRS e-invoicing (§3), is in scope for a six-month delivery window with 15 developers (§12).

**What “complete” means here.** The spec is complete when (a) every requirement needed to start building has a decision, (b) every decision has acceptance criteria, and (c) anything that depends on a third party or a professional sign-off is a named gate with an owner and a date (§12.3), not an open question. “Complete” does not mean that external facts are verified: tax treatment, NRS procedures, vendor SDKs and retention periods carry gates and are marked _to confirm_.

**Provenance legend.** _Owner_ = decided by the product owner during review. _Default_ = proposed by the spec author where no answer was given; changeable only by ADR.

## 2. Decision register — all 20 open decisions closed

| ID    | Resolution                                                                                                                                                                                                                                                                                                        | Source          |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------- |
| OD-01 | A tenant is the contracting and billing legal entity. A group with several properties is one tenant with many properties. Separate legal entities under one brand are separate tenants, optionally linked by a portfolio for roll-up reports with explicit consent.                                               | Default         |
| OD-02 | Each hotel is its own merchant of record. Paystack and Flutterwave are both supported and each hotel chooses its default. SaaS billing uses a separate platform-owned connection. No marketplace settlement and no platform custody of guest funds (§7).                                                          | Owner           |
| OD-03 | Replaced by §3 (Nigeria Tax Act 2025, Nigeria Tax Administration Act 2025, NRS e-invoicing). Tax adviser sign-off is gate G-1.                                                                                                                                                                                    | Owner + spec    |
| OD-04 | WatermelonDB is retained as a fixed constraint. Supported browsers: latest two major versions of Chrome and Edge, and Safari on the current and previous iOS major. Offline budget 50 MB per device plus a 20 MB encrypted ID-image queue. Initial values, tuned after the Month 1 proof of concept (§6.5).       | Owner + default |
| OD-05 | Any MikroTik is accepted if it passes the NAS Compatibility Test (§8.1). Supported RouterOS: 7 stable and 6.49 long-term. Mode: HotSpot with RADIUS (PAP/CHAP); MAC authentication optional.                                                                                                                      | Owner + default |
| OD-06 | The hotel edge node is in scope as a managed add-on. Reference hardware and support split are in §8.2.                                                                                                                                                                                                            | Default         |
| OD-07 | Device limit means simultaneous active sessions per voucher. A registered-device (MAC) cap is optional and off by default because of MAC randomization.                                                                                                                                                           | Default         |
| OD-08 | Quota types: per stay (default), per purchase, and daily (resets at property-local midnight). No rolling windows. Counters come from cumulative accounting including gigaword counters; displayed values round down to the MB.                                                                                    | Default         |
| OD-09 | OTA connectivity is partner-first through an accredited channel-manager partner chosen under gate G-4. Direct Booking.com connection is not available while new-provider onboarding is paused. Manual import is the fallback.                                                                                     | Default         |
| OD-10 | Five lock families are in scope (§9) with a qualification gate per family and a manual-record mode for anything not yet certified.                                                                                                                                                                                | Owner           |
| OD-11 | Walk-in check-in with a provisional record is allowed offline, with the safeguards in §6.                                                                                                                                                                                                                         | Owner           |
| OD-12 | Trial 30 days. Past due 7 days. Grace 14 days. Restricted state blocks new reservations and premium modules but always allows checkout, folio access, exports, and never revokes keys or Wi-Fi for in-house guests. Cancelled tenants get a 90-day export window. All values configurable by agreement.           | Default         |
| OD-13 | The v1.0 §4.2 catalog is the launch catalog, subject to pilot feedback. Hotels set their own room and rate prices; the platform bills only its own subscription, module and metered fees. Quarterly price review for USD-linked costs (hosting, SMS, WhatsApp).                                                   | Owner + default |
| OD-14 | Retention periods are set by counsel (gate G-5); engineering delivers per-tenant, per-data-class retention settings with purge jobs. No data-residency mandate: hosting region is chosen for latency to Nigeria and cost. NDPA cross-border transfer basis and a subprocessor register are maintained regardless. | Owner + default |
| OD-15 | Default chart-of-accounts template for Nigerian hospitality, hotel-editable. Room revenue is recognized per occupied night at night audit. Deposits are liabilities until the stay. Rounding rule in §3.2. CSV export first; accounting connectors after per-vendor verification (v1.0 §11.6).                    | Default         |
| OD-16 | One Vue monorepo with three entry points (staff PWA, guest and booking, super-admin), built and deployed independently, sharing one generated typed API client.                                                                                                                                                   | Default         |
| OD-17 | PostgreSQL read models first. Move to a warehouse when any trigger is hit: p95 report latency above 5 s on an 8-week window after indexing and materialization; a reporting table above 50 million rows; or a cross-tenant analytics requirement.                                                                 | Default         |
| OD-18 | Support tiers: business hours (Mon–Sat, 08:00–18:00 WAT) for base plans; extended hours for mid plans; 24/7 Sev-1 on-call for the top plan and managed edge. First-response targets: Sev-1 1 h, Sev-2 4 h, Sev-3 one business day. Commercial team to ratify.                                                     | Default         |
| OD-19 | CSV import kit for rooms, rates, guests, future reservations and open folio balances. No historical ledger import by default. Legacy Wi-Fi moves through RADIUS shadow migration (v1.0 §10.9). Cutover at a night-audit boundary after a 7-day parallel run.                                                      | Default         |
| OD-20 | Edge protocol is versioned. The cloud supports the current and two previous edge-agent minor versions and refuses unknown future versions with a clear error. Rollout rings: canary properties, then 10%, then all, inside tenant maintenance windows. Version matrix runs in CI contract tests.                  | Default         |

## 3. Tax and e-invoicing (replaces v1.0 §14.3)

### 3.1 Legal baseline

Nigeria’s VAT rules changed on 1 January 2026. The VAT Act Cap V1 (2004) regime and its section references (13A, 17, 25, 15) are withdrawn from this specification. The baseline is the Nigeria Tax Act 2025 (charging provisions) and the Nigeria Tax Administration Act 2025 (administration), with the Nigeria Revenue Service (NRS, successor to FIRS) as the authority. Every rule below is configuration: effective-dated and versioned in `tax_rule_versions`, never a constant in code. Every rule is subject to gate G-1 (tax adviser sign-off).

### 3.2 Engine rules

| ID   | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ---- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| TR-1 | Output VAT is charged at the standard rate (currently 7.5%) on lodging, conferencing, food and beverage and other taxable supplies. The rate lives in the rule table.                                                                                                                                                                                                                                                                                                 |
| TR-2 | Each tenant has a VAT status: registered, exempt small business, or opted-in. Small-business status needs a turnover test and a fixed-assets test, and excludes professional-service providers. Thresholds are configuration (commonly reported as ₦100m turnover and ₦250m fixed assets, with some sources citing ₦50m). Status changes are effective-dated and store an evidence snapshot. Exempt tenants issue invoices without VAT and produce no VAT workpapers. |
| TR-3 | Input VAT is recorded on supplier invoices for goods, services and fixed assets used for taxable supplies. Mixed-use costs carry an apportionment ratio. Credits apply only to supplies from 1 January 2026, are claimable within five years, and where e-invoicing applies require a validated supplier invoice (to confirm under G-1).                                                                                                                              |
| TR-4 | State or local hospitality levies (for example Lagos’s 5% consumption tax) are optional property-level rules, off by default. The base is the bill excluding VAT, shown as a separate invoice line with its own ledger account and remittance report. Enabling one requires recorded adviser approval and a legal-basis note, because courts have held the federal VAT regime displaces such levies while some states continue to collect them.                       |
| TR-5 | Service charge is a per-property setting, default taxable (inside the VAT base), shown as its own line, until the adviser rules otherwise.                                                                                                                                                                                                                                                                                                                            |
| TR-6 | Rounding: tax is computed per invoice line, rounded half-up to the kobo; invoice totals are the sum of rounded lines. Fixtures are mandatory.                                                                                                                                                                                                                                                                                                                         |
| TR-7 | Credit and debit notes reference the original invoice. Posted invoices are never edited.                                                                                                                                                                                                                                                                                                                                                                              |
| TR-8 | The engine produces a monthly VAT workpaper per property (output, input, net) and a data export for return preparation. It does not file returns. The due date is configuration (default 21st of the following month, to confirm).                                                                                                                                                                                                                                    |
| TR-9 | Penalty amounts and interest are not encoded.                                                                                                                                                                                                                                                                                                                                                                                                                         |

### 3.3 E-invoicing through the NRS Merchant Buyer Solution (MBS)

| ID   | Requirement                                                                                                                                                                                                                                                                                                                                                                                             |
| ---- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| EI-1 | Define an `EInvoiceProvider` adapter: `capabilities()`, `submit(invoice, idempotencyKey)`, `status(reference)`, `issueCreditNote()`, `reconcile(since)`. NRS requires transmission through accredited System Integrators or Access Point Providers, so launch with one accredited partner. The platform does not seek its own accreditation in this window; the adapter keeps the provider replaceable. |
| EI-2 | States: \`draft → ready → submitted → cleared                                                                                                                                                                                                                                                                                                                                                           |
| EI-3 | Store the invoice reference number, digital stamp or QR data, provider response hash and clear timestamps. These records are immutable.                                                                                                                                                                                                                                                                 |
| EI-4 | Corporate bookings capture buyer name, address and TIN with format validation. An invalid TIN blocks B2B invoice issuance.                                                                                                                                                                                                                                                                              |
| EI-5 | Fiscal invoices are server-only. Offline checkout prints a provisional folio statement marked “Not a tax invoice”; the fiscal invoice is generated on sync.                                                                                                                                                                                                                                             |
| EI-6 | On provider outage: queue with exponential retry, alert at a defined age, hotels keep operating, and held B2B invoices escalate to the front-office manager.                                                                                                                                                                                                                                            |
| EI-7 | Provider diligence (gate G-2): proof of accreditation in the NRS directory, an NDPA data processing agreement, per-invoice pricing, SLA, sandbox, outage behavior and exit or export terms.                                                                                                                                                                                                             |
| EI-8 | Timeline: provider sandbox integrated by Month 4 and pilot-ready by Month 6. This matches NRS’s published schedule for taxpayers under ₦1bn (engagement January 2027, pilot April 2027, go-live July 2027, enforcement January 2028), to be rechecked against NRS notices. Hotels above ₦1bn are flagged for earlier activation.                                                                        |

### 3.4 The platform’s own invoices

SaaS invoices use the same engine and the separate platform ledger. The platform company’s own VAT status, including whether software services count as professional services, is a G-1 question. When the platform company falls in scope, its invoices also go through EI-1.

## 4. Public developer API (new v1.0 §12.7)

Hotels build their own booking frontends against this platform’s backend, so a public developer surface is a first-class product.

### 4.1 Surface and credentials

- A separate surface, `/public/v1`, serves hotel-built frontends. The staff API `/api/v1` is never exposed to it.
- Two key types per property and environment (test and live). Publishable keys (`pk_…`) are safe in browsers and limited to availability, quotes and holds. Secret keys (`sk_…`) are server-to-server for confirm, read and cancel.
- Secrets are stored hashed, shown once, rotatable with an overlap window, revocable, optionally IP-allowlisted, and scoped per key.
- CORS uses an exact-origin allowlist per publishable key. No wildcards.

### 4.2 Booking flow

Flow: quote → hold → payment → confirm.

| Endpoint                                                     | Purpose                                                          |
| ------------------------------------------------------------ | ---------------------------------------------------------------- |
| `GET /properties/{id}`, `GET /room-types`                    | Property and room content                                        |
| `GET /availability`, `POST /quotes`                          | Availability and priced quotes with full price and tax breakdown |
| `POST /holds`                                                | Temporary inventory hold                                         |
| `POST /payments/intents`                                     | Hosted gateway checkout using the hotel’s connection (§7)        |
| `POST /reservations`                                         | Confirm after verified payment or per hotel policy               |
| `GET /reservations/{ref}`, `POST /reservations/{ref}/cancel` | Token-authorised lookup and policy-checked cancellation          |

Rules:

- Hotels own all prices through their rate plans. A quote is bound to the rate and tax version and expires after 15 minutes. A hold expires after 10 minutes (configurable 5–30).
- Holds consume the same `availability_day` rows as every other source, tagged `public_api`. Caps apply per session, per IP and per key, with an optional per-property channel share cap.
- The API never receives card data; payment is by hosted gateway checkout.
- Reservation lookup needs a signed access token or an email one-time code. There is no guest enumeration, and personal data appears only in token-authorised responses.
- Marketing consent is captured separately from booking consent, with a link to the NDPA privacy notice.

### 4.3 Webhooks

- Events: `reservation.confirmed`, `reservation.modified`, `reservation.cancelled`, `payment.verified`, `hold.expired`.
- Signature: HMAC-SHA256 over timestamp plus body, 5-minute tolerance, per-endpoint secret with rotation overlap.
- Delivery: retries with exponential backoff for up to 72 hours, a delivery log, and manual replay. Ordering uses `aggregate_version`.
- Destination safety: HTTPS only. Private, loopback and link-local ranges are blocked and re-checked after DNS resolution to prevent SSRF.

### 4.4 Contract and operations

- `Idempotency-Key` is required on every POST. Errors use RFC 9457 problem details.
- OpenAPI 3.1 with a generated TypeScript SDK. A per-tenant sandbox provides synthetic inventory and gateway test mode.
- Additive changes stay within v1. Breaking changes ship as v2 with at least 12 months of overlap and `Deprecation` and `Sunset` headers.
- Rate limits per key return 429 with `Retry-After`. Usage is metered against `limits.api.daily_calls`.
- Entitlement keys: `api.public`, `limits.api.keys.max`, `limits.webhooks.endpoints.max`.
- Key creation, rotation and revocation are audited. A developer portal provides documentation, changelog, key management and delivery logs.

## 5. Inventory, night audit and tenancy amendments

### 5.1 Configurable overbooking allowance (ADR-009)

- Add `overbook_allowance` to `availability_day`, default 0, with the invariant `allocated + blocked <= capacity + overbook_allowance`.
- Allowance is set per property, room type and date range by users holding `inventory.overbook.manage` (MFA required) and is fully audited. It cannot be lowered below current allocation.
- Allowance is consumable only by the sources listed in `overbook_sources`, default `front_desk`. OTA and public API sources see physical capacity unless the hotel explicitly adds them.
- When arrivals exceed physical rooms at check-in, the stay is flagged `relocation_required`. The relocation workflow records the partner property, transport, compensation folio items and approver, and appears in reports.

### 5.2 One maintenance rule

`capacity` is the count of physical rooms of that type and changes only when rooms are added or retired. Maintenance, out-of-order rooms and room blocks increase `blocked`. This is the only accounting rule; it prevents double subtraction.

### 5.3 Night-audit idempotency key

The unique key becomes `(property_id, business_date, stay_id, folio_id, charge_code, line_seq)`. A room move is charged to the room assigned at business-date rollover. Split folios and multiple same-type lines no longer collide.

### 5.4 Tenant isolation (ADR-014)

Row-level security is mandatory from day one on every tenant-owned table. The application role is not the table owner and has no `BYPASSRLS`. Tables use `FORCE ROW LEVEL SECURITY`. Tenant context is set with `SET LOCAL` inside each transaction and is tested with connection pooling and queue workers. Migrations run under a separate owner role.

## 6. Offline provisional check-in (extends v1.0 §9)

### 6.1 Allowed offline

| Action                                              | Condition                                                          |
| --------------------------------------------------- | ------------------------------------------------------------------ |
| Provisional walk-in check-in                        | Arrival today, into a room the device cache shows vacant and clean |
| Provisional check-out                               | Prints a non-fiscal folio statement                                |
| Pending charges                                     | Recorded as pending, never posted                                  |
| Cash receipts                                       | Recorded as provisional with an offline receipt number             |
| Room status, housekeeping, maintenance, guest notes | Normal offline task rules                                          |

### 6.2 Never offline

New future reservations, confirming card or bank payments, refunds, fiscal invoices, rate or tax changes, entitlement or plan changes, master-key creation, user management, and viewing other guests’ ID documents.

### 6.3 Safeguards

- A per-device cap on provisional check-ins per outage (default 20). Manager overrides use signed, single-use override tokens issued while online and valid for 12 hours by default.
- Offline receipt numbers come from reserved per-device ranges.
- ID metadata is stored locally. An ID image may be held in an encrypted queue (WebCrypto, 20 MB cap) that expires 72 hours after the last successful sync attempt; after that a supervisor must recapture.
- Local data is purged on logout, tenant switch and remote revoke (effective at next contact).
- Door keys for provisional stays, where a local encoder bridge is reachable, are limited to one night and badged provisional; they are revoked or extended on sync. Wi-Fi vouchers come from the edge’s pre-provisioned pool.
- Provisional stays are visibly badged and use the v1.0 §16.4 status language. Provisional never shows as paid, verified or fiscal.

### 6.4 Sync and conflict rules

The server is the authority for room assignment. If two devices assign the same room, the first command processed wins and the other becomes `conflict` in a supervisor queue; that stay is not confirmed checked-in until resolved, and a relocation record is created if needed. Entitlements are re-evaluated on sync, and commands for features no longer entitled are rejected with a visible reason.

### 6.5 WatermelonDB proof of concept (Month 1, fixed technology)

Because the technology is fixed, the proof of concept is about hardening, not selection. Pass criteria: survives reload, browser restart and two open tabs; migrates schema with pending commands intact (AC-017); detects storage eviction; syncs 1,000 queued commands; works on the supported browsers. Mitigations: pin the version, wrap it behind a thin repository and sync interface, and keep offline collections few. If a defect is found, the response is a patch or fork under an ADR.

## 7. Payments: dual-gateway model (ADR-010)

- A `payment_connections` record exists per tenant and optionally per property: provider (Paystack or Flutterwave), mode, secret and webhook-secret references, `is_default`, status. One default per property; a hotel may enable the other as fallback.
- Webhook URL is `/webhooks/{provider}/{connection_id}`. The signature is verified with that connection’s secret, the event is verified against the provider API, and the merchant reference must belong to the connection. Otherwise the event is rejected and alerted.
- Funds are credited only after provider verification and idempotently by provider reference.
- Secrets live in a secret manager with envelope encryption, are never logged, and are rotatable.
- The hotel is merchant of record and funds settle to its account. The platform never holds guest funds. SaaS billing uses a separate platform-owned connection and ledger.
- Bank-transfer and DVA reconciliation is enabled per merchant where the provider supports it (confirm per merchant). Public API payments always use hosted checkout.

## 8. Wi-Fi, MikroTik and edge

### 8.1 NAS Compatibility Test

An automated suite runs against any MikroTik before activation: Access-Request accept and reject, rate-limit attribute applied, session timeout, accounting start, interim and stop, CoA, Disconnect, and missing-Stop behavior after reboot. Results: **Certified** (all pass), **Compatible** (CoA fails; fallback is re-authentication), **Unsupported**. The suite records model, RouterOS version and result, reruns after upgrades, and the CoA port is configured explicitly.

### 8.2 Edge node reference and support split

- Reference hardware: x86-64 mini-PC, at least 4 GB RAM and 128 GB SSD with full-disk encryption, Linux LTS, FreeRADIUS and the edge agent, on a UPS that also covers the router.
- The platform owns remote monitoring, updates and edge software. The hotel owns power, UPS, LAN and physical access unless it buys an on-site plan.
- Stolen-device runbook: revoke the device certificate, rotate secrets, and wipe on next contact. Edge secrets are scoped per property.

## 9. Door locks (ADR-015)

| Family                                           | Integration path                               |
| ------------------------------------------------ | ---------------------------------------------- |
| TTLock / TTHotel Systems                         | Cloud API adapter                              |
| Douwin                                           | Local encoder bridge                           |
| Datacomm Express / ProUSB / Lord                 | Local encoder bridge                           |
| ZKTeco                                           | SDK or network adapter                         |
| Hyphen Solutions (Alpha, Golden Edge, HS series) | Local encoder bridge, qualified model by model |

All five families are in scope. A family ships when its qualification passes: written SDK or protocol documentation and licensing, a demo unit tested end to end, documented revocation and offline behavior, and the card technology identified. Delivery order is TTLock, Douwin, Datacomm, ZKTeco, Hyphen, each behind its own entitlement (`locks.provider.<name>`). Any model not yet certified at a hotel runs in **manual-record mode**: staff encode cards in the vendor’s software and the platform records stay, room, validity window and operator, labelled “recorded by staff, not hardware-verified”. Master and emergency keys are never stored in the platform.

## 10. Stack and infrastructure baseline (ADR-016)

- PostgreSQL 18, exact minor version pinned, in development and production. Check the image notes for the data-directory layout when reusing the v1.0 compose volume line.
- Queue, cache and sessions on Valkey 8.x (BSD-licensed, Redis-compatible) unless a Redis 8 licence review passes. Laravel Horizon compatibility is verified in the Month 1 spike. Queue and cache use separate instances; the queue instance uses `noeviction` and AOF.
- All container images pinned to a minor version, with a monthly refresh. Lockfiles required; new dependency versions younger than 14 days are not adopted.
- Laravel 13 on PHP 8.3 or later. Schedule the next major upgrade after launch, inside the security-support window.
- CI gains: threat-model sign-off before Month 3, an external penetration test before pilot go-live, and automated accessibility checks (WCAG 2.2 AA target).
- OTA messaging must not assume a guest phone number: Booking.com stopped passing guest phone numbers to connectivity providers from 28 September 2026. Capture phone at check-in and use platform messaging for OTA guests.

## 11. Added acceptance criteria (extends v1.0 §17.2)

| ID     | Scenario                                                                         | Acceptance criterion                                                                                             |
| ------ | -------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| AC-033 | Pooled connection and queue worker serve tenants A then B                        | No tenant A rows visible to tenant B                                                                             |
| AC-034 | Overbook allowance with front-desk-only source                                   | Front desk can exceed physical capacity within allowance; public API and OTA get a conflict at physical capacity |
| AC-035 | Arrivals exceed physical rooms                                                   | Stay flagged for relocation; relocation record and compensation item created                                     |
| AC-036 | Room move at 01:30 across business-date rollover                                 | One charge per stay-night, on the room at rollover                                                               |
| AC-037 | Split folio, two same-type lines                                                 | No uniqueness collision; no duplicate posting on retry                                                           |
| AC-038 | Two offline devices assign the same room                                         | Second becomes `conflict`; no double occupancy confirmed                                                         |
| AC-039 | Provisional check-in then checkout offline                                       | Never shown as paid, verified or fiscal; statement says “Not a tax invoice”                                      |
| AC-040 | Offline manager override token reused or expired                                 | Rejected                                                                                                         |
| AC-041 | Logout, tenant switch or remote revoke                                           | Local data purged; unsynced work reported                                                                        |
| AC-042 | Feature de-entitled while command queued offline                                 | Rejected on sync with visible reason                                                                             |
| AC-043 | Valid webhook signature for connection A with merchant reference of connection B | Rejected and alerted                                                                                             |
| AC-044 | E-invoice provider outage                                                        | B2B invoices held, B2C reporting retried, no duplicate reference                                                 |
| AC-045 | Credit note issued                                                               | References original; original unchanged                                                                          |
| AC-046 | Mixed taxable and exempt cost                                                    | Input VAT apportioned by ratio                                                                                   |
| AC-047 | Tenant VAT status changed with effective date                                    | Earlier invoices unchanged                                                                                       |
| AC-048 | Hold-exhaustion attack on public API                                             | Per-key, IP and session caps hold; legitimate bookings still succeed                                             |
| AC-049 | Publishable key used from non-allowlisted origin                                 | CORS denied                                                                                                      |
| AC-050 | Webhook replay with stale timestamp; secret rotation                             | Stale rejected; both secrets valid during overlap                                                                |
| AC-051 | Webhook URL resolving to private address                                         | Rejected, including after DNS re-resolution                                                                      |
| AC-052 | Lock in manual-record mode                                                       | Never labelled hardware-verified                                                                                 |
| AC-053 | MikroTik without working CoA                                                     | Classified Compatible; re-authentication fallback works                                                          |
| AC-054 | OTA reservation without phone number                                             | No SMS attempted; platform messaging used                                                                        |
| AC-055 | Edge agent two versions behind, then three                                       | Accepted, then refused with clear error                                                                          |
| AC-056 | Subscription restricted with guests in house                                     | Checkout, folio access, keys and Wi-Fi continue                                                                  |

## 12. Delivery plan: all scope in six months

Assumption: start 2 November 2026; Month 1 is November 2026 and Month 6 is April 2027.

### 12.1 Streams

| Stream                  | Devs M1–M3 | Devs M4–M6 | Scope                                                                              |
| ----------------------- | ---------- | ---------- | ---------------------------------------------------------------------------------- |
| S1 Core PMS and finance | 4          | 3          | Inventory, reservations, stays, folios, ledger, night audit, tax engine, reporting |
| S2 Platform and API     | 3          | 2          | Tenancy and RLS, IAM and MFA, entitlements, SaaS billing, public developer API     |
| S3 Front office and PWA | 3          | 3          | Staff app, offline sync, housekeeping, maintenance, operations, guest portal       |
| S4 Network and edge     | 2          | 2          | RADIUS, edge agent, CoA, compatibility suite, shadow migration                     |
| S5 Integrations         | 2          | 2          | Gateways, e-invoicing, messaging, OTA partner, locks, accounting export            |
| S6 Revenue modules      | 1          | 3          | POS, stock, events, CRM and loyalty, corporate credit, SSO, analytics              |

The 15 developers exclude QA automation, DevOps and SRE, UX, a product owner, the tax adviser and the security tester. Those roles are required in addition.

### 12.2 Timeline

| Month  | Milestones                                                                                                                                                                                                      |
| ------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| M1 Nov | Spikes and ADRs; tenancy and RLS; entitlement skeleton; inventory model; CI; MikroTik lab; vendor SDK requests; e-invoice partner and OTA partner selection; tax adviser engaged                                |
| M2 Dec | Reservations, stays, folio ledger, tax engine v1, both gateways in sandbox, staff portal shell, public API design freeze, cloud RADIUS authentication                                                           |
| M3 Jan | Night audit, payment reconciliation, check-in and checkout, housekeeping, offline sync platform, public API alpha, Wi-Fi vouchers and accounting. **Gate: core flow end to end in staging**                     |
| M4 Feb | Offline provisional check-in, SaaS billing and dunning, public API beta with sandbox and docs, CoA and edge alpha, TTLock and Douwin adapters, messaging, e-invoice sandbox integrated, POS and stock under way |
| M5 Mar | Edge release candidate, remaining lock adapters, OTA partner sync, events, CRM, accounting export, multi-property reporting, SSO, security review, load tests                                                   |
| M6 Apr | Hardening, penetration test, restore drill, pilot journeys A–D, pilot go-live, NRS pilot readiness, scope freeze                                                                                                |

Release rule: every module ships behind its entitlement and is switched on for a hotel only when its gate passes. The v1.0 §17.4 release-blocking defects apply to every module.

### 12.3 External gates

| ID  | Gate                                                                                                                    | Owner         | Needed by                |
| --- | ----------------------------------------------------------------------------------------------------------------------- | ------------- | ------------------------ |
| G-1 | Tax adviser sign-off on §3 rules and the platform company’s own VAT status                                              | Finance lead  | End of M2                |
| G-2 | E-invoice partner contract, accreditation proof and sandbox                                                             | Product owner | End of M2                |
| G-3 | Written SDK or protocol documentation and demo unit for each lock family; per-family go or no-go                        | Hardware lead | Requested M1; decided M3 |
| G-4 | OTA channel partner selected and contracted                                                                             | Partnerships  | End of M2                |
| G-5 | NDPA retention schedule, data processing agreements, subprocessor register, and any Wi-Fi traffic-data retention duties | Legal         | End of M2                |
| G-6 | Gateway merchant onboarding validated with pilot hotels                                                                 | Payments lead | End of M2                |
| G-7 | Pilot hotels signed, with turnover band and installed network and lock hardware recorded                                | Product owner | End of M1                |
| G-8 | External penetration tester booked                                                                                      | Security lead | Booked M4; tested M5–M6  |
| G-9 | Edge hardware and UPS procured                                                                                          | Network lead  | End of M3                |

### 12.4 Early-warning triggers and slip order

This schedule has no float. Triggers: the core gate not passed by end of Month 3; the e-invoice sandbox not integrated by end of Month 4; the first two lock adapters not passing the hardware lab by end of Month 5. If a trigger fires, the product owner applies this pre-agreed slip order, which delays enablement but never removes scope: (1) accounting connectors beyond CSV and SSO; (2) CRM, loyalty and corporate credit; (3) lock families after the first two; (4) OTA beyond the partner’s first connection; (5) depth of POS and events. Never slipped: tenancy and RLS, the ledger, tax and e-invoicing, offline safety, and the security gates.

## 13. Changes to v1.0

| v1.0 section                      | Change                                                 |
| --------------------------------- | ------------------------------------------------------ |
| §4.2 pricing                      | Unchanged; add the quarterly USD-cost review (OD-13)   |
| §9 offline                        | Extended by §6                                         |
| §10.8 edge                        | Confirmed in scope; reference hardware in §8.2         |
| §11.2 payments                    | Replaced by §7                                         |
| §11.3 OTA, §11.5 messaging        | Partner-first; no phone-number assumption              |
| §11.4 locks                       | Replaced by §9                                         |
| §12 APIs                          | New §12.7 = this document’s §4                         |
| §13.4 availability                | Allowance and one maintenance rule (§5)                |
| §14.3 tax                         | Replaced by §3                                         |
| §15.2 compose                     | PostgreSQL 18, Valkey, pinned tags (§10)               |
| §17.2 acceptance                  | Add AC-033 to AC-056                                   |
| §18 phases                        | Replaced by §12                                        |
| §20 decisions                     | All OD-01 to OD-20 closed (§2); new ADR-009 to ADR-016 |
| Final architecture recommendation | Unchanged                                              |

New ADRs: ADR-009 availability model; ADR-010 payment connections; ADR-011 e-invoice provider adapter; ADR-012 offline provisional check-in; ADR-013 public API surface; ADR-014 tenant isolation; ADR-015 lock vendor qualification; ADR-016 stack versions.

## 14. Verification notes and sign-off

**Checked on 26 October 2026 against public sources:** Laravel 13 requirements and support dates (laravel.com docs); PostgreSQL 18 as current stable and 19 in release-candidate stage (postgresql.org news, vendor lifecycle posts); Redis licensing and Valkey (The Register, Percona); Nigeria Tax Act 2025 VAT changes (Forvis Mazars, Legal500, TaxStreem); NRS e-invoicing timeline (VAT Update, Thomson Reuters, BusinessDay); SI and APP accreditation (BusinessDay, Daily Trust, Vanguard); Lagos 5% consumption tax and court positions (Mondaq, BusinessDay); Booking.com onboarding pause (connect.booking.com) and the 28 September 2026 guest-phone change (Smoobu); WatermelonDB web adapter (watermelondb.dev, RxDB comparison, which is a competitor).

**Not verified and therefore gated:** lock vendor SDK and API terms for all five families; the NRS technical schema and invoice reference format; penalties and filing deadlines under the new regime; statutory retention periods; whether Wi-Fi traffic-data duties apply to hotels; RouterOS behaviour per version (lab); Paystack and Flutterwave eligibility per hotel; and the commercial and support figures marked Default.

**Completion statement.** Baseline v1.1 is complete for build start: all 20 open decisions are closed, every amendment has acceptance criteria, all scope is scheduled, and every external dependency is a named gate (G-1 to G-9). Gates control when a feature may be declared done, not when building starts.

| Role                    | Name | Date | Signature |
| ----------------------- | ---- | ---- | --------- |
| Product owner           |      |      |           |
| Tech lead and architect |      |      |           |
| Finance and tax adviser |      |      |           |
| Security lead           |      |      |           |
| Legal and privacy       |      |      |           |

## 15. Roles, features and module entitlements (extends v1.0 §2.2, §3 and §7.3)

This section lists every role, the features each role holds, and the paid modules those features depend on. It is part of baseline v1.1, so the completion statement in §14 applies to it. Acceptance criteria are AC-057 to AC-081 in §15.4.

### 15.1 Principles

1. Access to a feature requires a role permission, property membership, a valid resource relationship, an effective entitlement, and an approval where a policy demands one (v1.0 §4.3 and §7.3). The backend checks all of them at every command. The Vue app may hide controls but is never the authority.
2. Roles are default bundles of fine-grained permissions, for example `folios.refund.approve`, `guest.identity.read_full` and `wifi.nas.configure`. Tenants may create custom roles, but a role can never carry a permission that its creator does not hold.
3. Platform roles and tenant roles are separate. Platform roles have no standing access to tenant guest data; support access follows v1.0 §7.4.
4. Buying a module grants a capability to the tenant, never a permission to a user. Holding a permission never overrides a missing module.
5. Seats are not a pricing unit (v1.0 §4.1). Pricing is by plan, rooms, properties, modules and metered usage.
6. Security, audit trails, backups, tenant isolation, financial correctness, minimum export and record retention, and NRS e-invoicing cannot be disabled by plan. E-invoicing is included in every plan; the provider’s per-invoice cost is passed through as metered usage.
7. When a feature is not entitled, the UI shows an upgrade prompt, the API returns 403 with code `entitlement_required` and the missing key, and queued offline commands are rejected on sync with a visible reason (AC-042).
8. When a module ends or a tenant is restricted, data stays readable and exportable, and guests already in house keep their keys and Wi-Fi (OD-12, AC-056).
9. Room limits are billing limits, not inventory blocks. Exceeding `limits.rooms.max` triggers a warning, a grace period and an upgrade prompt, and never blocks a booking or a check-in (Default, changeable by ADR).

### 15.2 Entitlement catalog

Legend: **I** = included in the plan; **A** = paid add-on; **C** = by contract; **-** = needs a higher plan. Plan composition follows the illustrative tiers in v1.0 §4.2 and is a commercial decision to ratify. Keys marked _(new)_ are added by v1.1.

**Core and operations**

| Key                                 | Covers                                                                             | Starter | Growth | Pro | Enterprise |
| ----------------------------------- | ---------------------------------------------------------------------------------- | ------- | ------ | --- | ---------- |
| `pms.reservations`                  | Rooms, rates, availability, reservations, check-in and check-out                   | I       | I      | I   | I          |
| `pms.group_booking`                 | Room blocks, rooming lists                                                         | -       | I      | I   | I          |
| `rates.promotions`                  | Promotions, seasonal and length-of-stay rules, blackout dates                      | -       | I      | I   | I          |
| `finance.folios`                    | Folios, receipts, payments, ledger, night audit, tax engine                        | I       | I      | I   | I          |
| `einvoice.mbs` _(new)_              | NRS e-invoicing through the accredited partner                                     | I       | I      | I   | I          |
| `finance.advanced_reports`          | Tax and revenue analytics, scheduled exports                                       | -       | -      | I   | I          |
| `finance.corporate_credit` _(new)_  | Corporate credit ledger, statements, collections                                   | -       | -      | I   | I          |
| `finance.accounting_export` _(new)_ | General ledger export and accounting connectors                                    | -       | -      | I   | I          |
| `corporate.contracts` _(new)_       | Corporate accounts, negotiated rates, consolidated folios                          | -       | -      | I   | I          |
| `operations.housekeeping_advanced`  | Inspections, assignment rules, performance views (basic housekeeping needs no key) | -       | I      | I   | I          |
| `operations.maintenance` _(new)_    | Work orders, SLAs, assets, vendor costs                                            | -       | I      | I   | I          |
| `operations.utilities` _(new)_      | Generator, diesel and meter tracking                                               | -       | I      | I   | I          |
| `operations.expenses`               | Expense categories, approvals, attachments                                         | -       | I      | I   | I          |
| `offline.workflows` _(new)_         | Offline task queue and provisional check-in (§6)                                   | -       | I      | I   | I          |
| `security.incidents` _(new)_        | Incident log                                                                       | -       | I      | I   | I          |
| `reporting.portfolio`               | Multi-property consolidated reporting                                              | -       | -      | A   | I          |
| `inventory.procurement`             | Stock, purchase orders, receiving, wastage                                         | -       | -      | I   | I          |
| `iam.sso` _(new)_                   | Enterprise SSO and SCIM                                                            | -       | -      | -   | C          |

**Add-on modules**

| Key                               | Covers                                                                           | Starter | Growth | Pro | Enterprise |
| --------------------------------- | -------------------------------------------------------------------------------- | ------- | ------ | --- | ---------- |
| `pos.sales`                       | Restaurant and bar sales, tenders, room charges                                  | A       | A      | A   | C          |
| `events.bookings`                 | Event spaces, quotes, deposits, event folios                                     | A       | A      | A   | C          |
| `channels.sync`                   | Channel inventory and reservation sync through the partner                       | A       | A      | A   | C          |
| `channels.provider.booking_com`   | Booking.com via the channel partner                                              | A       | A      | A   | C          |
| `locks.issue`                     | Credential issue, duplicate, extension, revocation request                       | A       | A      | A   | C          |
| `locks.offline_encoder`           | Local encoder bridge                                                             | A       | A      | A   | C          |
| `locks.cloud_vendor`              | Cloud lock adapters                                                              | A       | A      | A   | C          |
| `locks.provider.<family>` _(new)_ | One key per certified lock family: ttlock, douwin, datacomm, zkteco, hyphen (§9) | A       | A      | A   | C          |
| `wifi.vouchers`                   | Voucher issue and management                                                     | A       | A      | A   | C          |
| `wifi.radius`                     | Cloud RADIUS and accounting                                                      | A       | A      | A   | C          |
| `wifi.coa`                        | Disconnect and policy change                                                     | A       | A      | A   | C          |
| `wifi.analytics`                  | Usage and session analytics                                                      | A       | A      | A   | C          |
| `wifi.tier_upsell`                | Guests buy faster or longer Wi-Fi                                                | A       | A      | A   | C          |
| `wifi.local_edge`                 | Hotel edge node and outage survival, quoted separately                           | -       | A      | A   | C          |
| `crm.loyalty`                     | Guest CRM, loyalty, targeted promotions                                          | A       | A      | I   | I          |
| `guest.portal`                    | Guest self-service and online check-in                                           | -       | A      | I   | I          |
| `api.public` _(new)_              | Public developer API, keys, webhooks, sandbox                                    | -       | A      | I   | I          |

**Limits** (values live in `plan_versions`, never in code)

| Key                                     | Scope and rule                                                                                                |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `limits.rooms.max`                      | Tenant. Illustrative guideline: 15, 50 and 100 rooms for Starter, Growth and Pro. Soft limit per §15.1 rule 9 |
| `limits.properties.max`                 | Tenant. One property on Starter to Pro; negotiated on Enterprise                                              |
| `limits.wifi.nas.max`                   | Registered NAS devices per property                                                                           |
| `limits.wifi.concurrent_sessions.max`   | Simultaneous active sessions per property                                                                     |
| `limits.channels.connections.max`       | Channel connections per property                                                                              |
| `limits.api.daily_calls`                | Public API calls per day per tenant                                                                           |
| `limits.api.keys.max` _(new)_           | Active API keys per property                                                                                  |
| `limits.webhooks.endpoints.max` _(new)_ | Webhook endpoints per property                                                                                |

**Metered usage** (idempotent `recordUsage` events): `usage.sms`, `usage.whatsapp`, `usage.einvoice.invoices`, `usage.api.calls`, and managed-edge support hours where sold.

**Deferred:** keys for the integrated and external payment modes are not defined here because that decision is still open. They are added when it is made.

### 15.3 Role catalog

Each role lists its scope, features, guardrails and the modules it needs. Permission keys are representative; engineering derives the complete permission list from these features and verifies it against the acceptance criteria in §15.4.

#### R-01 Platform admin (platform side)

**Scope:** the SaaS control plane only. **Paid modules:** none.

- **Catalog:** manage plans, plan versions, prices, modules, features, add-ons, coupons and credits. Changes are versioned and never rewrite existing agreements.
- **Tenants:** create, suspend, restrict, reactivate and cancel tenants; start export windows; view tenant configuration and health, not guest data.
- **Subscriptions and billing:** quote and apply changes with proration, generate SaaS invoices, reconcile SaaS payments, apply credits, review usage aggregates and disputed usage.
- **Entitlements:** grant signed, time-limited overrides with a reason. Each override appears in the tenant’s audit trail.
- **Integration health:** gateways, e-invoice provider, channel partner, messaging providers, edge fleet versions and rollout rings, webhook delivery failures.
- **Releases:** feature flags, rollout rings and compatibility matrix status.
- **Platform tax:** maintain the platform company’s own `tax_rule_versions` and its e-invoicing.
- **Guardrails:** MFA with step-up for overrides, price changes and tenant restriction; a second approver for overrides (Default); no access to guest identity or guest financial data; every action in an immutable audit log.

#### R-02 Platform support agent (platform side)

**Paid modules:** none.

- Work support cases and request time-bound tenant access, which needs a case, tenant consent, a scope, an expiry and a break-glass reason.
- View masked configuration, subscription, usage, integration and edge health.
- Replay failed webhooks and re-run diagnostics inside the granted scope.
- Impersonate a user only with explicit consent, a time limit and full logging.
- **Guardrails:** no guest IDs or financial data by default; access expires automatically; every action is audited and visible to the tenant owner.

#### R-03 Tenant or group owner

**Scope:** the tenant and all its properties. **Paid modules:** `reporting.portfolio`, `finance.advanced_reports`, `iam.sso` (Enterprise).

- **Company setup:** legal entity, TIN and VAT status with evidence (TR-2), properties, timezone and business day, tax settings and the service-charge setting.
- **People:** invite users, assign roles per property, build custom roles, enforce MFA, revoke devices and sessions.
- **Subscription:** view plan and usage, quote and change plan, buy or cancel add-ons, view SaaS invoices, pay by card or transfer, see metered usage.
- **Oversight:** consolidated multi-property dashboards and reports, the tenant audit log, the approvals queue (pricing overrides, refunds, write-offs, privileged exports, master-key approvals), and data export.
- **Integrations:** view gateway, e-invoice, channel, lock and Wi-Fi status; manage payment connection settings (§7).
- **Developer access:** create developer users for the public API.
- **Guardrails:** an owner cannot approve their own request; destructive actions need MFA; no view of platform internals.

#### R-04 Property manager

**Scope:** assigned properties. **Paid modules:** `pms.group_booking`, `rates.promotions`, `channels.sync`, `wifi.*`, `locks.*`, `events.bookings`, `crm.loyalty`.

- **Inventory and rates:** room types, rooms, amenities, out-of-order periods and blocks; rate plans, seasonal and weekend rates, length-of-stay rules, blackout dates and promotions; approve manual rate overrides; set the overbooking allowance (`inventory.overbook.manage`, MFA).
- **Reservations:** oversee all reservations, group blocks, rooming lists, corporate contracts, deposit rules and cancellation penalties; resolve offline conflicts and relocations (§5.1, §6.4).
- **Operations:** staff assignments and shifts, checklists, incident logs, housekeeping and maintenance SLA views, utility and diesel variance.
- **Finance approvals:** refunds, write-offs, cash discrepancies and privileged exports; review night-audit exceptions and sign the run.
- **Distribution:** channel mappings, sync status, dead-letter queue and discrepancy resolution.
- **Wi-Fi and locks:** approve Wi-Fi exceptions and staff or master credential issuance. A manager never issues master keys alone.
- **Reporting:** occupancy, ADR, RevPAR, arrivals and departures, cancellations and no-shows, source mix, staff performance and property comparisons.
- **Communication:** message templates, consent settings and quiet hours.
- **Guardrails:** cannot edit posted ledger entries; every approval records requester and approver; property-scoped.

#### R-05 Receptionist

**Scope:** assigned property front desk. **Paid modules:** `wifi.vouchers`, `locks.issue` plus a provider key, `guest.portal`, `corporate.contracts`, `offline.workflows`.

- **Search and quote:** availability for arrival and departure dates with price, tax, fees, inclusions and cancellation rules.
- **Reservations:** create, modify and cancel phone, walk-in, group-member and corporate bookings; holds; deposits; arrival reminders; record the source.
- **Guest records:** create and update profiles, resolve duplicate candidates, record consent and communication preferences, capture ID metadata (masked by default), additional occupants and incident notes.
- **Stay lifecycle:** check-in against a valid reservation or approved walk-in, room assignment, early check-in, late checkout, extension, room swap, stay transfer and check-out with balance review.
- **Folio and payments:** post charges, split bills, record cash, transfer or POS payments with verification status, issue receipts, request refunds, and print fiscal invoices (B2C reference-pending, B2B held until cleared).
- **Wi-Fi and keys:** issue and disable vouchers; issue, duplicate and replace guest key cards with room and stay checked. Staff and master cards are not allowed.
- **Self check-in:** review online check-in requests.
- **Own shift:** open and close a cashier shift with float and tender count.
- **Offline:** provisional walk-in check-in, provisional check-out and pending charges under §6.
- **Guardrails:** cannot override rates, approve refunds or read full ID (`guest.identity.read_full` is denied by default); every ID view is audited.

#### R-06 Accountant

**Scope:** financial data for assigned properties. **Paid modules:** `finance.advanced_reports`, `finance.corporate_credit`, `finance.accounting_export`, `operations.expenses`.

- **Ledger and folios:** read folios and the append-only journal; post adjustments and reversals, with approval above a threshold; review night-audit runs and exception reports.
- **Payments and reconciliation:** reconcile gateway payments, bank transfers and virtual-account receipts; manage deposits and refunds; reconcile cash shifts, floats and discrepancies.
- **Tax:** output VAT workpapers per property and period; input VAT capture on supplier invoices with apportionment; consumption-tax lines and remittance reports; tax rule version history.
- **E-invoicing:** status board (cleared, rejected, retry waiting), resubmission, and credit and debit notes that reference the original invoice.
- **Corporate credit:** statements, ageing, due dates, collections, credit limits and consolidated corporate folios.
- **Expenses:** approval routing, attachments and recurring costs.
- **Reporting and export:** revenue, receivables, cash and tax reports; CSV, XLSX and PDF exports with redaction; accounting connectors where certified.
- **Guardrails:** cannot edit or delete posted entries; privileged exports need approval; no room, key or Wi-Fi operations; cannot approve own entries.

#### R-07 Housekeeper (with a supervisor bundle)

**Scope:** room operations. **Paid modules:** `operations.housekeeping_advanced` for inspections, assignment rules and performance; `inventory.procurement` for linen tracking.

- **My tasks:** assigned rooms and tasks, available offline; start, pause and finish with timestamps; notes.
- **Room status:** update cleaning state (dirty, in progress, ready for inspection).
- **Exceptions:** report damage or missing items, raise a maintenance request with photos, flag guest requests and do-not-disturb.
- **Consumption:** log linen and amenity use where inventory is entitled.
- **Supervisor bundle:** assign and reassign tasks, approve or reject inspections, view completion times and inspection pass rates.
- **Guardrails:** sees room number, occupancy state and flagged requests only; never folios, ID or contact details.

#### R-08 Maintenance staff

**Scope:** assigned property. **Paid modules:** `operations.maintenance`, `operations.utilities`, `operations.expenses`.

- **Work orders:** create, accept, update, escalate and resolve with urgency, SLA timers, room or asset link, photos and notes; a manager approves resolution.
- **Assets:** equipment register, service history and preventive schedules.
- **Costs:** vendor and parts costs on each order; expense requests.
- **Utilities:** generator diesel purchases and runtime hours, fuel stock, power source, meter readings and variance alerts.
- **Rooms:** request out-of-order blocks, which take effect on manager approval.
- **Guardrails:** sees room and asset data only; cannot approve own costs or unblock rooms.

#### R-09 POS cashier

**Scope:** assigned outlet and shift. **Paid modules:** `pos.sales`, `inventory.procurement`.

- **Shift:** open with float, close with tender count, record cash drops; discrepancies need manager approval.
- **Sales:** menus and price lists, orders, discounts within a limit, bill splitting, tenders (cash, card, transfer) and receipts.
- **Room charge:** post to an active stay with an authorized amount and an idempotency key. Retries never double-post or double-decrement stock.
- **Voids and refunds:** request with a reason; approval required above the limit.
- **Stock (with inventory):** receive deliveries, count stock, record wastage and adjustments, raise purchase requests.
- **Guardrails:** sees only the guest name and room needed for a room charge; no folio or ID access; reports limited to own shift.

#### R-10 Security personnel

**Scope:** assigned property, least privilege. **Paid modules:** `security.incidents`; `locks.issue` plus a provider key for lock audit.

- Incident log: create, read and attach evidence.
- In-house and key event logs; credential issuance history per room and stay with operator, terminal and device result.
- Lock audit trail where the vendor exposes it; tamper-resistant security events; emergency contact lists.
- **Guardrails:** read-only on locks and cannot issue or revoke keys; no financials or ID copies; sees guest names and rooms only as policy allows.

#### R-11 Network technician

**Scope:** Wi-Fi administration for assigned properties. **Paid modules:** `wifi.radius`, `wifi.vouchers`, `wifi.coa`, `wifi.analytics`, `wifi.local_edge`, `limits.wifi.nas.max`.

- **NAS:** register MikroTik devices; secrets are written once and never shown again; CoA settings; compatibility test results (Certified, Compatible, Unsupported).
- **Policies:** bandwidth profiles, quotas (per stay, per purchase, daily), concurrent device limits and session timeouts.
- **Operations:** voucher pool health, active sessions, disconnect and policy change, accounting ingestion lag, authentication diagnostics and outage-mode status.
- **Edge:** edge node health, version, last sync and outage log. The platform performs updates.
- **Migration:** run the RADIUS shadow-migration tool.
- **Guardrails:** no guest finance or ID; sees guests only as room, voucher and session.

#### R-12 Guest

**Scope:** own data at one tenant and property. **Paid modules (the hotel pays):** `guest.portal`, `wifi.tier_upsell`, `crm.loyalty`, metered messaging.

- View booking; modify or cancel per policy; pay a deposit through hosted checkout.
- Online check-in request with ID pre-capture and terms acceptance.
- Receipts and fiscal invoices; service requests (housekeeping, maintenance, late checkout).
- Wi-Fi voucher and status; buy a Wi-Fi upgrade.
- Loyalty history; consent and preference management; data access and deletion requests under the NDPA.
- **Guardrails:** access by signed token or one-time code; a wrong token reveals nothing about whether a booking exists.

#### R-13 Corporate client

**Scope:** its own company under a contract. **Paid modules:** `corporate.contracts`, `finance.corporate_credit`, `guest.portal`.

- Book within negotiated rates and allocations; manage rooming lists; view and cancel its own company’s bookings.
- Statements and ageing; invoices with TIN and fiscal references; credit limit and available credit; request changes.
- **Guardrails:** sees only its own company; no other company’s rates and no hotel internals.

#### R-14 Hotel developer (new in v1.1)

**Scope:** assigned properties. **Paid modules:** `api.public`, `limits.api.daily_calls`, `limits.api.keys.max`, `limits.webhooks.endpoints.max`.

- Create, rotate and revoke publishable and secret keys per property and environment; set CORS origins and IP allowlists.
- Manage webhook endpoints, rotate secrets, view delivery logs and replay deliveries.
- Use the sandbox with synthetic data; view usage against limits; use the OpenAPI documentation, SDK and changelog.
- **Guardrails:** no staff API access; guest data only through token-authorised responses; key actions are audited.

### 15.4 Acceptance criteria (AC-057 to AC-081)

| ID     | Scenario                                                            | Acceptance criterion                                                                                         |
| ------ | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| AC-057 | Feature called without its entitlement                              | API returns 403 `entitlement_required` with the missing key; UI hides the control; a direct call still fails |
| AC-058 | Module bought, user lacks the permission                            | Feature stays unavailable to that user                                                                       |
| AC-059 | User holds the permission, tenant lacks the module                  | Denied and logged                                                                                            |
| AC-060 | Entitlement resolution order                                        | Restricted tenant beats add-on; safety policy beats commercial override (matrix test)                        |
| AC-061 | Add-on cancelled mid-period                                         | Access ends at the effective date; data kept; export allowed                                                 |
| AC-062 | Downgrade below current usage (rooms, NAS, API keys)                | Warning and grace period; no data deleted; no booking or check-in blocked                                    |
| AC-063 | Role at property A acts on property B                               | Denied; tenant and property switching is authorised server-side                                              |
| AC-064 | Receptionist opens a guest ID                                       | Masked by default; full view needs `guest.identity.read_full`; every view audited                            |
| AC-065 | User approves own refund, rate override, expense or export          | Blocked                                                                                                      |
| AC-066 | Refund above threshold                                              | Needs manager approval; requester and approver recorded                                                      |
| AC-067 | Housekeeper API responses                                           | Contain no folio, ID or contact fields                                                                       |
| AC-068 | POS room charge without an active stay, then a retried valid charge | First rejected; retry never double-posts or double-decrements stock                                          |
| AC-069 | Cashier closes shift with a discrepancy                             | Needs manager approval                                                                                       |
| AC-070 | Security role attempts to issue or revoke a key                     | Denied; lock events shown only where the provider exposes them                                               |
| AC-071 | Network technician access                                           | No guest finance; NAS secrets never returned after save                                                      |
| AC-072 | Support access                                                      | Needs case, tenant consent, scope and expiry; expires automatically; visible to the tenant owner             |
| AC-073 | Platform entitlement override                                       | Needs reason, expiry and a second approver; appears in the tenant audit trail                                |
| AC-074 | Guest portal with a wrong token or code                             | Reveals nothing; no booking enumeration                                                                      |
| AC-075 | Corporate client login                                              | Sees only its own company’s bookings and statements                                                          |
| AC-076 | Developer keys                                                      | Bound to one property; a publishable key cannot call secret endpoints                                        |
| AC-077 | Wi-Fi module absent or ended                                        | Voucher actions hidden and return 403; in-house guests’ existing vouchers continue until expiry              |
| AC-078 | Guest opted out of messaging                                        | No SMS or WhatsApp sent; usage events idempotent; cost visible                                               |
| AC-079 | Starter tenant issues e-invoices                                    | Allowed; usage metered, never gated                                                                          |
| AC-080 | Custom role creation                                                | Cannot exceed the creator’s permissions                                                                      |
| AC-081 | Permission or entitlement change                                    | Effective within 60 seconds (cache invalidation); revoked tokens fail on the next request                    |

### 15.5 Dependencies and open items

- Plan composition (the I, A and C marks in §15.2) and all prices are commercial decisions to ratify; they are illustrative until then.
- Payment-mode entitlement keys wait for the integrated versus external gateway decision.
- The 60-second propagation target in AC-081 and the second-approver rule in R-01 are Defaults, changeable by ADR.
