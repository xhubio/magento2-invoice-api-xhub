<?php
/**
 * Renders a read-only "Effective Configuration" panel on the admin
 * configuration page.
 *
 * Pulls the same resolved values that OrderHandler will use at
 * runtime — useful for confirming a store-scope override actually
 * takes effect, and for proving that "templateId is not blank" when
 * a merchant claims their custom template isn't applied.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Backend\Block\Template\Context;
use Xhubio\InvoiceApiXhub\Model\Settings;

class EffectiveConfigField extends Field
{
    /** @var Settings */
    private $settings;

    public function __construct(
        Context $context,
        Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->settings = $settings;
    }

    /**
     * @inheritDoc
     */
    protected function _getElementHtml(AbstractElement $element): string
    {
        $apiKey = $this->settings->getApiKey();
        $masked = $apiKey === '' ? (string) __('(not set)') : $this->mask($apiKey);
        $baseUrl = $this->settings->getBaseUrl();
        $country = $this->settings->getCountry();
        $format = $this->settings->getFormat();
        $trigger = $this->settings->getTrigger();
        $templateId = $this->settings->getTemplateId();
        $attach = $this->settings->isAttachEmailEnabled() ? __('Yes') : __('No');

        $rows = [
            [(string) __('API Key'),        $masked],
            [(string) __('Base URL'),       $baseUrl],
            [(string) __('Country'),        $country],
            [(string) __('Format'),         $format],
            [(string) __('Trigger'),        $trigger],
            [(string) __('Template ID'),    $templateId !== '' ? $templateId : (string) __('(default)')],
            [(string) __('Attach to Email'),(string) $attach],
        ];

        $html  = '<table style="border-collapse:collapse;font-family:monospace;font-size:12px;">';
        foreach ($rows as $r) {
            $html .= '<tr>';
            $html .= '<td style="padding:2px 12px 2px 0;color:#555;">' . htmlspecialchars($r[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>';
            $html .= '<td style="padding:2px 0;">' . htmlspecialchars($r[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</td>';
            $html .= '</tr>';
        }
        $html .= '</table>';
        return $html;
    }

    private function mask(string $key): string
    {
        $len = strlen($key);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($key, 0, 4) . str_repeat('*', $len - 8) . substr($key, -4);
    }
}
