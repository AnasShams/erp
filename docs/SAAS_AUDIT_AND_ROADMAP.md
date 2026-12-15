# ERP to Multi-Tenant SaaS: Audit, Target Architecture and Roadmap

Status: audit and plan only. No source, database or dependency was changed to produce this file (this file is the only addition).
Legend: **[V]** verified in code this session, **[T]** verified by an earlier test run in this session (37/37 on PostgreSQL, 36 + 1 skipped on SQLite; not re-run for this report), **[A]** assumption, **[R]** recommendation.

---

## Deliverable 1: Existing architecture audit

| Area | Finding |
|---|---|
| Framework | Laravel `^13.17`, PHP `^8.3` [V] `composer.json`. README says Laravel 12 (stale). |
| Frontend | Server-rendered Blade, Bootstrap 5 pagination, no SPA, no API. `resources/views/{accounting,admin,auth,dashboard,invoices,layouts,partners,products,purchases,sales,stock}` [V]. |
| Backend | Thin controllers + services: `app/Services/{AccountingService,InvoiceService,Numbering,PurchaseService,SalesService,StockService}.php`. About 2,200 lines of PHP in app/ [V]. |
| Database | PostgreSQL (SQLite default in `.env.example` and for tests). ULID keys on all new tables. 11 migrations [V]. |
| Authentication | Email + password, session guard, `AuthController` rate limit 5/min per email+IP, session regenerated on login, disabled users blocked at login and signed out on next request (`EnsureUserIsActive`) [V]. No password reset routes, no email verification, no MFA, no registration [V: `routes/web.php`]. Demo logins printed on the login page (`resources/views/auth/login.blade.php:16`) [V]. |
| Authorisation | One `role` string per user. Permissions in `config/erp.php`, evaluated by `Gate::before` in `AppServiceProvider` via `User::hasPermission()`; routes use `can:` middleware [V]. Roles: admin, sales, purchasing, warehouse, accountant. Admin deliberately cannot run transactions. |
| Tenancy today | `organizations` -> `companies` -> `company_user` pivot. `users.organization_id` (one organisation per user) and `users.email` globally unique [V]. 14 business models use `BelongsToCompany` (global scope + `company_id` on create). 15 tables carry `company_id`, composite FKs `(company_id, x_id)`, and forced RLS policy on `app.company_id` [V migration 000008]. `SetCompany` middleware re-checks access every request and sets context [V]. |
| Tenant context | `App\Support\Tenant` stores id in Laravel hidden Context, copied to queued jobs, mirrored to PostgreSQL via `set_config(..., false)` (session-level) [V]. Known limit, already commented: breaks under transaction-mode PgBouncer. |
| Modules | Dashboard, partners (customers/suppliers), products, stock ledger and adjustments, sales orders, purchase orders, invoices/bills + payments, accounting (accounts, journal, trial balance), users, companies, roles (read-only), audit log [V routes]. |
| API | None. No `routes/api.php`; only web routes and `/up` health [V]. |
| Background jobs | `jobs` table migration exists, `QUEUE_CONNECTION=database`; no job classes, no scheduled tasks, no mail sent, no `Storage::` usage found in `app/` or `routes/` [V grep]. |
| File storage | None implemented. Helper `Tenant::path()` reserves `companies/{id}/...` prefix [V]. |
| Cache / sessions | `database` driver for both; `cache` and `sessions` tables are global, not tenant-keyed [V]. |
| Deployment | No CI directory (`.github` absent), no Dockerfile, `bin/setup-local.sh` for local only [V]. Production topology unknown **[missing info]**. |
| Tests | PHPUnit: AuthHardeningTest, ErpFlowTest, PermissionsTest, TenantIsolationTest (incl. RLS test, skipped off PostgreSQL), UndoTest [V]. Earlier run: 37/37 on PostgreSQL as a non-superuser role [T]. |
| Technical debt | Money in PHP floats (stored exact); average-cost rounding drift; receipt reaches ledger only at billing; audit log stores new values only, shows internal IDs, skips payments and journal entries; audit table is writable by the app role; role per user not per membership; `Tenant::account()` queries the company on every call; README stale; no password reset; no CI. |

### Module scope classification [V unless noted]

| Module | Scope today | Target scope |
|---|---|---|
| Dashboard | Company | Company (plus optional org roll-up later) |
| Partners, Products, Warehouses, Stock moves | Company | Company (optional org-shared catalogue later [A]) |
| Sales/Purchase orders and lines, Invoices, Payments | Company | Company |
| Accounts, Journal entries/lines | Company | Company |
| Sequences (document numbers) | Company | Company |
| Audit logs (business) | Company | Company; plus separate platform audit and cross-tenant access log |
| Users | Platform (organisation_id) | Global identity + memberships |
| Companies | Organisation | Organisation |
| Roles/permissions | Config file, per user | Per membership, DB-backed custom roles |
| Sessions, cache, jobs, failed_jobs | Global | Global tables, but keys/payloads must carry tenant context |
| Subscriptions, plans, invitations, access grants | Do not exist | Platform / organisation |

