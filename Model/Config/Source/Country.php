<?php
/**
 * Source model: the 14 European countries the invoice-api.xhub.io
 * service currently supports.
 *
 * Order matches the canonical "DACH first, then alphabetical" used
 * everywhere else in the product. Add a country here ONLY when the
 * API team confirms it's live in production — exposing a placeholder
 * code triggers HTTP 4xx on generate.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Country implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'DE', 'label' => __('Germany (DE)')],
            ['value' => 'AT', 'label' => __('Austria (AT)')],
            ['value' => 'CH', 'label' => __('Switzerland (CH)')],
            ['value' => 'FR', 'label' => __('France (FR)')],
            ['value' => 'IT', 'label' => __('Italy (IT)')],
            ['value' => 'ES', 'label' => __('Spain (ES)')],
            ['value' => 'PT', 'label' => __('Portugal (PT)')],
            ['value' => 'NL', 'label' => __('Netherlands (NL)')],
            ['value' => 'BE', 'label' => __('Belgium (BE)')],
            ['value' => 'LU', 'label' => __('Luxembourg (LU)')],
            ['value' => 'PL', 'label' => __('Poland (PL)')],
            ['value' => 'CZ', 'label' => __('Czech Republic (CZ)')],
            ['value' => 'RO', 'label' => __('Romania (RO)')],
            ['value' => 'HU', 'label' => __('Hungary (HU)')],
        ];
    }
}
