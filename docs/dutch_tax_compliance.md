# Dutch VAT & Invoicing Compliance Research (Netherlands)

> [!IMPORTANT]
> This document summarizes Dutch tax and invoicing rules researched from official **Belastingdienst** publications for software design purposes. It does **not** constitute legal or tax advice, and PayTrack does not claim formal legal compliance certification. Any edge cases marked **Open / Unverified** must be reviewed with a qualified Dutch tax advisor before production launch.

- **Primary Authority:** Belastingdienst (Dutch Tax and Customs Administration) — `https://www.belastingdienst.nl`
- **Access Date:** 2026-12-09
- **Scope:** Phase 2 MVP (Dutch domestic and standard/KOR/exempt/reverse-charge invoicing in EUR)

---

## 1. Supply Date vs. Invoice Date for the VAT Regime

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Factureren / Tijdstip van levering en factuurdatum*)
- **Access Date:** 2026-12-09
- **Findings:**
  - Under the Dutch *factuurstelsel* (invoice accounting system), the **invoice date** (*factuurdatum*) determines the VAT return period (*aangiftetijdvak*) in which VAT must be declared, provided the invoice is issued on time (no later than the 15th day of the month following the month of supply).
  - For **determining which VAT rate or VAT regime (including KOR entry/exit)** applies when a rate or regime changes, the **supply date / date of performance** (*tijdstip van levering / verrichten van de dienst*) is decisive.
- **Implications for PayTrack:**
  - Every invoice must record both `supply_date` (*leveringsdatum*) and `issue_date` (*factuurdatum*).
  - Resolving the active `business_vat_profiles` row by **`supply_date`** (adopted default #1) aligns with Belastingdienst's rule for regime/rate determination.
- **Open Questions:**
  - Prepayments (*vooruitbetalingen*) and continuous/periodic supplies (*doorlopende prestaties*) have special transitional rules; Phase 2 MVP assumes standard single-supply-date invoices.

---

## 2. KOR (Kleineondernemersregeling) Entry and Exit Thresholds & Timing

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Kleineondernemersregeling (KOR)*)
- **Access Date:** 2026-12-09
- **Findings:**
  - **Turnover threshold:** Maximum **€20,000** taxable turnover per calendar year for businesses established in the Netherlands.
  - **Consequences:** No VAT charged to customers, no VAT shown on invoices, no periodic VAT returns (barring specific cross-border exceptions), and no input VAT deduction.
  - **Exceeding the threshold:** If turnover exceeds €20,000 during a calendar year, the business must **notify Belastingdienst immediately** and begin charging VAT from that moment onward (the supply that crosses the threshold and subsequent supplies are subject to VAT).
  - **Participation:** Participation requires registration/approval via *Mijn Belastingdienst Zakelijk* (and is not automatic from turnover alone).
- **Implications for PayTrack:**
  - PayTrack must **never** auto-infer KOR from turnover.
  - Businesses explicitly opt into a `kor` VAT profile with a known `effective_from` date and explicit confirmation checkbox (`kor_confirmed`, `kor_confirmed_at`, `kor_confirmation_version`).
  - When a business exceeds €20,000 and exits KOR mid-year, they close the `kor` profile (`effective_to`) and create a non-overlapping `standard` profile from the exit date.
- **Open Questions:**
  - EU-KOR (*EU-kleineondernemersregeling*, cross-border small business exemption) has separate rules and thresholds and is **out of scope** for MVP.

---

## 3. Exact Wording for KOR, Exempt, and Reverse-Charge Invoices

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Factuureisen / Kleineondernemersregeling / Btw verlegd*)
- **Access Date:** 2026-12-09
- **Findings:**
  - **KOR:** No VAT rate or VAT amount may appear on the invoice. When issuing an invoice, explicitly state that the KOR exemption applies, e.g.:
    - Dutch: *"Vrijgesteld van btw in het kader van de kleineondernemersregeling (KOR)."* (or *"Kleineondernemersregeling (KOR)"*)
  - **General Exemption (`NL_EXEMPT`):** Explicitly state that the supply is exempt from VAT (e.g., *"Vrijgesteld van btw"* with the applicable statutory basis if required for the sector).
  - **Reverse Charge (`NL_REVERSE_CHARGE`):** Charge €0 VAT, include the **customer's VAT identification number** (*btw-identificatienummer van de afnemer*), and explicitly state **"btw verlegd"** (or *"reverse charge"* in English).