---

## Deliverable 2: Gap analysis

| Feature | Current state | Required state | Gap | Priority |
|---|---|---|---|---|
| Global identity | `users.email` unique globally, but `users.organization_id` ties a user to one org | One account, many organisation memberships | Add `memberships`; drop org from user | P0 |
| Org/company roles | One role string per user | Role per org membership, optional per-company override, custom roles | New tables; permission resolver | P0 |
| Org switching | None | Chooser at login + switcher | New | P1 |
| Company switching | Exists, access re-checked per request | Keep | Reuse | done |
| Tenant isolation (data) | App scope + composite FKs + forced RLS on company_id [V][T] | Add organisation-level boundary and RLS on org-owned tables | Partial: org tables (companies, memberships, grants) not under RLS | P0 |
| Org creation / registration | Seeder only | Self-service signup, email verification, onboarding | New | P0 |
| Invitations | Admin sets password directly | Signed expiring invites, resend, revoke | New | P0 |
| Password reset, email verification | Absent | Required | New (mail is `log` driver only) | P0 |
| MFA | Absent | Mandatory for privileged accounts | New | P1 |
| Platform admin portal | None, DB access | Separate guard, separate routes, audited | New | P0 |
| Support access | None | Time-limited, customer-approved, audited impersonation | New | P1 |
| Accounting-firm delegation | Not possible | Firm workspace, client portfolio, grants, requests, expiry, revoke, audit | New, largest feature | P1 |
| Subscriptions/entitlements | None | Plans, status, limits, central entitlement checks | New | P1 |
| Billing records | None | Subscription history, invoices; provider later | New (data model only) | P2 |
| URLs: path/subdomain/custom domain | Single host | Domain table, server-side resolution | New | P1 (subdomain) / P3 (custom) |
| Record-level (assigned customers) | None | Optional per-org setting | New | P2 |
| Audit log quality | New values only, no payments/journals, writable by app role | Old+new, immutable, all financial tables, actor type (internal/external/support) | Rework | P1 |
| File isolation | No files exist | Per-tenant prefix, signed URLs | Design now, build with first upload feature | P2 |
| CI, backups, monitoring | None found | Required | New | P0 for production |
| Money precision | PHP floats | Integer minor units or bcmath | Fix before customers | P0 (pre-existing) |

---

## Deliverable 3: Proposed architecture

**Decision [R]: stay on the current Laravel monolith with shared database, shared schema, PostgreSQL RLS.** No rebuild is warranted: the existing company scoping, composite FKs and RLS are sound and tested [T]. The new work is mostly additive tables and one change of meaning (user no longer belongs to one organisation).

### Isolation options compared

| Option | Pros | Cons | Verdict |
|---|---|---|---|
| Shared DB, shared schema + RLS | Cheapest, simplest migrations, one deploy, already built | Noisy neighbour, one bad query path = exposure (RLS mitigates), restore of one tenant is harder | **Start here** |
| Schema per tenant | Better logical separation | Migrations x N, connection/search_path complexity, catalog bloat past ~hundreds | Skip |
| Database per tenant | Strongest isolation, per-tenant restore, enterprise selling point | Cost, ops, cross-tenant firm features harder | Offer later only for enterprise; `Tenant` class is the seam |

### Model

```
Platform: platform_users ──< platform_audit_logs
            plans ──< plan_entitlements
Identity: users (global: email, password, mfa)
            └──< memberships (user, organization, role, status)   ← organisation-level access
                    └──< company_memberships (membership, company, optional role override)
Tenant:   organizations ──< companies ──< [business tables, company_id, RLS]
            organizations ──< domains
            organizations ──1 subscriptions ──< subscription_events, billing_invoices
External: organizations (type = firm | business)
            access_requests (firm_org -> client_org, status)
            access_grants (firm_membership or user, client_org, companies[], permissions[], read_only, expires_at, revoked_at)
            access_log (who, firm, client, company, action, time)
```

