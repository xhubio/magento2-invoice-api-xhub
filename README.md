# Invoice-api.xhub for Magento 2 / Adobe Commerce

Generate compliant e-invoices (PDF, XRechnung 3.0, ZUGFeRD 2.3/2.4) from Magento orders via the [invoice-api.xhub.io](https://invoice-api.xhub.io) service.

- **Live formats today**: PDF, XRechnung 3.0 (DE B2G), ZUGFeRD 2.3/2.4 (DE/AT hybrid PDF+XML)
- **Coming Q3 2026**: Factur-X, FatturaPA, Facturae, ebInterface, UBL, ISDOC, NAV
- **License**: GPL-2.0-or-later
- **Module ID**: `Xhubio_InvoiceApiXhub`
- **Composer package**: `xhubio/magento2-invoice-api-xhub`

## Requirements

- Magento 2.4+ / Adobe Commerce 2.4+
- PHP 7.4+
- MySQL 8.0+ or MariaDB 10.4+
- Elasticsearch 7.17+ (Magento 2.4.x default catalog search backend)
- An invoice-api.xhub.io account — sign up at <https://console.invoice-api.xhub.io>

## Install — Composer (recommended)

```bash
composer require xhubio/magento2-invoice-api-xhub
bin/magento module:enable Xhubio_InvoiceApiXhub
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento cache:flush
```

For developer-mode installs you can skip `setup:di:compile`; for production deploys it's required.

## Install — manual (ZIP from GitHub)

1. Download the latest `magento2-invoice-api-xhub.zip` from <https://github.com/xhubio/magento2-invoice-api-xhub/releases>
2. Unzip into `<magento-root>/app/code/Xhubio/InvoiceApiXhub/`
3. Run the same `bin/magento` commands as in the Composer install above

## Configure

1. Open the Admin panel -> **Stores** -> **Configuration** -> **Sales** -> **Invoice-api.xhub**
2. Set your **API Key** (get one at <https://console.invoice-api.xhub.io/api-keys>)
3. Set your **Seller Details** (name, VAT ID, address, email — these go on every invoice)
4. Pick a **Format** (PDF / XRechnung / ZUGFeRD) and **Country** (14 EU countries)
5. Choose the **Auto-Generate Trigger** — typically `on_complete` so an invoice is generated when an order reaches the "complete" state
6. Optional: set a **PDF Template ID** from <https://console.invoice-api.xhub.io/pdf/templates> for custom branding
7. **Save Config** and **Flush Cache**

## Use

### Automatic generation

When an order transitions to the configured trigger state (default: `complete`), the module:

1. Maps the order to the invoice-api.xhub.io schema
2. Calls the API to generate the file
3. Stores the file under `pub/media/invoice-api-xhub/<order_id>/`
4. Writes a row in `xhubio_invoice_meta`
5. Adds a status-history comment on the order

If **Attach to Order Email** is enabled, the file is attached to the customer order confirmation.

### Manual generation

On the order view page in admin, scroll to the **Invoice-api.xhub** section to:

- See the current invoice status (number, format, country, generated timestamp)
- Click **Generate invoice** (or **Re-generate**) to trigger a run on demand
- Click **Download** to fetch the file directly

### Invoice number tokens

The **Invoice Number Format** setting accepts these tokens:

| Token             | Expands to                                       |
|-------------------|--------------------------------------------------|
| `{order_number}`  | Magento order increment id (e.g. `000000123`)    |
| `{order_id}`      | Internal entity id                               |
| `{year}`          | Year of order creation (e.g. `2026`)             |
| `{month}`         | 2-digit month                                    |
| `{day}`           | 2-digit day                                      |
| `{seq}`           | Next sequence value (atomic, yearly reset)       |
| `{seq:0000}`      | Same, zero-padded to 4 digits                    |

Default: `INV-{order_number}`. A common production pattern: `INV-{year}-{seq:0000}`.

The sequence is atomic at the DB level via `INSERT ... ON DUPLICATE KEY UPDATE current = LAST_INSERT_ID(current+1)` — two simultaneous generates can never share a number even under load.

## Schema

Two tables are created on `setup:upgrade`:

```
xhubio_invoice_seq
  period       varchar(32)  PRIMARY KEY    -- "all" | "YYYY" | "YYYY-MM"
  current      bigint unsigned             -- last allocated number
  updated_at   timestamp                   -- last increment

xhubio_invoice_meta
  id              int unsigned    PRIMARY KEY AUTO_INCREMENT
  order_id        int unsigned    UNIQUE  FK -> sales_order.entity_id ON DELETE CASCADE
  invoice_number  varchar(64)
  format          varchar(32)            -- pdf | xrechnung | zugferd
  country         varchar(2)             -- ISO 3166-1 alpha-2
  template_id     varchar(36) NULL       -- UUID of custom PDF template, or NULL for default
  api_hash        char(64)               -- sha256 of API response (idempotency)
  filename        varchar(255)           -- as returned by API
  file_path       varchar(512)           -- relative to pub/media/invoice-api-xhub/
  generated_at    timestamp
```

## GDPR

The module subscribes to:

- `customer_delete_after` — purges all invoice meta + files for that customer's orders
- `sales_order_delete_after` — purges meta + file for that one order

Hard-delete of orders is uncommon (tax retention rules — UStG: 10 years), but the hooks are there for the rare case.

## Business model

Free MIT-licensed connector. The paid product is the **invoice-api.xhub.io** service — your API key represents your service subscription. See `docs/BUSINESS-MODEL.md` for details.

## License

GPL-2.0-or-later. See `LICENSE.md`.

## Support

- GitHub Issues: <https://github.com/xhubio/magento2-invoice-api-xhub/issues>
- Service support: <https://invoice-api.xhub.io/support>
