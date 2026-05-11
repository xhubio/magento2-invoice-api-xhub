# Changelog

All notable changes to this module are documented here. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## 1.0.0 — 2026-05-11

**Initial Adobe Commerce Marketplace release.**

### Added
- Generate e-invoices from Magento orders via the invoice-api.xhub.io API.
- Supported live formats: PDF (universal), XRechnung 3.0 (DE B2G), ZUGFeRD 2.3/2.4 (DE/AT hybrid PDF+XML).
- Auto-trigger on order state transitions (`pending`, `processing`, `complete`).
- Manual **Generate / Re-generate / Download** buttons in the admin order view.
- Atomic invoice-number sequence with yearly/monthly/never reset (atomic at DB level via `INSERT … ON DUPLICATE KEY UPDATE`).
- PDF template support for custom branding (per-store `template_id`).
- Stores → Configuration → Sales → Invoice-api.xhub admin UI with effective-config diagnostics block.
- Seller bank-account fields (IBAN/BIC/bank name/account holder) — required for ZUGFeRD B2B.
- Optional "Attach to Order Email" — invoice file ships with the customer confirmation.
- GDPR-compliant purge on `customer_delete_after` and `sales_order_delete_after`.
- 14 EU country selector (DE, AT, CH, FR, IT, ES, PT, NL, BE, LU, PL, CZ, RO, HU).
- English (`en_US`) and German (`de_DE`) translations.

### Marketplace-prep changes for the v1.0.0 listing
- Migrated from imperative `Setup/InstallSchema.php` to declarative `etc/db_schema.xml` (Adobe Commerce technical-review requirement).
- License: OSL-3.0 (Open Software License 3.0) — the Marketplace standard license.
- PHP requirement: `^8.1 || ^8.2 || ^8.3` (matches Magento 2.4.7 platform support).
- Added `extra.magento_marketplace.compatible_versions` for the 2.4.4–2.4.7 range and CE/EE/CC editions.
- `phpcs.xml.dist` (Magento2 standard, severity 10) and CI workflow (`.github/workflows/ci.yml`).
- 6 production screenshots in `assets/screenshots/`.
- 240×240 marketplace icon at `assets/marketplace/icon-240.png`.
- 16-page User & Installation Guide as `docs/Invoice-api-xhub-User-Guide-v1.0.0.pdf` (1.3 MB).