- **Organisation = tenant and primary security boundary. Company = legal entity inside it.** Matches your definition.
- **Global identity:** `users` keeps email unique, password hash (existing hashes carry over unchanged), adds MFA fields. `users.organization_id` and `users.role` become deprecated and are dropped only after cut-over.
- **Memberships:** `memberships(user_id, organization_id, role_id, status)` unique on (user, org). `company_memberships(membership_id, company_id, role_id nullable)`; null inherits the organisation role. This replaces `company_user`.
- **Permissions:** keep the current permission string vocabulary (`sales.create` etc.) and `Gate::before`, but resolve from (membership role -> permissions) in the database, cached per request. Roles become rows: system roles seeded from today's `config/erp.php`, plus custom roles per organisation. Add `export`, `approve`, `settings.manage` permissions.
- **External accountant access:** a firm is just an organisation of type `firm` with its own users. A client grants access: `access_grants` names the firm (or specific firm users), client companies, a permission set (templates: Accounting only, Sales & invoicing, Purchases & expenses, Inventory, Reports), read-only flag, expiry. The effective permission set of an external user inside a client = grant permissions intersected with a hard cap that never includes `user.manage`, billing, or grant management. The client's data stays in the client's organisation. Every request under a grant writes an `access_log` row and the client's audit entries carry actor type `external` plus the firm and user. Revocation sets `revoked_at`; the resolver checks it on every request (no cached trust), so it is immediate.
- **Firm workflow at 100+ clients [R]:** client portfolio table with search/status/filters; firm sends access request by client email or client sends invite code; client approves and chooses a template; firm user picks a client from a searchable switcher (not a dropdown); recent clients pinned; bulk expiry-renewal reminders; per-client assignment of firm staff. Pricing hook: count of active grants.
- **Platform admin:** separate guard and table (`platform_users`), separate route prefix and, later, separate host (`admin.yourerp.com`), mandatory MFA, IP allow-list optional. It does not reuse organisation admin roles. Roles: owner, administrator, support.
- **Support access [R]:** an organisation owner creates a time-boxed "support grant" (default 24 h); support staff may then enter read-only; every page view is logged to the tenant's audit trail with banner shown to tenant users. No hidden bypass; platform users have no business-table access without a live grant. Platform portal itself reads aggregates and metadata only.
- **Subscriptions / entitlements:** `plans`, `plan_entitlements(plan_id, key, value)` (e.g. `max_users`, `max_companies`, `modules.inventory`, `storage_mb`, `firm.max_clients`), `subscriptions(org, plan, status, trial_ends_at, current_period_end, grace_ends_at)`, `subscription_events` (history), `billing_invoices`. One service `Entitlements::can($org, 'modules.inventory')` / `limit($org,'max_users')` is the only place rules are read; modules and routes call it (a `feature:inventory` middleware). Per-org overrides table for negotiated deals. Payment provider fields (`provider`, `provider_customer_id`) nullable; no gateway code now.
- **Tenant resolution / URLs [R]:** table `domains(organization_id, host, type, verified_at, ssl_status)` with unique host. Resolve in a middleware from the HTTP host, never from a request parameter. Order of delivery: (1) common URL `app.yourerp.com` with org chooser (works on day one, needs nothing new); (2) wildcard subdomain `*.yourerp.com` via wildcard DNS + wildcard certificate, reserved-name list, validation `[a-z0-9-]{3,40}`; (3) custom domain via CNAME/TXT verification and automated certificates (Caddy on-demand TLS or a CDN). Because all three resolve through the same `domains` lookup, adding B and C needs no architecture change. Cookies: host-only session cookies per host, never `.yourerp.com` wide; SSO between hosts through a one-time signed token exchange at the common host.
- **Login flow [R]:** email + password (+MFA) -> if one membership, enter it; if several, organisation chooser -> company chooser (remember last choice). Session stores only user id; organisation and company are re-derived and re-authorised per request from memberships (current `SetCompany` behaviour, extended).
- **Account recovery:** reset links are per global user, single-use, 60-minute expiry, rate limited, always same response; reset invalidates all sessions; email change requires re-verification.

### RLS strategy

Today policies key on `app.company_id`. Add a second setting `app.organization_id` and policies on organisation-owned tables (companies, memberships, domains, subscriptions, grants). For external access, set `app.company_id` to the client company only after the grant check passes. Move `set_config` to transaction-local (`set_config(..., true)` inside a per-request transaction or `SET LOCAL`) if PgBouncer transaction pooling is adopted. Platform tables get no tenant policy and are reachable only by a separate DB role used by the platform guard; the application role cannot read `platform_*` tables.

---

## Deliverable 4: Database design

### New tables

| Table | Key columns | Notes |
|---|---|---|
| `memberships` | id, user_id, organization_id, role_id, status, invited_by | unique (user, org) |
| `company_memberships` | membership_id, company_id, role_id null | PK (membership, company); composite FK ensures company belongs to membership's org |
| `roles`, `role_permissions` | org_id null (system), name, permission | custom roles per org |
| `invitations` | org_id, email, role_id, company_ids, token_hash, expires_at, accepted_at, revoked_at | store hash only |
| `platform_users` | email, password, mfa, role | separate guard |
| `plans`, `plan_entitlements`, `subscriptions`, `subscription_events`, `billing_invoices`, `entitlement_overrides` | see above | provider-ready |
| `domains` | org_id, host (unique), type, verified_at, verification_token | |
| `access_requests`, `access_grants`, `access_log` | see above | `access_log` append-only |
| `platform_audit_logs`, `security_events` | actor, action, target, ip | append-only |
| `support_grants` | org_id, granted_by, platform_user_id, expires_at, scope | |
| `usage_counters` | org_id, key, value, period | storage, users, clients |

### Modified tables

