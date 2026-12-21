# ZATCA Phase 2 (Fatoora e-invoicing): plan

Status: plan only, nothing built. Decisions below are settled on the defaults (section 4). The sandbox API contract (section 1a) is verified from the Swagger PDFs in `docs/zatca/`. Written from ZATCA's own documents kept in `docs/zatca/` (Developer Portal Manual, Detailed Technical Guideline, Security Features Standards v1.2, XML Implementation Standard 2023-05-19, Data Dictionary, SDK 3.0.8 / 203). Each fact below says where it comes from. "Not verified" means it is not in those files and must be checked in the sandbox's Swagger pages (they need the portal login).

## 1. How ZATCA works, in short (verified in the documents)

- Each company registers one or more **EGS units** (our software, per company or branch). Onboarding gives each unit a certificate (the **CSID**) and a **secret**.
- Onboarding steps (Technical Guideline 3.3): taxpayer generates a 6-digit **OTP** in the Fatoora portal (valid 1 hour, up to 100 at a time) → our software makes a **key pair and CSR** → sends CSR + OTP → gets a **Compliance CSID** → sends test documents → gets a **Production CSID**.
- The compliance test needs **3 documents** per invoice type the unit declares: invoice, debit note, credit note, standard (B2B, type `1000`) and/or simplified (B2C, type `0100`).
- A failed or incomplete compliance run means starting again with a new OTP and CSR.
- **Standard (B2B) invoices are cleared**: sent to ZATCA first, which validates, stamps and returns the XML and QR code, and only then go to the buyer. **Simplified (B2C) invoices are reported**: issued to the customer at once, then sent to ZATCA **within 24 hours**.
- Calls use **Basic authentication** with the CSID as user and the secret as password, plus the header `accept-version: v2` (V2 is the only valid version). Clearance is `POST /invoices/clearance/single` and reporting is `POST /invoices/reporting/single`. Reporting takes `invoiceHash` and `invoice` (base64 XML); the portal steps also list the invoice UUID. Responses carry `status`, `warnings` and `errors`.
- Hash, signature and QR rules (Security Standards v1.2): SHA-256; ECDSA, 256-bit (curve secp256k1 in the SDK files); XAdES enveloped signature, level B-B; the hash is taken after removing three parts of the XML (`UBLExtensions`, the `Signature` element, and the `AdditionalDocumentReference` whose ID is `QR`); canonicalisation C14N 1.1.
- **QR code, 9 tags**: 1 seller, 2 VAT number, 3 timestamp, 4 total with VAT, 5 VAT total, 6 hash, 7 signature, 8 public key, 9 ZATCA's stamp signature (simplified invoices only). We have tags 1 to 5 today.
- Each invoice needs its own **UUID**, an **invoice counter (ICV)** that is never reused, and the **hash of the previous invoice (PIH)**. A rejected invoice's UUID and ICV are not reused. The first invoice's previous hash comes from the SDK's `Data/PIH/pih.txt`.
- Type codes: `388` invoice, `383` debit note, `381` credit note; subtype `0100000` standard, `0200000` simplified. Credit and debit notes must state a reason and refer to the original invoice.
- Sandbox rule: every VAT number needs its own test CSID, and the number in the CSR, the XML and the QR must match (dummy numbers are fine).

## 1a. Sandbox API contract (verified from the Swagger PDFs)

Base URL (sandbox): `https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal`. All calls send `Accept-Version: V2`; `Accept-Language: en|ar` is optional. Calls after onboarding use HTTP Basic auth: user = `binarySecurityToken`, password = `secret`.

| Step | Call | Auth | Request | Response |
|---|---|---|---|---|
| Compliance CSID | `POST /compliance`, header `OTP` | none | `{"csr": base64}` | `requestID`, `dispositionMessage` ("ISSUED"), `binarySecurityToken`, `secret` |
| Compliance check | `POST /compliance/invoices` | compliance CSID + secret | `{"invoiceHash", "uuid", "invoice": base64 XML}` | `validationResults` (info, warning, error messages, status PASS/WARNING/ERROR), `reportingStatus` or `clearanceStatus` |
| Production CSID | `POST /production/csids` | compliance CSID + secret | `{"compliance_request_id": "<requestID>"}` | same shape as compliance CSID response (new `binarySecurityToken`, `secret`) |
| Renewal | `PATCH /production/csids`, header `OTP` | current production CSID | `{"csr": base64}` | new certificate |
| Clearance (B2B) | `POST /invoices/clearance/single`, header `Clearance-Status: 1` | production CSID | `{"invoiceHash", "uuid", "invoice"}` | `clearanceStatus` CLEARED / NOT_CLEARED, `clearedInvoice` (ZATCA-stamped XML, base64), `validationResults` |
| Reporting (B2C) | `POST /invoices/reporting/single`, header `Clearance-Status: 1` | production CSID | same | `reportingStatus` "REPORTED", `validationResults` |

