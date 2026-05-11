<?php
/**
 * Source model: invoice formats currently exposed in the admin UI.
 *
 * CRITICAL — only the 3 LIVE formats are listed. The 7 roadmap formats
 * (facturx, fatturapa, facturae, ebinterface, ubl, isdoc, nav, efactura)
 * arrive in the invoice-api.xhub.io service from Q3 2026; exposing them
 * before that means merchants get HTTP 4xx on generate.
 *
 * See memory/format_availability.md for the canonical availability matrix.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Format implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'pdf',        'label' => __('PDF (universal)')],
            ['value' => 'xrechnung',  'label' => __('XRechnung 3.0 (DE B2G)')],
            ['value' => 'zugferd',    'label' => __('ZUGFeRD 2.3 / 2.4 (DE/AT hybrid PDF+XML)')],
        ];
    }
}