| Table | Change |
|---|---|
| `users` | Remove `organization_id` and `role` after cut-over; add `mfa_secret`, `mfa_confirmed_at`, `last_login_at`, `status`. Email stays unique (case-insensitive: add unique index on `lower(email)`). |
| `organizations` | Add `type` (business/firm), `status` (active/suspended), `slug`, `country`, `owner_user_id` |
| `companies` | Add `status`, legal fields (VAT no., CR no.) later; `organization_id` already present |
| `audit_logs` | Add `actor_type`, `actor_org_id`, old values, `ip`; make insert-only for app role |
| `company_user` | Deprecated, migrated into `company_memberships`, dropped last |
| `sessions` | Keep; add `organization_id` index to allow "sign out everywhere for org" |

### Tables that need an organisation identifier

Business tables inherit organisation through `company_id` (a company belongs to exactly one organisation, composite FK keeps it consistent), so **no `organization_id` column is needed on the 15 RLS tables**; adding it would be denormalisation without benefit. New org-level tables above carry it directly. `cache`, `jobs`: no column; keys and payload context carry tenant (cache keys must be prefixed with `Tenant::path()`).

### Indexing

Unique (user_id, organization_id) on memberships; (organization_id, status); `domains.host` unique; `access_grants` (client_org, firm_org, revoked_at, expires_at); keep existing `(company_id, ...)` composite indexes [V]; `lower(email)` unique.

### Migration approach (existing data)

Staged and reversible, expand -> migrate -> contract:
1. **Backup** (`pg_dump` custom format + restore test on a scratch cluster). The user's current local data is in `erp_saas` (seed/demo) and `erp` (older, untouched).
2. **Inventory** counts per table and organisation, saved as a baseline checksum.
3. **Expand:** create new tables; add nullable new columns. Nothing removed.
4. **Backfill:** for every user create one membership in `users.organization_id` with role mapped from `users.role` to the seeded system role of the same name; for each `company_user` row create `company_memberships`; organisation owner = earliest admin. Passwords are untouched (same hash column).
5. **Dual-read:** permission resolver reads memberships, falls back to old columns behind a flag; run both and log differences.
6. **Validate:** row counts equal baseline, every user has >= 1 membership, no orphan companies, trial balance identical per company, full test suite on PostgreSQL.
7. **Contract (separate release, separate approval):** drop old columns/pivot.
8. **Rollback:** steps 3-6 are additive, so rollback = flip flag and drop new tables. Step 7 is the only irreversible one and needs a fresh backup immediately before.

---

## Deliverable 5: Permission matrix

Legend: V view, C create, E edit, D delete/cancel, A approve/confirm/post, X export, S settings. `-` none. External accountant column shows the **maximum** a client may grant; the actual grant is a subset.

| Module | Platform Owner | Platform Admin | Org Owner | Org Admin | Accountant | Sales Mgr | Sales Rep | Purchase Mgr | Warehouse Mgr | Warehouse Staff | Auditor | External Accountant |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Platform portal | all | all but owners | - | - | - | - | - | - | - | - | - | - |
| Tenant business data | none (support grant only, read-only) | none | by role below | by role below | | | | | | | | grant only |
| Organisation settings, billing | - | - | V C E S | V E S (no billing) | - | - | - | - | - | - | - | - |
| Users, invitations, roles | - | - | all | all (not owners) | - | - | - | - | - | - | - | - |
| Companies | - | - | V C E | V C E | V | V | V | V | V | V | V | V (granted) |
| Access grants to firms | - | - | all | all | - | - | - | - | - | - | V | - |
| Partners | - | - | V C E D | V C E D | V | V C E | V (assigned optional) | V C E | V | V | V | V C E (if Sales or Purchases granted) |
| Products | - | - | V C E D | V C E D | V | V | V | V C E | V C E | V | V | V C E (Inventory grant) |
| Stock ledger / adjust | - | - | V | V | V | - | - | V | V A | V (adjust with approval [A]) | V | V (Inventory grant) |
| Sales orders / invoices | - | - | V | V | V X | V C E D A X | V C E (own) | - | V (deliver) | V (deliver) | V | V C E A (Sales grant) |
| Purchase orders / bills | - | - | V | V | V X | - | - | V C E D A X | V (receive) | V (receive) | V | V C E A (Purchases grant) |
| Payments | - | - | V | V | V C A | V | - | V | - | - | V | C A (Accounting grant) |
| Journal / accounts / trial balance | - | - | V | V | V C A X S | - | - | - | - | - | V X | V C A X (Accounting grant) |
| Reports | - | - | V X | V X | V X | V X (sales) | - | V X (purchase) | V X (stock) | - | V X | V X (Reports grant) |
| Audit log | platform log only | platform log only | V | V | - | - | - | - | - | - | V | - (but is recorded in it) |

Notes: admin segregation of duties (cannot transact) is today's behaviour [V] and should remain a role default, not a hard rule. "Own/assigned customer" restriction for Sales Rep is an optional organisation setting backed by `partners.assigned_user_id` [R], off by default. Platform roles never appear inside tenant screens; only a live, owner-approved support grant gives Platform Support read-only access.

---

## Deliverable 6: Phased roadmap

Effort is one developer, in working weeks, including tests. Estimates are rough [A].