Status codes: 200 OK; 202 accepted with warnings (still cleared or reported); 208 hash already submitted; 303 returned when clearance is switched off for the taxpayer (use reporting instead); 400 validation errors (the error list names the rule, e.g. `BR-KSA-14`); 401 wrong credentials; 406 not acceptable; 500 server error.

The sandbox's production CSID call fails until the compliance documents have been sent (the manual says this can be tested with a special input). The `binarySecurityToken` is a base64 certificate that has to be decoded before use in the XML signature.

CSR fields (Developer Portal Manual 5.3): common name, EGS serial number in the form `1-<maker>|2-<model>|3-<serial>`, organization identifier (VAT number, 15 digits starting and ending with 3), organization unit (branch name), organization name, country (2 letters), invoice type map `TSCZ` (`1100` = standard and simplified; `1000`, `0100`), location, industry. Keys: ECDSA on curve secp256k1, signature SHA-256.

## 2. What the ERP has and lacks (checked in the code)

| Needed by ZATCA | In the ERP today |
|---|---|
| Seller VAT number and name | VAT number in company settings; name yes |
| Seller address, commercial registration number | **Missing** |
| Buyer VAT number and structured address (B2B) | **Missing.** Partners have one free-text address and no VAT number |
| B2B or B2C per customer | **Missing** |
| Invoice lines | Invoices keep totals only; lines come from the sales order |
| Credit note lines | Not stored; derived from the original invoice in Step 2 |
| Issue date and time | Date only |
| Per-line VAT category (S, Z, E, O) and exemption reasons | Categories exist (migration 18); exemption reason codes to check |
| UUID, counter, previous hash, stored XML, status | **Missing** |
| Encrypted keys, certificate and secret | **Missing** |
| Debit notes | Not built (not needed to start; the compliance test asks for one if we declare the type, see decisions) |

## 3. Plan, in order

**Step 0. Preparation (done).** Swagger pages saved in `docs/zatca/`; SDK installed locally (`docs/zatca/sdk/`, git-ignored; run its `install.sh` once, it rewrites the Windows paths in its config). It validates, hashes, signs and builds the QR offline, and is the checker for our own code.

