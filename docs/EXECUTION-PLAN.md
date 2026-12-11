# HospitalityOS Execution Plan: Sections 1 – 3

This document defines the actionable, sequenced engineering plan to implement the remaining requirements from the **HospitalityOS Specification v1.0 & v1.1 Baseline**, updated with core partner and architecture decisions.

---

```mermaid
flowchart TD
    subgraph P1["Phase 1: In-Flight Backlog & Security Hardening"]
        P1_0["0. Test Suite Green Line (Public API, RADIUS, Partition)"] --> P1_1["1. Local Hardware Bridge Hardening & Multi-Encoder Support"]
        P1_1 --> P1_2["2. Offline Supervisor Conflict Queue & UI"]
        P1_2 --> P1_3["3. Guest Online Self Check-In Flow"]
        P1_3 --> P1_4["4. Public API v1 Completion & Webhook Events"]
        P1_4 --> P1_5["5. Automated Data Retention & Purge Engine"]
        P1_5 --> P1_6["6. Tenant Self-Service BYOG Gateways & In-App Diagnostics"]
        P1_6 --> P1_7["7. SaaS Billing Usage Metering & Auto-Dunning"]
        P1_7 --> P1_8["8. Entitlement Auto-Provisioning & Privileged MFA"]
    end

    subgraph P2["Phase 2: External Provider Integrations"]
        P2_1["1. Afri Invoice (SI + APP) Self-Service E-Invoicing Adapter"]
        P2_2["2. Multi-Partner Pluggable OTA Channel Manager Gateway"]
        P2_3["3. Smart Door Locks, Biometric Handles & FIAS Protocol Driver"]
        P2_4["4. Universal Hybrid PBX Gateway (Cloud 3CX + On-Premise AMI/Grandstream)"]
        P2_5["5. Mobile Digital Key Provider (BLE/NFC)"]
        P2_6["6. WhatsApp Cloud API Live Cutover & Termii Strictly-Only SMS Gateway"]
    end

    subgraph P3["Phase 3: Deeper Operations & Enterprise Modules"]
        P3_1["1. Energy, Utilities & Generator/Diesel Fuel Tracking"]
        P3_2["2. Banquets, Function Spaces & Event Orders (BEO)"]
        P3_3["3. Spa, Wellness & Appointment Scheduling"]
        P3_4["4. Shift Management, Cashier Drawer & Daily Checklists"]
        P3_5["5. Linen, Laundry & Par-Level Management"]
        P3_6["6. Enterprise IAM (SSO SAML/OIDC, SCIM) & Portfolio Roll-Up"]
        P3_7["7. Public Developer Portal & Generated TypeScript SDK"]
    end

    P1 --> P2
    P2 --> P3
```

---

## Strategic Architecture Principles & Confirmed Selections

> [!TIP]
> **1. Pure "Bring-Your-Own-Gateway" (BYOG) Model for Payments & E-Invoicing**  
> HospitalityOS operates strictly as software-as-a-service (SaaS) and a Technical Service Provider (TSP).
>
> - **Zero Financial Custody & Escrow:** Each hotel acts as its own Merchant of Record (MoR) with its own direct Paystack and Flutterwave accounts. Guest funds settle directly to the hotel's bank account (T+1).
> - **Self-Managed E-Invoicing (Afri Invoice):** The platform provides the transmission rails, fiscal validation, and signing drivers, while tenants configure and manage their own **Afri Invoice** credentials (API Key & Service ID) directly in their property settings.
> - **Regulatory Protection:** The platform holds no guest funds and custodies no fiscal keys, eliminating central bank (CBN) payment intermediary/escrow licensing requirements.
> - **SaaS Billing Separation:** SaaS subscription fees and metered add-ons are collected by the platform on a dedicated, platform-owned Paystack account, completely isolated from guest room revenues.