| Phase | Objectives and features | Backend / DB | Frontend | Security | Depends | Tests | Acceptance | Effort |
|---|---|---|---|---|---|---|---|---|
| **0 Foundations** | CI, backups, production DB role, `.env` hygiene, remove demo logins from login page, password reset + email (real mailer), fix money precision, audit log fix | CI workflow, `pg_dump` job, DECIMAL/bcmath in services, immutable audit insert-only grant | Login cleanup, reset screens | Rate limit reset, session-invalidate on reset | none | Existing suite on PostgreSQL in CI; money regression tests | CI green on PostgreSQL; restore drill done; reset works | 3-4 |
| **1 Global identity and memberships** | Memberships, company memberships, DB-backed roles, org chooser, resolver | New tables, backfill command (dry-run first), dual-read flag, `Gate::before` switched to resolver | Chooser, org switcher, role editor | Per-request re-authorisation, sessions revoked on membership removal | 0 | Unit: resolver; Integration: multi-org user; Migration: before/after checksums, rollback | Existing users log in unchanged; same permissions as before; one email can join two orgs with different roles | 4-5 |
| **2 Onboarding and invitations** | Signup, email verification, org + first company + first owner, wizard, invitations (hashed token, expiry, resend, revoke) | `invitations`, signup transaction using `Company::provision` | Register, verify, wizard, team page | Duplicate email handling that does not leak existence, token hashing, throttling, disposable-domain policy [A] | 1 | Signup flow, expired/revoked invite, duplicate org name | New business can sign up and invite staff without DB access | 3-4 |
| **3 Platform admin portal** | Separate guard, organisation list/create/suspend, users search, metrics, platform audit | `platform_users`, suspension middleware, DB role split | Admin dashboard | Mandatory MFA, no tenant data access | 1 | Authz tests: tenant users cannot reach; suspended org blocked | Owner manages tenants without DB access | 3 |
| **4 Entitlements and subscriptions** | Plans, trials, statuses, limits, `Entitlements` service, `feature:` middleware, usage counters, history | tables above; no gateway | Plan page, usage bars, upgrade prompts | Limits enforced server-side | 1,2 | Lifecycle (trial -> active -> grace -> suspended), limit-exceeded paths | Limits and module locks driven only by data | 3-4 |
| **5 Subdomain URLs** | `domains`, host resolution middleware, wildcard TLS, org chooser remains | domains table | Org slug setup | Host-only cookies, reserved names, no org id from client | 1,2 | Cross-host session isolation, wrong-host access | `bsi.yourerp.com` loads only BSI | 2 |
| **6 Accounting-firm delegation** | Firm org type, client requests, grants, templates, expiry, revoke, external audit | requests/grants/access_log, resolver extension, RLS company setting after grant check | Portfolio, approval screens, client switcher, "acting for" banner | Hard-capped permissions, immediate revoke, audit of every action | 1,3,4 | Revoked/expired grant, scope-limited grant, read-only grant, IDOR across clients | Firm works in two clients with different scopes; client sees every action | 6-8 |
| **7 Support access and monitoring** | Support grants, error/health/job views, security events | support_grants, logging | Support banner | Time-limited, audited, read-only | 3 | Expiry, audit visibility | No access without grant | 2-3 |
| **8 Business gaps for market** | VAT, credit notes, reports, PDFs, bank reconciliation, fiscal periods (separate roadmap) | | | | 0 | | | per feature |
| **9 Custom domains, enterprise** | Domain verification, automated certificates, optional DB-per-tenant for enterprise | | | | 5 | | | 3-4 |
| **Later** | Billing provider integration, ZATCA, Arabic/RTL, record-level restrictions, org-shared catalogue | | | | | | | |

Total through phase 7 is roughly 25-32 weeks for one developer [A]. Each phase ships separately behind flags.

---

## Deliverable 7: Risk assessment

| Risk | Type | Mitigation |
|---|---|---|
| Identity migration locks users out | Migration | Additive expand step, dual-read flag, dry-run command, rollback by flag, pre-migration `pg_dump` |
| Cross-tenant leak via external access path | Security | Grant check before `set_config`; hard permission cap; tests for revoked/expired/out-of-scope; RLS remains the backstop |
| Platform admin becomes a hidden backdoor | Security | Separate guard and DB role, no business-table access, support grants only, platform audit, MFA |
| Session-level `set_config` leaks context when pooled | Architecture | Move to transaction-local before any pooler; test with PgBouncer in staging |
| App DB role regains superuser/BYPASSRLS in production | Operations | Migration already refuses in production [V]; add startup assertion and CI check |
| Hard-coded rules in modules defeat entitlements | Compatibility | Single `Entitlements` service; lint/grep rule in CI |
| Float money errors surface in billing and tax | Data | Fix in Phase 0 |
| Audit log tampering | Security | Insert-only DB grants; hash chaining optional |
| Email enumeration on signup/reset | Security | Uniform responses, throttling |
| Subdomain takeover / host-header attacks | Security | Trusted host list, verified-domain table only, reserved names |
| One tenant's load degrades others | Performance | Composite indexes already tenant-led [V]; per-tenant rate limits; later read replicas; DB-per-tenant for outliers |
| Large firms (hundreds of clients) slow switcher | Performance | Server-side search, pagination, no preloading all clients |
| Roadmap too large for one release | Deployment | Phases above, flags, staging with production-like PostgreSQL |
| Production topology unknown | Operations | **Missing information:** hosting target, mail provider, PgBouncer use, backup policy. Needed before Phase 0 closes |

