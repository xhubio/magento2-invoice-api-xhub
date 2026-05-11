# Changelog

All notable changes to this module are documented here. Format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## 1.0.0 - 2026-05-11

- Initial release
- Generate e-invoices from Magento orders via invoice-api.xhub.io
- Supported formats: PDF, XRechnung 3.0, ZUGFeRD 2.3/2.4
- Auto-trigger on order state transitions (`pending`, `processing`, `complete`)
- Manual Generate / Re-generate / Download buttons in admin order view
- Atomic invoice-number sequence with yearly/monthly/never reset
- PDF template support for custom branding (per-store templateId)
- Stores -> Configuration -> Sales -> Invoice-api.xhub admin UI with effective-config diagnostics
- GDPR purge on customer and order delete
- 14 EU country selector (DE, AT, CH, FR, IT, ES, PT, NL, BE, LU, PL, CZ, RO, HU)
- en_US + de_DE translations
