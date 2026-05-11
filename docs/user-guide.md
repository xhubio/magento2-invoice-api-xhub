---
title: "Invoice-api.xhub for Magento 2 — User & Installation Guide"
subtitle: "Version 1.0.0 · for Magento 2.4.4 – 2.4.7 / Adobe Commerce CE, EE, CC"
date: "2026-05-11"
author: "xhub.io"
---

# 1. Overview

**Invoice-api.xhub for Magento 2** is a community extension that generates compliant European e-invoices from your Magento orders by calling the [invoice-api.xhub.io](https://invoice-api.xhub.io) cloud service.

## What you get

- **Three live formats**: PDF (universal), XRechnung 3.0 (Germany B2G), ZUGFeRD 2.3/2.4 (Germany B2B hybrid PDF+XML).
- **Auto-generation**: every order that reaches the configured trigger state (default `complete`) gets an invoice without any merchant interaction.
- **Manual generation**: a section on every order-detail page in the Admin lets you (re-)generate and download the file on demand.
- **Order email attachment**: optionally attach the generated file to the customer order confirmation.
- **Atomic invoice numbering**: yearly-reset counters with `INSERT … ON DUPLICATE KEY UPDATE` so two parallel generates can never share a number.
- **GDPR / UStG-compliant lifecycle**: customer-delete + order-delete events purge invoice files; generated files are kept in `pub/media/` for the 10-year retention rule.

## What's coming

Seven additional EU formats arrive in the invoice-api.xhub.io service from Q3 2026: Factur-X, FatturaPA, Facturae, ebInterface, UBL, ISDOC, NAV. They will appear automatically in the format dropdown once the API exposes them — no module update required.

# 2. Requirements

| Component         | Minimum                                       |
|-------------------|-----------------------------------------------|
| Magento           | 2.4.4 (works through 2.4.7)                   |
| Adobe Commerce    | CE / EE / CC supported                        |
| PHP               | 8.1 (also tested on 8.2 and 8.3)              |
| MySQL / MariaDB   | MySQL 8.0+ or MariaDB 10.4+                   |
| Elasticsearch     | 7.17+ (Magento 2.4 default catalog backend)   |
| Service account   | A free or paid plan at console.invoice-api.xhub.io |

If your store is in developer mode you can skip `setup:di:compile`; for production deployments it is mandatory.

# 3. Install — Composer (recommended)

```bash
composer require xhubio/magento2-invoice-api-xhub
bin/magento module:enable Xhubio_InvoiceApiXhub
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

## Install — manual ZIP

If you cannot install from Packagist:

1. Download `magento2-invoice-api-xhub-1.0.0.zip` from <https://github.com/xhubio/magento2-invoice-api-xhub/releases>.
2. Unpack into `<magento-root>/app/code/Xhubio/InvoiceApiXhub/`.
3. Run the four `bin/magento` commands above.

The module installs **two tables** declaratively (`xhubio_invoice_seq`, `xhubio_invoice_meta`) — no manual database step required.

# 4. Configure

Open the Admin panel and go to **Stores → Configuration → Sales → Invoice-api.xhub**. The page shows three sections.

![Admin Dashboard with two generated invoices](../assets/screenshots/01-admin-dashboard.png){ width=100% }

## 4.1 General

![General settings](../assets/screenshots/03-settings-general.png){ width=100% }

| Field                 | Required | Notes                                                    |
|-----------------------|----------|----------------------------------------------------------|
| API Key               | Yes      | Get one at <https://console.invoice-api.xhub.io/api-keys> |
| API Base URL          | No       | Defaults to `https://service.invoice-api.xhub.io`        |
| Country               | Yes      | Default invoice country (ISO 3166-1 alpha-2)             |
| Format                | Yes      | `pdf`, `xrechnung`, or `zugferd`                         |
| Auto-Generate Trigger | Yes      | `on_complete` (default), `on_invoice`, `manual_only`     |
| Invoice Number Format | No       | Default `INV-{order_number}`; tokens documented in §6.3 |
| PDF Template ID       | No       | UUID of a custom template; blank = default               |
| Attach to Order Email | No       | `Yes` attaches the file to the order-confirmation email  |

## 4.2 Seller Details

![Seller details with bank account fields](../assets/screenshots/06-seller-bank-fields.png){ width=100% }

These values land on every generated invoice and are the legally required issuer fields.

| Field          | Required for                                                       |
|----------------|--------------------------------------------------------------------|
| Seller Name    | All                                                                |
| VAT ID         | All                                                                |
| Street         | All                                                                |
| Postal Code    | All                                                                |
| City           | All                                                                |
| Country Code   | All                                                                |
| Billing Email  | All                                                                |
| IBAN           | **Required for ZUGFeRD / Factur-X**; optional for pure XRechnung B2G |
| BIC            | Recommended for ZUGFeRD                                            |
| Bank name      | Optional                                                           |
| Account holder | Optional — defaults to Seller Name when empty                      |

> **Why the bank fields matter for ZUGFeRD:** ZUGFeRD is a B2B standard with mandatory bank data for SEPA payment instructions. The API will reject a ZUGFeRD generate request without IBAN+BIC. XRechnung 3.0 is B2G and accepts a Leitweg-ID instead of bank data, so IBAN is optional there.

## 4.3 All three sections expanded

![All three configuration sections expanded](../assets/screenshots/02-settings-section.png){ width=100% }

The **Diagnostics** section shows your effective configuration — API key (masked), base URL, country, format, trigger, template ID — useful for support tickets.

# 5. Usage

## 5.1 Automatic generation

When an order reaches the configured trigger state:

1. The module maps the order to the invoice-api.xhub.io schema (buyer, items, taxes, totals, optional bank account).
2. It calls the API to generate the file.
3. The response file is stored under `pub/media/invoice-api-xhub/<order_id>/<invoice-number>_<format>.<ext>`.
4. A row is written to `xhubio_invoice_meta` with the `api_hash` (idempotency key) so re-runs of the same order+format are de-duplicated.
5. A status-history comment is added to the order.
6. If "Attach to Order Email" is enabled, the file is attached to the customer email.

## 5.2 Manual generation on the order detail page

![Order detail with Invoice-api.xhub metabox](../assets/screenshots/05-order-detail-with-metabox.png){ width=100% }

The **Invoice-api.xhub** metabox on every order shows:

- Current invoice status (number, format, country, generated timestamp)
- **Generate invoice** or **Re-generate** button (force re-run, bypasses the idempotency cache)
- **Download** button to fetch the file directly

## 5.3 Orders list

![Orders list](../assets/screenshots/04-orders-list.png){ width=100% }

A regular Sales → Orders view; orders that have been processed by the plugin appear here exactly like any other complete order. Use the order-detail page (5.2) to interact with the generated invoice.

# 6. Invoice numbering

The **Invoice Number Format** setting accepts these tokens:

| Token            | Expands to                                       |
|------------------|--------------------------------------------------|
| `{order_number}` | Magento order increment id (e.g. `000000123`)    |
| `{order_id}`     | Internal entity id                               |
| `{year}`         | Year of order creation (e.g. `2026`)             |
| `{month}`        | 2-digit month                                    |
| `{day}`          | 2-digit day                                      |
| `{seq}`          | Next sequence value (atomic, yearly reset)       |
| `{seq:0000}`     | Same, zero-padded to 4 digits                    |

**Defaults:** `INV-{order_number}` — recommended starting point.

**Common production pattern:** `INV-{year}-{seq:0000}` for legally-clean monotonic numbering with yearly reset.

The sequence is atomic at the DB level via `INSERT ... ON DUPLICATE KEY UPDATE current = LAST_INSERT_ID(current+1)` — two simultaneous generates can never share a number even under load.

# 7. Switching formats

The format is a single store-config value. To change from XRechnung to ZUGFeRD:

1. Stores → Configuration → Sales → Invoice-api.xhub → General → Format → select `ZUGFeRD`.
2. Make sure **Seller Details → IBAN** is set (ZUGFeRD is B2B with SEPA-mandatory bank data).
3. Save Config + Flush Cache.
4. On a test order, click **Re-generate** in the metabox — a new file with `_zugferd.pdf` extension lands in `pub/media/invoice-api-xhub/<order_id>/`.

Re-generating with a different format creates a **new** meta row (different `api_hash`), so both files coexist. If you change your mind back, just re-generate again with the original format.

# 8. Troubleshooting

| Symptom                                                                 | Cause                                                                                 | Fix                                                                                                            |
|-------------------------------------------------------------------------|---------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------|
| `Missing required data: seller.bankAccount.iban`                        | Format set to ZUGFeRD without IBAN configured                                          | Stores → Config → Invoice-api.xhub → Seller Details → set IBAN + BIC, then re-generate                          |
| `HTTP 401 Unauthorized` from the API                                    | Invalid or expired API key                                                            | Re-issue at <https://console.invoice-api.xhub.io/api-keys>; paste into the API Key field (it is stored encrypted) |
| Generated file is missing on the order detail page                      | Cache stale or file delete on disk                                                    | `bin/magento cache:flush`; check `pub/media/invoice-api-xhub/<order_id>/` for the file                          |
| Order is `complete` but no invoice was created                          | Trigger set to `manual_only` OR Observer was disabled                                  | Set Trigger to `on_complete`; verify `Observer/OrderSaveAfter.php` is bound in `etc/events.xml`                 |
| `Unknown column 'iban'` after upgrade from a pre-1.0.0 dev build        | Schema needs upgrade                                                                  | `bin/magento setup:upgrade --keep-generated && bin/magento cache:flush`                                        |
| Permission denied writing to `pub/media/invoice-api-xhub/`              | `pub/media/` writable by webserver only, but module needs the same write perms        | `chmod -R g+w pub/media/ && chgrp -R www-data pub/media/` (adapt to your stack)                                |
| `bin/magento setup:di:compile` fails in production mode                 | Stale `generated/` directory from a prior install                                     | `rm -rf generated/ var/cache/ var/page_cache/` then re-run the compile                                          |

If the issue persists, open a GitHub issue at <https://github.com/xhubio/magento2-invoice-api-xhub/issues> with:

- Magento version (`bin/magento --version`)
- PHP version (`php --version`)
- Stores → Configuration → Sales → Invoice-api.xhub → Diagnostics → Effective Configuration (it masks the API key automatically)
- The most recent line from `var/log/system.log`

# 9. Support

- **GitHub Issues**: <https://github.com/xhubio/magento2-invoice-api-xhub/issues> — bugs, feature requests, install questions.
- **Service support**: <https://invoice-api.xhub.io/support> — API-side issues, plan/billing, format requests.
- **Email**: support@xhub.io

# 10. License and warranty

This module is released under the **Open Software License 3.0 (OSL-3.0)** — the Adobe Commerce Marketplace standard license. See `LICENSE.md` for the full text.

The module is provided **AS IS** without warranty of any kind. The invoice-api.xhub.io service has its own SLA — see your service plan for details.

---

*Document version 1.0.0 — generated 2026-05-11 — Copyright © 2026 xhub.io*