---

## Deliverable 8: Final recommendations

**Implement first:** Phase 0 (CI, backups, reset email, money precision, immutable audit) then Phase 1 (global identity and memberships). Everything else depends on identity, and the money fix is cheaper before customers exist.

**Can wait:** custom domains, DB-per-tenant, billing gateway, record-level restrictions, org-shared catalogues, per-company custom roles beyond override.

**Do not build yet:** microservices, separate databases per tenant, a general-purpose workflow engine, any hidden admin bypass, ZATCA (agreed later), Arabic/RTL (agreed last).

**Decisions to finalise before development**
1. Confirm shared DB + RLS as the baseline (this plan assumes yes).
2. Is a firm a normal organisation (`type = firm`) or its own entity type? Recommended: same table, `type` flag.
3. Permission model: fixed system roles plus custom roles per organisation, one role per membership with optional company override. Confirm.
4. Does the client approve each firm user individually or the firm as a whole? Recommended: firm as a whole, firm decides which staff, client can narrow to named users.
5. Default trial length and which plan limits apply to trials.
6. Production hosting, mail provider and domain for the common URL.
7. Pricing shape for firms (base + per active client) so entitlement keys are right.
8. Support-access policy (default duration, who may approve).

**Long-term maintenance:** every new table needs `company_id` or `organization_id` plus a policy (the existing `TenantIsolationTest` already fails otherwise [V]); every new feature must name its entitlement key; the permission vocabulary in `config/erp.php` becomes seed data and must stay stable because grants reference it; keep the PostgreSQL test run mandatory in CI.

### What was not verified
No browser run, no load test, no production environment (none exists), no review of `node_modules`/vendor, and no re-run of the test suite for this report. Mail, queue workers and storage have no implementation, so their isolation is a design requirement, not a tested property.

---

## Progress log

**Phase 0** done (money, password reset, audit trail, CI, backups).

**Phase 1** built, switched off by default (`ERP_USE_MEMBERSHIPS=false`):
- Tables `roles`, `role_permissions`, `memberships`, plus `company_user.role_id`. Deviation from the plan: `company_user` doubles as the company membership instead of a new `company_memberships` table (same behaviour, one table fewer, no second copy to keep in sync).
- System roles are copied from `config/erp.php` into the database (`Role::syncSystemRoles()`); the config stays the source until custom roles get an editor.
- The migration itself backfills one membership per existing user; `php artisan erp:backfill-memberships [--dry-run]` repeats it safely.
- With the flag on: organisation chooser when a user has several, per-organisation role, per-company role override. Users and companies admin screens work on the organisation being worked in.
- Known limits: an admin cannot yet add an existing account from another organisation (needs the Phase 2 invitation); roles cannot be created or edited in the UI; `users.organization_id` and `users.role` are still written (contract step comes after the flag has been on in production).

**Phase 2** built:
- `/register` creates organisation + first company + owner (new `owner` role = admin rights plus every working role; not assignable from the user form). The same answer is shown for a taken email (that address gets a password-reset link instead), so the form does not reveal who has an account.
- Email verification (`MustVerifyEmail`, signed link, works signed out); unverified users are held at `/email/verify`. The migration marks every existing account verified, and accounts an admin creates by hand are verified too.
- Invitations (`/invitations`): 7-day single-use link, only the SHA-256 hash stored, resend (issues a new link, old one dies), revoke, one open invitation per address. A new person sets name and password; an existing account must be signed in as the invited address and gets a membership in the new organisation without touching its home organisation.
- Skipped on purpose: the multi-step onboarding wizard (signup collects organisation and company name; company details come later), trials (Phase 4), disposable-email blocking, domain verification.

**Phase 3** built:
- Separate `platform` guard and `platform_users` table (owner / admin / support), sign-in `/platform/login`: password, then a time-based code (own RFC 6238 implementation, checked against the published test vectors). The authenticator must be enrolled at first sign-in, a code works once (replay refused), failures are throttled.
- Screens: organisations (search, companies, people count), organisation detail (companies, members, roles), global user search, platform audit log (sign-ins, failed attempts, suspensions, new platform accounts).
- Suspend / reactivate an organisation (reason required, audited). Suspended organisations are locked out on the next request, with and without memberships on, and hidden from the organisation chooser.
- Platform staff cannot reach tenant screens and tenant users cannot reach `/platform`; the portal reads only organisation, company, user and membership data, never business records.
- Left for later: a separate host/IP allow-list for `/platform`, managing platform accounts from the UI, disabling a tenant user from the portal, usage and plan limits (Phase 4), support-access grants and health/job monitoring (Phase 7), a database role that cannot read business tables for the portal.