- **Implications for PayTrack:**
  - Snapshot the exact printed tax statement (`printed_tax_statement`) onto the `invoices` row at issuance so historical PDFs never change if wording is updated later.
  - For `NL_REVERSE_CHARGE`, require the customer's `vat_number` to be present before issuance.
  - Under `kor` VAT profile, reject `NL_STANDARD_21`, `NL_REDUCED_9`, `NL_ZERO_0`, `NL_EXEMPT`, and `NL_REVERSE_CHARGE` (MVP rule #8).
- **Open Questions:**
  - Sector-specific legal citations for `NL_EXEMPT` (e.g., medical, education, financial services) are entered by the business in `exempt_statement` and are not auto-selected by PayTrack.

---

## 4. Mandatory Invoice Fields

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Factuureisen*)
- **Access Date:** 2026-12-09
- **Findings:**
  Standard Dutch VAT invoices must include:
  1. **Supplier:** Full legal name or registered trade name (*handelsnaam*), physical business address (PO Box alone is insufficient), **VAT identification number** (*btw-id*, starting with `NL`), and **KvK number** (if registered).
  2. **Customer:** Full legal/trade name and physical address (plus customer VAT number when reverse-charged).
  3. **Invoice metadata:** Issue date (*factuurdatum*) and unique sequential invoice number (*factuurnummer*).
  4. **Supply details:** Description of goods/services, quantity/extent, and **supply date** (*leveringsdatum*, or prepayment date).
  5. **Amounts & VAT:** Unit price / amount excluding VAT, applicable VAT rate(s) (or exemption/reverse-charge statement), and VAT amount in EUR.
  - *Note:* Simplified invoices (*vereenvoudigde facturen*) exist for amounts ≤ €100 incl. VAT, but PayTrack MVP will enforce full standard fields for consistency.
- **Implications for PayTrack:**
  - At issuance, snapshot seller details (name, legal_name, address, KvK, VAT number, IBAN) and customer details (name, address, VAT number) onto the issued invoice record.
  - Block issuance under `standard` VAT profile if the business has no VAT number or physical address configured.
- **Open Questions:**
  - None for standard B2B/B2C full invoices.

---

## 5. Numbering and Credit Note Rules

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Factuureisen / Creditfactuur*)
- **Access Date:** 2026-12-09
- **Findings:**
  - Invoice numbers must form a **unique, gapless sequential series** (*opeenvolgende nummering*). Resetting per calendar year is permitted if the year is unambiguously part of the number (e.g., `INV-2026-0001`).
  - Issued invoices **must never be silently deleted or overwritten**. Corrections require a **credit note** (*creditfactuur*).
  - A credit note is legally an invoice and must:
    - Have its own unique sequential number (either in the same series or a separate gapless series such as `CR-2026-0001`),
    - Include all mandatory invoice fields with negative amounts,
    - Explicitly reference the **original invoice number and original issue date**.
- **Implications for PayTrack:**
  - `invoice_sequences` locked with `FOR UPDATE` per `(business_id, fiscal_year, sequence_type)` guarantees gapless numbering only at issuance. Drafts have no number.
  - Issued invoices are strictly immutable. Cancellations/corrections in Phase 2 must preserve the original invoice and record a cancellation/credit reference rather than deleting or mutating issued lines.
- **Open Questions:**
  - Separate credit-note PDFs (`CR-YYYY-NNNN`) vs. status-cancelled workflow: Phase 2 will implement `cancelled` status + credit/void audit trail; full standalone negative-line credit note PDFs can be added on top of `invoice_sequences` without schema changes.

---

## 6. Retention Period

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Hoe lang moet u uw administratie bewaren?*)
- **Access Date:** 2026-12-09
- **Findings:**
  - General business administration—including all sales/purchase invoices, debtor/creditor records, and supporting correspondence—must be retained for **7 years** (typically counted from the end of the calendar year/period in which the records lose current operational value).
  - **10-year exception:** Records relating to **immovable property** (*onroerende zaken*) and certain EU One-Stop-Shop (OSS) VAT services must be retained for **10 years**.
- **Implications for PayTrack:**
  - Never auto-delete invoices, customers, payments, PDFs, reminder history, or audit logs (Non-negotiable Rule 6).
  - Subscription expiry, downgrade, or suspension must preserve all historical records intact.

---

## 7. Electronic Invoicing & Archiving Requirements

- **Organisation:** Belastingdienst (`belastingdienst.nl` — *Elektronisch factureren en bewaren*)
- **Access Date:** 2026-12-09
- **Findings:**
  - Electronic invoices (PDFs, e-invoices) sent or received electronically must be **stored electronically in their original form** (printing is not required and does not replace digital archiving).
  - Throughout the 7-year retention period, the business must guarantee **authenticity of origin** (*authenticiteit van de herkomst*), **integrity of content** (*integriteit van de inhoud*), and **legibility/accessibility** within a reasonable time.
- **Implications for PayTrack:**
  - Store generated PDFs immutably under `storage/invoices/` with database snapshots (`invoice_tax_summaries`, seller/customer snapshots) so re-downloading an issued invoice always reflects the exact issued state.
  - Keep `audit_logs` append-only to support traceability of issuance, emails, and payments.
- **Open Questions:**
  - Structured e-invoicing (UBL / Peppol BIS 3.0) is not mandatory for general private-sector B2B in NL today (required mainly for Dutch central government / B2G) and is deferred beyond MVP.