> [!NOTE]
> **2. Confirmed Provider Stack & Gateway Interfaces**
>
> - **E-Invoicing Partner (Gate G-2):** **Afri Invoice (SI + APP)** selected for clean REST integration, native B2B real-time pre-clearance, and B2C 24-hour asynchronous batch reporting.
> - **OTA Distribution (Gate G-4):** **Pluggable Multi-Partner Channel Gateway** (`ChannelGatewayInterface`) supporting hotel-selected providers (SiteMinder, RateGain, Cloudbeds, Channex).
> - **Telephony / PBX:** **Universal Hybrid PBX Gateway** (`PbxGatewayInterface`) supporting Cloud PBX (3CX Call Control API) and On-Premise PBX (Asterisk/FreePBX AMI, Grandstream UCM, Yeastar).
> - **SMS Provider:** **Termii Strictly Only** with automated Nigerian DND route delivery and Alphanumeric Sender ID support.

---

## Phase 1: In-Flight Technical Backlog & Feature Gaps

### 1.0 Immediate Green Line (Failing Tests & Baseline Stability)

- **Goal:** Return the automated test suite to 100% green before introducing new logic.
- **Public API Scope & Token Fixes:**
    - Fix test assertions in `tests/Feature/PublicApiKeyTest.php`: update `PublicApiKeyService::issue()` fixtures to explicitly include `availability.view`, `holds.create`, and `holds.release` scopes.
    - Resolve 422 errors on single-use quote token consumption in `PublicPaymentIntentService` and `InventoryHoldService`.
- **RADIUS & Partition Fixes:**
    - Fix `tests/Unit/RadiusCoatransportTest.php` facade resolution lifecycle.
    - Resolve constraint drops in `app/Console/Commands/PartitionTransactions.php` to handle inbound foreign keys dynamically (e.g. `relocations.compensation_transaction_id`).
- **Verification:** Run `php artisan test tests/Feature/PublicApiKeyTest.php` and verify all 21 tests pass.

### 1.1 Local Hardware Bridge Hardening & Multi-Encoder Architecture (`../lock-bridge`)