**Phase 4** built (no payment provider, as agreed):
- Tables `plans`, `plan_entitlements`, `subscriptions`, `subscription_events`. Starter / Business / Firm are seeded from `config/erp.php` once; after that the platform portal (Plans) is the source and is never overwritten by a deploy.
- `App\Support\Entitlements` is the only place that answers "may this organisation do X?" (`can`, `limit`, `used`, `hasRoom`). Routes use `feature:module.sales` etc., the menu hides locked modules, user/invitation/company creation checks limits (pending invitations count). Nothing else in the code names a plan.
- Every new organisation gets a 14-day trial on Business. After `ends_at`: 7 days read-only (GET allowed, changes refused), then locked. Nothing is deleted. An organisation with no subscription row is locked, never free.
- Organisation admins see Plan & usage; the platform owner edits plans, and an organisation's plan, status, billing cycle and end date by hand, each change written to the subscription history and the platform audit log.
- Existing organisations were backfilled as active on Business with no end date.
- Left for later: payment provider and invoices (`billing_invoices`), automatic renewal and dunning, per-organisation overrides, storage enforcement (no uploads exist), firm client counting (Phase 6), self-service upgrade.

**Phase 6** built (accounting-firm access):
- An organisation now has a `type` (business or firm; chosen with a tick box at signup, firms start on the Firm plan) and a connection code. A firm enters a client's code to ask for access; the client's administrator approves with the terms, or declines.
- Terms the client sets: what the firm may do (Accounting, Sales, Purchases, Inventory, Reports), which companies, look-only or can-change, an optional end date. One live grant per firm and client; a new approval replaces the old one.
- Hard cap: `user.manage`, `audit.view` and `client.access` are never given to an outsider, whatever a grant says (`config('erp.external_forbidden')`). Look-only grants keep only the "view" permissions.
- Every request re-checks the grant (not revoked, not expired, both organisations active, the firm user still has `client.access`), so revoking or suspending takes effect on the next click. Only the granted companies can be opened.
- Firm side: Clients page (search, Open, waiting requests, `firm.max_clients` enforced, pending requests count). Banner "Working inside X for Y" with a way back. Client side: Accountant access page (code, requests, grants, End access, recent activity).
- Changes are labelled in the client's audit log with the firm (`via_org_id`, `grant_id`); every change request and each opening is written to `access_log`, which the client can read.
- Left for later: limiting a grant to named firm staff (today any firm person with the right can open it), time-boxed support access by the platform (Phase 7), firm-wide dashboards, expiry reminders, `access_log` is not yet append-only at database level, browsing (GET) is not logged except the opening.

**Phase 7** built (support access; monitoring not done):
- An organisation's administrator opens a support window under Support access (1 to 168 hours, default 24, optional note) and can close it early. Platform staff, any role, see "Enter, read-only" on the organisation page only while a window is open; without one there is no way in.
- Inside, platform staff act as a stand-in user (`SupportSession` middleware, nothing stored): every company of the organisation, all "view" permissions, never `user.manage` or `audit.view`; any change request is refused. The window, the staff account and the platform sign-in are re-checked on every click, so closing, expiry or disabling the staff account ends it at once. Plan locks do not apply, so a locked account can still be looked at.
- Entering is written to the platform audit log; every page opened is written to `support_access_log`, which the organisation reads on its Support access page. A banner shows on every page during a support view.
- Left for later: error, job and health views and alerting (needs an external service such as Sentry and an uptime check, best set up with the real domain); the platform portal still reads organisation metadata without a window, as before; the log is not append-only at database level; a window covers all companies of the organisation.

**Phase 8, first slice** built (VAT and credit notes; the rest of Phase 8 is still open):
- Each company has a VAT rate (Companies page, per company, with its registration number). Rate 0 changes nothing. New invoices and vendor bills store amount before VAT, VAT, total and the rate used. Sales post Dr Receivable / Cr Sales + Cr VAT payable (2100); bills post Dr Inventory + Dr VAT receivable (1300) / Cr Payable. Both accounts are added to every existing company by the migration and to every new one.
- Credit notes (customer and vendor): a net amount plus VAT at the document's own rate, up to the open balance, on an open document. They reverse sales/inventory and VAT and reduce what is owed; payments and the open balance now take credits into account, a fully credited unpaid document becomes "credited". A credited document cannot be voided. Needs `invoice.void` (accountants).
- VAT report (Accounting menu): output VAT on invoices less credit notes, input VAT on bills less credit notes, and VAT to pay or reclaim for a date range.
- Left for later in Phase 8: per-line and per-product VAT (zero-rated, exempt), VAT on stock adjustments and expenses, goods returned to stock from a credit note, undoing a credit note, the filed-return layout, PDFs and printing, other reports (profit and loss, balance sheet, ageing), bank reconciliation, fiscal periods and closing, ZATCA invoice format.