**Step 1. Data (written, not yet applied to the local database).** Migration `000022`: buyer fields on partners (B2B flag, VAT number or other ID, structured address); `einvoice_units` (one per company: encrypted keys and secrets, counter, last hash); `einvoice_documents` (one per issued invoice or credit note: UUID, counter, hashes, XML, QR, ZATCA's answer, status; kept out of the invoice tables so their audit trail stays small). Seller details (commercial registration and address) live in the company settings and are edited on the Companies admin page; buyers on the partner form. Row-level security on both new tables. Format rules checked on save (15-digit VAT, 4-digit building, 5-digit postal code); "required for ZATCA" checks happen when an invoice is issued, so existing screens keep working. Credit note lines are not stored: the XML step builds them from the original invoice's VAT split.

**Step 2. XML builder (done).** `App\Services\Zatca\InvoiceXml` builds the unsigned UBL 2.1 XML for a customer invoice or credit note (standard `0100000` for business customers, simplified `0200000` otherwise; VAT categories S, Z, E; ICV, PIH and UUID supplied by the caller). It refuses with a plain message when seller or buyer details are missing. Checked with ZATCA's own offline validator through `scripts/zatca-validate.sh`:
- standard invoice, simplified invoice, credit note, zero-rated invoice: XSD, EN 16931 and KSA rules **pass**.
- The validator's rules (2021 version) are stricter than the 2023 standard in two places, so we collect the **additional number** (4 digits, from the Saudi National Address) for seller and buyer and the buyer's **region**.
- Open: (a) a document mixing standard-rated and zero-rated/exempt lines fails SDK rule BR-S-10, which looks over-broad (it fires on any reason code anywhere once any standard-rated line exists); the real sandbox decides in Step 4. (b) The SDK's signature check fails on simplified invoices signed with its bundled sample certificate (expired April 2024, other VAT number); recheck in Step 3/4 with our own sandbox certificate.
- Known limits: one default reason code for zero-rated and one for exempt lines (`config/erp.php`), credit notes are one line per VAT category, issue time uses the application's time zone.

**Step 3. Hash, sign, QR (done).** `App\Services\Zatca\InvoiceSigner`, all in PHP, no Java needed at run time. Proven against the SDK on the same invoices: identical invoice hash (so PHP's C14N 1.0 is enough), identical certificate digest, issuer name and serial. What the SDK taught us, now in the code:
- The signature is ECDSA/SHA-256 over the **raw 32 byte invoice hash**.
- The certificate digest and the signed-properties digest are **base64 of the hex text** of the SHA-256.
- The signed properties are hashed as a fixed text (exact indentation, `ds` declared on every `ds` element, `DigestMethod` self-closed), not as canonical XML.
- `problems()` re-checks a signed invoice on its own (hash, signature against the embedded certificate, both digests); a test runs it on an SDK-signed invoice kept in `tests/Fixtures/zatca/`.
- Run the SDK on **Java 17** (the script picks it): the SDK is built for it.

Open for Step 4 (the sandbox decides):
- **QR tags 7 to 9: settled by the real sandbox.** The gateway wants the Security Standard's layout (7 signature, 8 public key, 9 CA stamp, simplified only) and rejected the SDK's own (7 public key, 8 and 9 = R and S). The SDK is out of date on this; the code uses the standard's layout only. Tag 7 is the signature as base64 **text** (guideline 6.2 shows `4d 45 55 43` = "MEUC"); tags 8 and 9 are raw DER bytes. The SDK validator will now flag the QR; ignore that.
- The SDK's signature check fails on simplified invoices even for its **own** output (its sample certificate expired in 2024); ours verifies with OpenSSL. Recheck with our sandbox certificate.
- Standard invoices get a QR too, but ZATCA replaces it when it clears them.

**Step 4. Onboarding (done: the sandbox issued the production certificate on 2026-12-21; ZATCA did not ask for a debit note sample).** Screen at Settings > E-invoicing (`/einvoice`), three buttons in order:
1. **Get compliance certificate.** Makes the key and CSR in PHP (`Zatca\Csr`, same structure as the SDK's CSR), sends it with the one-time password from the Fatoora portal (`Zatca\Gateway`), stores the certificate and secret encrypted. The OTP is never stored.
2. **Run compliance check.** `Zatca\Onboarding::check` makes sample documents (standard and simplified invoice, each with a credit note) inside a database transaction that is rolled back, signs them and sends them to `/compliance/invoices`; the screen lists ZATCA's messages. Nothing reaches the books.
3. **Get production certificate.** Exchanges the compliance request ID for the production certificate; the unit becomes `active`.
Tested with ZATCA's answers faked (`EinvoiceOnboardingTest`). Needs the company VAT number and seller details first.

First real sandbox run (2026-12-21), the compliance check:
- Accepted: XSD, certificate request and template name, hash, signature, previous-invoice hash, document structure. No complaint about a missing debit note (so far; the production certificate call may still).
- BR-KSA-84: the standard rate must be 5% or 15%. The samples now always use 15%. **Real invoices still use the company's own rate**; add a check that refuses any other rate before the first real invoice is sent (Step 5).
- BR-KSA-F-13 (warning): the seller's commercial registration number must be 10 digits; now enforced on the form.
- QR errors on simplified documents: fixed by the layout above. Second run: both standard documents PASS. The `invoiceTimeStamp_QRCODE_INVALID` warning on simplified documents came from writing UTC clock time as the issue time; per XML standard 7 / BR-KSA-70 an issue time without a zone suffix is Saudi local time, so the XML now carries Riyadh time and the QR converts it to UTC. Confirm on the next run.

**Step 5. Send (built, tested with faked ZATCA answers; not yet run against the sandbox).** `Zatca\Einvoicing`:
- Every customer invoice and credit note of a registered company is queued when it is made (`einvoice_documents`, status `pending`). Nothing is queued for a company without an active unit.
- After the page is sent, `process()` signs each waiting document with the next counter number and the previous hash (under a row lock, so numbers are never reused or skipped), then sends it: standard documents to clearance (ZATCA's stamped copy is kept), simplified ones to reporting. Everything goes out in order.
- Statuses: `pending` (waiting, or ZATCA unreachable: retried, the same signed document is resent), `blocked` (cannot be built: missing buyer or seller data, or a VAT rate other than 5% or 15%; no counter number used; fix the data and send again), `cleared` / `reported`, `rejected` (ZATCA's messages are shown; sending again builds a new document with a new number).
- A signed invoice cannot be voided (issue a credit note); one that was never signed or was rejected can.
- Screens: status and a "Send again" button on each invoice; a documents list with "Send waiting documents now" on Settings > E-invoicing; a dashboard warning (red after 20 hours, ZATCA's limit is 24); the print shows ZATCA's QR code, and a warning until a standard invoice is cleared.
- `php artisan einvoice:send-pending` sends everything waiting for all companies. **Needs to run every few minutes** (a scheduler or cron job) once hosting is chosen; until then only new activity and the manual button trigger sending.
- shortcut: sending runs after the response in the same request. On a host where the browser waits for the whole script (plain Apache module), a ZATCA outage can delay that one page by up to 30 seconds. A real queue worker fixes it.
- Not done: debit notes, a "reporting within 24 hours" hard stop, per-line exemption reasons, showing credit note status on the credit note itself.

**Step 6. Simulation, then production (built, tested with faked ZATCA answers; the real simulation and production runs are yours to do).**
- **Moving up:** on Settings > E-invoicing, "Start registration over" clears the current certificate and restarts the counter, then Step 1 is done again with the next environment and a real Fatoora one-time password. Each environment keeps its own documents and its own counter (`einvoice_documents.environment`). Refused in production (it would discard the live certificate) and while documents are waiting.
- **Renewal:** "Renew the certificate" (new one-time password from Fatoora, `PATCH /production/csids`). Counter and hash chain carry on; the old certificate stays if ZATCA refuses.
- **Go-live check** (on the same page): company details, VAT rate 5 or 15, registered in production, certificate valid for 30 more days, nothing waiting or rejected, at least one document accepted, and the sending job has run in the last 15 minutes.
- **Sending job:** `einvoice:send-pending` is scheduled every five minutes, and `deploy/start.sh` runs `php artisan schedule:work` in the background, so it works on Render with no extra service. On another host, run `schedule:work` or a cron job every minute with `php artisan schedule:run`.
- **To go live for real:** (1) sandbox done; (2) register in simulation with a Fatoora simulation account and run the same tests; (3) register in production with the real account (a real VAT number and commercial registration number); (4) go-live check all green; (5) issue the first real invoice and watch it clear.
- shortcut: simulation and production use ZATCA's published URLs and certificate template names that the sandbox could not confirm (`PREZATCA-Code-Signing`, `ZATCA-Code-Signing`); the first simulation run is where they are proven.
- shortcut: the renewal request reuses the unit's serial and the industry typed on the form; a 428 "not compliant" answer is shown as ZATCA's message, with no automatic compliance re-check.

## 4. Decisions (settled on defaults; change before Step 1 if needed)

1. **Types declared**: standard and simplified invoices plus credit notes. No debit notes yet. If the compliance check insists on a debit note per declared type, add that document type then.
2. **One e-invoice unit per company**, not per branch.
3. **B2B**: issued in the ERP at once, sent for clearance in the background, and shown as "pending" until cleared. The invoice cannot be shared or printed as final until ZATCA clears it. B2C: issued at once, reported in the background, well inside 24 hours.
4. **A cleared or reported invoice is locked.** Corrections are credit notes.
5. **Hosting** is not decided here; keys and secrets are stored encrypted per company, wherever it runs.

## 5. Risks

- The exact sandbox paths and JSON field names are not in the PDFs (Step 0).
- XML standard rules are long and strict; most of the effort is in passing ZATCA's validation rules, not in the web calls.
- Signing bugs show up only as rejections. The SDK is the safety net.
- The SDK folder contains a sample private key and certificate for testing; it is kept out of git.