- **Goal:** Eliminate remote execution and bridge cross-wiring risks on physical encoder endpoints and prepare for multi-vendor lock SDKs.
- **Backend & Daemon Changes:**
    - Update [server.js](file:///F:/Projects/Herd/multi-branch-hotel-system/duowin-bridge/server.js) to enforce Bearer token authentication on `/encode`, `/revoke`, and `/extend` using timing-safe comparisons (`crypto.timingSafeEqual`).
    - Enforce default binding to `127.0.0.1` via `BRIDGE_HOST` environment variable.
    - Implement reconnect backoff on serial COM port disconnects.
    - Fix double-response timer bug and prevent concurrent request cross-wiring.
    - Structure bridge driver adapters to support DLL/native invocations for the lock libraries in `Biometrics for Hotels Doors/`:
        - **LockSDK V4/V5:** Wrap `LockSDK.dll` (`TP_Configuration`, `TP_MakeGuestCardEx2`, `TP_ReadGuestCardEx2`, `TP_CancelCardEx2`).
        - **BtLock / MF1:** Wrap `btlock57L.dll` / `btmf1usb.dll` for Mifare 1 card readers and encoders.
    - Provide [Dockerfile](file:///F:/Projects/Herd/multi-branch-hotel-system/duowin-bridge/Dockerfile) and operational runbook.
    - Update [DoorLockGatewayController.php](file:///F:/Projects/Herd/multi-branch-hotel-system/app/Http/Controllers/Settings/DoorLockGatewayController.php) to permit local HTTP loopback endpoints or require documented TLS sidecars.
- **Verification:** Pest test simulating bearer token rejection, timeout replay, and valid card encoding payload.

### 1.2 Offline Supervisor Conflict Resolution Queue (Spec v1.1 §6.4, AC-038)

- **Goal:** When two offline devices assign the same room during a network outage, the server accepts the first command and queues the second for supervisor resolution without double-booking.
- **Architecture:**
    - **Migration:** Add `resolved_by`, `resolved_at`, and `resolution_note` to `offline_commands` table.
    - **Backend:** Create `app/Http/Controllers/OfflineConflictController.php` with `index`, `resolve` (reassign room or trigger relocation flow), and `discard` actions.
    - **Frontend:** Create `resources/js/pages/offline/Conflicts.vue` displaying pending conflict commands, room collisions, device details, and one-click reassignment.
    - **Permissions:** Seed `offline.review` permission in `RoleSeeder` and assign to Branch GM and Front Desk Supervisor.
- **Acceptance Criteria (AC-038):**
    - When device B syncs an assignment for an already-occupied room, status becomes `conflict`.
    - The supervisor can reassign to another clean room or invoke `ReservationRelocationController`.

### 1.3 Online Self Check-In Flow (Spec v1.1 §4, §6)

- **Goal:** Enable arriving guests to complete digital check-in on their phone prior to physical arrival.
- **Architecture:**
    - **Routing & Security:** Signed temporary URLs generated via `GuestPortalController` sent via SMS/WhatsApp pre-arrival notification.
    - **Frontend:** Create `resources/js/pages/guest/Checkin.vue` capturing ETA, vehicle registration, and digital signature.
    - **Identity Capture:** Integrate [IdentityService.php](file:///F:/Projects/Herd/multi-branch-hotel-system/app/Services/IdentityService.php) to allow guest-origin file uploads with client-side downscaling and AES-256 encrypted storage.
    - **Front Desk Verification:** Add an "Online Check-Ins" tab to the Arrivals tape chart allowing front desk to verify uploaded ID and issue keys with one click.
- **Acceptance Criteria:**
    - Guest cannot access the check-in form without a valid HMAC signature.
    - ID documents are stored encrypted and restricted to authorized front desk staff.

### 1.4 Public Developer API Completion & Webhooks (Spec v1.1 §4, AC-048 to AC-051)

- **Goal:** Finalize the `/public/v1` API surface for hotel-built custom frontends and booking engines.
- **Architecture:**
    - **Reservation Confirmation:** Add `POST /public/v1/reservations` accepting verified payment intent IDs and converting inventory holds into confirmed bookings.
    - **Error Handling:** Register custom RFC 9457 `application/problem+json` exception renderer in `bootstrap/app.php`.
    - **Webhooks:** Implement queued webhook dispatching for:
        - `reservation.confirmed`, `reservation.modified`, `reservation.cancelled`
        - `payment.verified` (dispatched from `PaymentService`)
        - `hold.expired` (dispatched from `InventoryHoldService::releaseExpired`)
    - **SSRF Prevention:** Validate webhook endpoint IPs on initial registration and immediately before each HTTP dispatch, blocking private, loopback, and link-local ranges.
    - **Lifecycle Headers:** Middleware injecting `Deprecation` and `Sunset` headers for deprecated endpoints.
- **Acceptance Criteria (AC-048, AC-050, AC-051):**
    - Hold caps prevent inventory exhaustion.
    - Webhook replay attacks with stale timestamps (>5 min) are rejected.
    - Private/internal webhook destination URLs are strictly blocked.

### 1.5 Automated Data Retention & Purge Engine (Spec v1.1 §2 OD-14, §16)

- **Goal:** Enforce statutory data retention and NDPA privacy lifecycles automatically.
- **Architecture:**
    - **Purge Handlers:** Implement `app/Services/Retention/` handlers for:
        - `WifiSessionPurgeHandler`: anonymizes/deletes guest network session history older than tenant threshold.
        - `CallRecordPurgeHandler`: purges PBX extension logs.
        - `ConciergeMessagePurgeHandler`: purges WhatsApp/chat transcripts after guest stay closure.
        - `MarketingConsentPurgeHandler`: purges revoked marketing records.
        - `AuditLogPurgeHandler`: archives activity logs older than audit requirement.
    - **Scheduler:** Implement `RetentionRunJob` executing nightly on the `reports` queue.
    - **Tenant Scoping:** Link purge rules to tenant configuration in `retention_policies`.
- **Acceptance Criteria:**
    - Soft-deleted or expired records are purged in chunks without table lock spikes.
    - Purge runs are permanently recorded in an immutable compliance ledger.

### 1.6 Tenant Self-Service BYOG Gateways & In-App Diagnostics (ADR-010)

- **Goal:** Empower hotels to independently connect, test, and troubleshoot their own Paystack and Flutterwave merchant credentials without platform intervention.
- **Architecture:**
    - **Automated Credential Diagnostic:**
        - Add endpoint `POST /settings/payment-connections/{connection}/test` in [PaymentConnectionController.php](file:///F:/Projects/Herd/multi-branch-hotel-system/app/Http/Controllers/Settings/PaymentConnectionController.php).
        - Make a live test API call (Paystack `GET /transaction/totals` or Flutterwave `GET /v3/subaccounts`) using the stored or newly provided secret key to verify account status, test/live mode match, and merchant name.
    - **Webhook Diagnostic & Health Indicator:**
        - Add a "Send Test Webhook" diagnostic utility on [PaymentConnections.vue](file:///F:/Projects/Herd/multi-branch-hotel-system/resources/js/pages/settings/PaymentConnections.vue).
        - Show real-time indicator of the last received webhook timestamp and signature verification status.
    - **Tenant Boundary Protection (AC-043):**
        - Incoming webhooks at `/webhooks/{provider}/{connection_id}` reject any payload whose merchant reference belongs to another tenant/connection, preventing spoofing or credential mix-ups.

### 1.7 SaaS Billing Usage Metering & Auto-Dunning (Spec v1.0 §4, Spec v1.1 §12, AC-056)

- **Goal:** Measure metered tenant consumption and automate invoice generation and past-due handling.
- **Architecture:**
    - **Metering Service:** Implement `UsageMeterService` tracking monthly API calls, outbound SMS, and AI concierge conversation counts against plan quotas.
    - **Invoice Generation:** Update [BillingService.php](file:///F:/Projects/Herd/multi-branch-hotel-system/app/Services/BillingService.php) to aggregate base subscription fees + overage line items.
    - **Dunning Workflow:**
        - Day 1: Invoice issued.
        - Day 7 (Past Due): Warning notice dispatched.
        - Day 21 (Grace Period Expired): Tenant enters `restricted` state.
    - **Guest Protection Guard (AC-056):** When a tenant is restricted, block new bookings and admin modules, but keep checkout, folio settlement, door key encoding, and Wi-Fi access functional for in-house guests.

### 1.8 Entitlement Auto-Provisioning & Privileged MFA

- **Goal:** Ensure every property is properly licensed and enforce two-factor security on critical operations.
- **Entitlement Auto-Provisioning:**
    - Call `SubscriptionService::startTrial()` automatically inside `BranchWizardController` upon property provisioning.
    - Enable `ENTITLEMENTS_ENFORCE_WITHOUT_SUBSCRIPTION=true` across production configurations.
- **Mandatory MFA:**
    - Middleware `EnforceMfa` for users with sensitive permissions: `inventory.overbook.manage`, `finance.void`, `security.audit`, and `tenant.billing`.
    - Redirect users without configured 2FA / WebAuthn passkey to setup flow before permitting high-risk operations.

---

## Phase 2: External Provider Integrations

### 2.1 Afri Invoice (SI + APP) Self-Service E-Invoicing Adapter (Spec v1.1 §3, EI-1 to EI-8)

- **Goal:** Implement the official accredited NRS e-invoicing integration using **Afri Invoice** as the primary Access Point Provider and System Integrator.
- **Architecture & Work Packages:**
    - **Adapter Implementation:** Implement `App\Services\Fiscal\AfriInvoiceProvider` implementing `EInvoiceProviderInterface`:
        - `submit(FiscalInvoice $invoice, string $idempotencyKey): InvoiceTransmissionResult`
        - `status(string $providerReference): InvoiceStatusResult`
        - `issueCreditNote(FiscalCreditNote $creditNote): CreditNoteResult`
        - `reconcile(\DateTimeInterface $since): ReconciliationReport`
    - **Dual B2C / B2B Pipeline:**
        - **B2C Flow (Individual Stays & POS Outlets over ₦50,000):** Queued 24-hour asynchronous batch reporting via `/validate-invoice` and `/generate-qr`. Checkout is never blocked by external gateway latency.
        - **B2B Flow (Corporate Lodging, City Ledger & Events):** Real-time pre-clearance with buyer Tax ID (TIN) validation against the NRS directory before invoice finalization.
    - **Tenant Self-Service Credentials:**
        - Add UI fields in **Settings > Tax & Compliance** allowing each property to input their **Afri Invoice API Key**, **NRS Service ID**, and select environment (`sandbox` vs `live`).
        - Provide a one-click "Test Afri Invoice Connection" diagnostic verifying account credentials with Afri Invoice.
    - **Offline/Outage Fallback (EI-5, EI-6):**
        - If the provider is unreachable, queue invoices with exponential backoff.
        - Mark offline printed checkout folios as "Provisional - Not a Tax Invoice".
    - **Automated Reconciliation:** Nightly command `fiscal:reconcile-einvoices` updating QR codes and clearance stamps.

### 2.2 Multi-Partner Pluggable OTA Channel Manager Gateway (Spec v1.1 §2 OD-09, §11.3)

- **Goal:** Provide a flexible gateway interface supporting multiple channel manager partners based on each hotel's individual commercial subscription.
- **Architecture & Work Packages:**
    - **Universal Gateway Contract:** Define `App\Contracts\ChannelManagerGateway`:
        - `pushInventory(Branch $branch, Collection $dates): ChannelSyncResult`
        - `pushRates(Branch $branch, Collection $ratePlans): ChannelSyncResult`
        - `pushRestrictions(Branch $branch, Collection $restrictions): ChannelSyncResult`
        - `parseIncomingReservation(array $payload): NormalizedReservation`
    - **Driver Manager (`ChannelDriverManager`):**
        - Allows property configuration in **Settings > Channel Distribution** to select preferred partner:
            - **SiteMinder Driver** (ARI Push + Two-Way Reservation Sync)
            - **RateGain Driver** (Dhisco / DHIS messaging protocol)
            - **Cloudbeds Driver** (Cloudbeds Connect API)
            - **Channex Driver** (Fast JSON REST OTA gateway)
    - **Parity & Conflict Guard:** Single-source inventory ledger row-locking inside `DB::transaction` ensuring OTA bookings never exceed physical or overbooking capacity.

### 2.3 Smart Door Locks, Biometric Handles & PMS Interface (Spec v1.1 §9, ADR-015)

- **Goal:** Support physical keycards, smart biometric door handles, and standard PMS lock server protocols.
- **Work Packages:**
    - **Universal FIAS Protocol Driver (`FiasLockDriver.php`):**
        - Based on the `FIAS.ini` / `FIAS1.ini` protocol specifications found in `Biometrics for Hotels Doors/`.
        - Implement standard FIAS (Fidelio Interface Application Specification) TCP socket client connecting directly to the hotel's on-premise lock management server (e.g. TGLock, Adel, VingCard):
            - `KR` (Key Request): Automatically issues or extends a guest room card at check-in.
            - `KO` (Key Out): Revokes room access upon checkout.
            - `KD` (Key Delete): Clears card data on room relocation.
    - **LockSDK V4/V5 & BtLock Provider (`LockSdkProvider.php`, `BtLockProvider.php`):**
        - Native integration for the RF50/RF57/Adel Mifare card encoders (`LockSDK.dll`, `HSDApp.dll`, `btlock57L.dll`, `btmf1usb.dll`) using the local hardware bridge daemon.
    - **Biometric Handles & Smart Keypad Management:**
        - For door handles supporting numeric PINs, RFID cards, and biometric fingerprint access (e.g. TTLock, ZKTeco biometric handles):
            - Support time-bounded digital passcode generation (`issuePasscode`) synchronized to guest stay dates.
            - Deliver room access passcodes via the guest pre-arrival portal, WhatsApp concierge, and Termii SMS.
            - Biometric enrollment tracking flag (`is_biometric_enrolled`) in `DoorLockAuditLog` for on-site staff verification.
    - **Remaining Baseline Families:**
        - TTLock / TTHotel Systems Cloud API adapter (`TTLockProvider.php`).
        - Datacomm Express / ProUSB / Lord local encoder driver.
        - ZKTeco Hotel Lock SDK network adapter.
        - Universal manual-record mode (`AC-052`) for uncertified locks.

### 2.4 Universal Hybrid PBX Gateway (Cloud 3CX + On-Premise AMI / Grandstream)

- **Goal:** Pluggable PBX gateway supporting both modern cloud telephony and legacy on-premise PBX appliances.
- **Architecture & Work Packages:**
    - **PBX Gateway Contract (`App\Contracts\PbxDriver`):**
        - Standardized interface for CDR (Call Detail Record) event intake, extension-to-room mapping, and wake-up call scheduling.
    - **Supported Drivers in `PbxDriverManager`:**
        - **Cloud: 3CX Driver:** Ingests call events via 3CX Call Control API / webhook endpoints; supports extension status queries.
        - **On-Premise: Asterisk / FreePBX AMI Driver:** TCP socket daemon listening for `Cdr` and `Hangup` events on Asterisk Management Interface (port 5038).
        - **On-Premise: Grandstream UCM & Yeastar Drivers:** HTTP CDR push parser and syslog listener.
    - **Automatic Folio Posting:** Posts telephone call charge items directly to the active guest folio based on destination rate tables.
    - **Housekeeping Telephone Dial Codes:** Support dial codes (e.g. `*21` clean, `*22` inspected) directly from room handsets.

### 2.5 Mobile Digital Key Integration (Spec v1.0 §11.4)

- **Goal:** Allow guests to unlock room doors directly from their smartphone using BLE/NFC.
- **Work Packages:**
    - **Vendor Client Implementation:** Replace `FakeMobileKeyVendor` with production vendor SDK driver (Assa Abloy Mobile Access API or Salto JustIN Cloud).
    - **Key Lifecycle:** Generate and deliver encrypted digital key tokens to the guest's mobile session upon successful digital check-in.
    - **Revocation:** Automatically revoke mobile keys on checkout or room relocation.

### 2.6 WhatsApp Cloud API Live Cutover & Termii Strictly-Only SMS Gateway

- **Goal:** Complete production guest messaging infrastructure with strictly-enforced provider standards.
- **Work Packages:**
    - **Termii Strictly-Only SMS Driver:**
        - Implement `App\Services\Sms\TermiiSmsDriver` as the sole SMS transport across the entire system (displacing Twilio/generic drivers).
        - Support Termii DND (Do Not Disturb) bypass route (`dnd`) for transactional reservation OTPs and digital check-in links.
        - Tenant-level Alphanumeric Sender ID configuration with fallback to platform default.
        - Automated webhook listener for delivery status reports (DSR) and balance threshold alerting.
    - **Meta WABA Live Cutover:**
        - Transition from developer test numbers to verified WhatsApp Business Account (WABA).
        - Configure WhatsApp template messages for 24-hour customer service window compliance.
        - Implement queued delivery worker (`WhatsAppMessageDeliveryJob`) with exponential retry on 429/5xx codes.

---

## Phase 3: Deeper Operations Modules (Spec v1.0 Scope)

### 3.1 Utilities, Diesel & Energy Management (Spec v1.0 §3.9)

- **Goal:** Track generator run hours, diesel fuel deliveries, fuel tank dip levels, and grid kWh power costs.
- **Architecture:**
    - **Data Models:**
        - `generators`: Asset metadata, rated kVA, fuel consumption curve (liters/hour at load).
        - `fuel_logs`: Fuel deliveries, supplier invoices, dipstick tank readings, calculated consumption.
        - `generator_runs`: Start time, stop time, run hours, kWh produced, operator sign-off.
        - `utility_meters`: Grid power meters, daily meter readings, tariff rates.
    - **Analytics & Costing:** Calculate cost per run hour, generator efficiency, and fuel theft anomaly detection via [AnomalyService.php](file:///F:/Projects/Herd/multi-branch-hotel-system/app/Services/AnomalyService.php).
    - **UI Pages:**
        - `resources/js/pages/facilities/Generators.vue`
        - `resources/js/pages/facilities/FuelTracking.vue`

### 3.2 Banquet & Event Orders (BEO) / Function Spaces (Spec v1.0 §3.7)

- **Goal:** Manage conferencing, banquet halls, boardrooms, and catering service worksheets.
- **Architecture:**
    - **Data Models:**
        - `function_spaces`: Space name, square meters, seating capacities (theatre, banquet, u-shape, classroom).
        - `event_bookings`: Event name, organizer/client, space allocation, start/end timestamps, setup requirements.
        - `beo_sheets`: Banquet Event Orders detailing catering menus, beverage packages, AV requirements, seating layouts.
    - **Master Folio Billing:** Seamless posting of event deposits, catering heads, and room hire to corporate master folios or city ledger accounts.
    - **UI Pages:**
        - `resources/js/pages/events/Calendar.vue` (visual function space booking tape chart).
        - `resources/js/pages/events/BeoEditor.vue` (printable BEO worksheet for kitchen/banqueting staff).

### 3.3 Spa, Wellness & Activity Scheduling (Spec v1.0 §3.8)

- **Goal:** Comprehensive appointment booking for hotel spas, wellness centers, and recreational amenities.
- **Architecture:**
    - **Data Models:**
        - `spa_services`: Service menu (massages, facials, treatments), duration, pricing.
        - `spa_therapists`: Staff skills, roster, shift schedules.
        - `spa_treatment_rooms`: Facility rooms/cabanas and equipment availability.
        - `spa_appointments`: Guest appointment booking with status workflow (`scheduled`, `in_progress`, `completed`, `cancelled`).
    - **Folio Integration:** Charge directly to guest room folio or process via POS terminal.
    - **UI Pages:**
        - `resources/js/pages/spa/Schedule.vue` (multi-therapist calendar).
        - `resources/js/pages/spa/Appointments.vue`.

### 3.4 Shift Management, Cashier Drawer & Checklists (Spec v1.0 §3.10)

- **Goal:** Financial integrity at shift changeovers and standardized operational checklists for staff.
- **Architecture:**
    - **Cashier Shift Lifecycle:** Extend [CashierShiftService.php](file:///F:/Projects/Herd/multi-branch-hotel-system/app/Services/CashierShiftService.php):
        - Opening cash float verification.
        - Mid-shift cash drops with safe-drop envelopes and supervisor co-signatures.
        - Blind shift-end cash count (cashier enters counted currency without seeing system expected total).
        - Discrepancy flagging and over/short journal entries.
    - **Operational Checklists:** Configurable shift checklists (Front Desk AM/PM/Night, Housekeeping opening, Kitchen closing) with timestamped digital sign-offs.
    - **UI Pages:**
        - `resources/js/pages/cashier/ShiftClosing.vue`
        - `resources/js/pages/operations/Checklists.vue`

### 3.5 Linen & Laundry Tracking (Spec v1.0 §3.11)

- **Goal:** Track linen par levels, laundry processing cycles, and linen damage/depreciation.
- **Architecture:**
    - **Data Models:**
        - `linen_items`: Bed sheets, duvet covers, pillowcases, bath towels, hand towels with par stock targets.
        - `laundry_batches`: Movement between floors, laundry facility (in-house or outsourced), and clean storage.
        - `linen_discards`: Condemned/damaged linen logged with reason codes and cost write-off.
    - **UI Pages:**
        - `resources/js/pages/housekeeping/LinenManagement.vue`

### 3.6 Enterprise IAM & Portfolio Roll-Up (Spec v1.0 §5, §12)

- **Goal:** Support corporate hospitality groups operating multiple brand legal entities.
- **Architecture:**
    - **Enterprise SSO:** SAML 2.0 / OIDC authentication integration (Google Workspace, Microsoft Entra ID, Okta).
    - **SCIM 2.0 Provisioning:** Automated user account synchronization and role assignment from corporate directory.
    - **Portfolio Roll-Up Engine:** Unified multi-tenant reporting dashboard aggregating occupancy, ADR, RevPAR, and consolidated financials across distinct legal entities with explicit cross-tenant consent.

### 3.7 Developer Portal & Generated TypeScript SDK (Spec v1.1 §4.4)

- **Goal:** Provide external developers with first-class tools to build custom guest booking engines.
- **Architecture:**
    - **Interactive Docs Portal:** Embed OpenAPI 3.1 Swagger/Scalar documentation viewer under `/developer/docs`.
    - **Key Management UI:** Self-service creation, IP allowlisting, and rotation of publishable and secret API keys.
    - **Webhook Delivery Logs:** Real-time event log with manual retry buttons.
    - **TypeScript SDK Package:** Automated generation of `@hospitalityos/client` TypeScript package from the OpenAPI schema.

---

## Implementation Sequence & Verification Plan

| Stage                                         | Milestones                                                                                                                                                                                                                                                                                                                                                       | Status           | Primary Verification                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| :-------------------------------------------- | :--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | :--------------- | :------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Stage 1: P0 Backlog & BYOG**                | Test green line, hardware bridge hardening, offline conflict queue, online check-in, public API confirm + webhooks, tenant BYOG gateway test connection & webhook diagnostics.                                                                                                                                                                                   | **COMPLETED** ✅ | `php artisan test tests/Feature/PublicApiKeyTest.php`<br>`php artisan test tests/Feature/OfflineSyncTest.php`<br>`php artisan test tests/Feature/PaymentConnectionTest.php`                                                                                                                                                                                                                                                                                                |
| **Stage 2: Core Enhancements & Integrations** | Data retention purge engine, SaaS billing usage metering, auto-dunning, mandatory MFA, Termii strictly-only SMS integration, Afri Invoice adapter, Multi-partner OTA Gateway (SiteMinder/RateGain/Cloudbeds/Channex), Hybrid PBX Gateway (3CX + Asterisk AMI/Grandstream), FIAS lock driver + LockSDK V4/V5 + BtLock, smart handle PINs, Mobile BLE key vendors. | **COMPLETED** ✅ | `tests/Feature/AfriInvoiceProviderTest.php` (5 passed)<br>`tests/Feature/TaxComplianceControllerTest.php` (3 passed)<br>`tests/Feature/ChannelDriverTest.php` (4 passed)<br>`tests/Feature/SmartLockDriverTest.php` (4 passed)<br>`tests/Feature/HybridPbxTest.php` (4 passed)<br>`tests/Feature/MobileKeyVendorTest.php` (2 passed)<br>`tests/Feature/TermiiSmsTest.php` (5 passed)                                                                                       |
| **Stage 3: Deeper Operations Modules**        | Utilities/Diesel tracking (GeneratorService, FuelLog, Metering), Spa & Wellness booking & therapist schedule, Cashier blind shifts & safe drops, Operational Checklists, Linen tracker & laundry batches. Full MVC stack + Pest test coverage.                                                                                                                   | **COMPLETED** ✅ | 41 Pest feature tests passed (149 assertions):<br>`GeneratorServiceTest` (5 passed), `GeneratorControllerTest` (5 passed)<br>`SpaBookingServiceTest` (6 passed), `SpaControllerTest` (3 passed)<br>`ChecklistServiceTest` (5 passed), `OperationalChecklistControllerTest` (3 passed)<br>`LinenTrackingServiceTest` (5 passed), `LinenControllerTest` (3 passed)<br>`CashDropServiceTest` (4 passed), `CashierShiftBlindCloseTest` (2 passed)<br>`npm run build` verified. |
| **Stage 4: Enterprise & SDK**                 | SAML/OIDC SSO, Portfolio roll-up reporting, OpenAPI TypeScript SDK build.                                                                                                                                                                                                                                                                                        | Planned          | CI contract validation and OpenAPI schema export.                                                                                                                                                                                                                                                                                                                                                                                                                          |