**Phase 8, second slice** built (reports and printable documents; no migration):
- Accounting menu: Profit and loss (date range), Balance sheet (as of a date; profit not yet closed shows as its own equity line so it balances, and the page warns if it does not), Receivables ageing and Payables ageing (open balance by days past due: not due, 1-30, 31-60, 61-90, over 90, per customer or vendor). All read the ledger or open documents; "Print / save as PDF" uses the browser, with the menu hidden when printing.
- Invoices and bills have a Print / PDF page: company name and VAT number, partner, lines, amount before VAT, VAT, total, credits, payments, balance due, credit notes listed.
- Fixed in passing: the new VAT report compared dates as text and would have dropped documents dated on the last day of the range.
- shortcut: PDFs come from the browser's print dialog, not a server-side PDF library, so nothing can be emailed as an attachment yet; Arabic and RTL (last phase) are also easier to get right in the browser than in a PDF library. Add a server-side PDF when emailing invoices is needed.
- Left for later: cash flow, general ledger and customer statements, export to Excel/CSV, comparison periods, printing orders and credit notes on their own, ZATCA QR code, company logo and bank details on invoices.

**Phase 8, per-line VAT** built:
- Each product is standard-rated (the company rate), zero-rated or exempt (Products form). New invoices and bills add VAT only on the standard-rated lines and remember the zero-rated and exempt net amounts; the print page and the VAT report show them separately.
- Credit notes now take their share of the document's own VAT (in proportion), so they are right for mixed documents; a full credit returns exactly the VAT charged.
- Existing documents and products count as standard-rated. A change to a product's treatment affects only documents created afterwards.
- Left for later: more than one standard rate (only the company rate), treatment overridden per order line, credit notes split by treatment in the report, reverse-charge and imports, VAT on stock adjustments and expenses.

**ZATCA QR code** (Phase 1 of e-invoicing, no migration):
- The print page of a customer invoice shows the QR code ZATCA requires: seller name, VAT number, date and time (UTC), total with VAT and VAT amount, in tag-length-value form (`App\Support\ZatcaQr`). The payload is tested against the published example and counts Arabic names in bytes. It shows only when the company has a VAT number; bills never get one.
- The VAT number is now validated (15 digits, starting and ending with 3).
- New dependency: `bacon/bacon-qr-code` (pure PHP, SVG output, no extensions).
- shortcut: this is the simplified-invoice QR only. Phase 2 (signed XML, invoice hash and chain, ZATCA certificate, clearance of standard invoices and reporting within 24 hours of simplified ones, ZATCA's own QR with signature) needs a ZATCA developer-portal account and a certificate decision, and is not started. The timestamp is the moment the invoice record was created, not a separate issue time.
- Not related to this change: `composer audit` reports advisories on `laravel/framework` and a few other packages that were already installed. Run `composer update` and the test suite soon.

**Phase 8, fiscal periods and bank reconciliation** built:
- Close periods (Accounting menu, `period.close`, accountants and owners): the books are closed through a chosen date (must be before today). While closed, no entry can be posted on or before it: manual entries, payments and invoices dated in that period are refused with a clear message. Reversals are dated today, so undoing something from a closed period lands in the open one. Closing or reopening is a row in `period_closings` (who, when, note); nothing is overwritten.
- Bank reconciliation (`bank.reconcile`): import a CSV statement (date, description, amount; money in positive), a file is imported once and a file with any bad line imports nothing. Auto-match pairs lines of the same amount within 7 days, one to one. Manual match needs the same amount and an unused posting. Undo removes a match. The page lists statement lines with no match and bank postings with no statement line.
- Existing roles are re-synced by the migration, which also gives owners the Phase 6 `client.access` permission if it was missing.
- shortcut: one bank account per company (the "bank" account role); CSV only; no statement balances or opening balance check; no split or combined matches (one deposit for several customer payments); a closed period does not stop stock movements or status changes on documents, only postings.
- Left for later: matching one statement line to several postings, creating the posting from a statement line (bank fees, interest), statement balance check, per-period (month) reports, year-end closing into retained earnings, locking by role.

**Loose ends closed:**
- A firm can name which of its own people may open each client (Clients page, `user.manage`); nobody named means everyone with the right. Checked on the list, on opening, and on every click inside, so removing someone ends their session in that client at once. Migration adds `access_grants.assigned_user_ids`.
- First backup run against the local `erp_saas` with a separate `erp_backup` role (BYPASSRLS, read-only); the restore check passed. Its credentials are in the local `.env` only. Backups are still on this machine.
- Testing guide: Parts 3 to 5 replayed by script, figures confirmed after the money and VAT changes; gaps that are fixed were removed; Part 13 added for VAT, credit notes, reports, closing and bank (not yet walked by a person).

**Housekeeping:** `docs/SAAS_WALKTHROUGH.md` (signup, invitations, roles, platform portal, plans, firms, support, several organisations; not yet walked by a person). `php artisan erp:wipe-tenant-data` empties all organisations, users and business records while keeping plans, platform accounts and the code; it does nothing without `--confirm-database=<name>`; procedure for the Render database is in `docs/DEPLOY.md`.
