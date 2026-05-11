<?php
/**
 * Adminhtml block: renders the "Invoice-api.xhub" info box on the
 * sales order view page.
 *
 * Shows:
 *   - Current invoice meta (filename, generation timestamp, format, country)
 *   - "Generate" / "Re-generate" button → /admin/invoiceapixhub/order/generate
 *   - "Download" link                   → /admin/invoiceapixhub/order/download
 *   - Effective config banner (current resolved format/country/templateId)
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Block\Adminhtml\Order;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\Registry;
use Magento\Sales\Model\Order;
use Xhubio\InvoiceApiXhub\Model\InvoiceMeta;
use Xhubio\InvoiceApiXhub\Model\Settings;

class InvoiceXhubBlock extends Template
{
    /** @var Registry */
    private $registry;

    /** @var InvoiceMeta */
    private $invoiceMeta;

    /** @var Settings */
    private $settings;

    /** @var array|null|false  null=not yet resolved; false=no order in scope; array=meta */
    private $cachedMeta;

    public function __construct(
        Context $context,
        Registry $registry,
        InvoiceMeta $invoiceMeta,
        Settings $settings,
        array $data = []
    ) {
        parent::__construct($context, $data);
        $this->registry = $registry;
        $this->invoiceMeta = $invoiceMeta;
        $this->settings = $settings;
        $this->setTemplate('Xhubio_InvoiceApiXhub::order/invoice_xhub_box.phtml');
    }

    public function getOrder(): ?Order
    {
        $order = $this->registry->registry('current_order')
            ?? $this->registry->registry('sales_order');
        return $order instanceof Order ? $order : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function getMeta(): ?array
    {
        if ($this->cachedMeta !== null) {
            return $this->cachedMeta === false ? null : $this->cachedMeta;
        }
        $order = $this->getOrder();
        if ($order === null || (int) $order->getId() <= 0) {
            $this->cachedMeta = false;
            return null;
        }
        $row = $this->invoiceMeta->findByOrderId((int) $order->getId());
        $this->cachedMeta = $row ?? false;
        return $row;
    }

    public function hasInvoice(): bool
    {
        return $this->getMeta() !== null;
    }

    public function getGenerateUrl(bool $force = false): string
    {
        $order = $this->getOrder();
        $orderId = $order ? (int) $order->getId() : 0;
        $params = ['order_id' => $orderId];
        if ($force) {
            $params['force'] = 1;
        }
        return $this->getUrl('invoiceapixhub/order/generate', $params);
    }

    public function getDownloadUrl(): string
    {
        $order = $this->getOrder();
        $orderId = $order ? (int) $order->getId() : 0;
        return $this->getUrl('invoiceapixhub/order/download', ['order_id' => $orderId]);
    }

    public function getEffectiveConfig(): array
    {
        $order = $this->getOrder();
        $storeId = $order ? (int) $order->getStoreId() : null;
        $templateId = $this->settings->getTemplateId($storeId);
        return [
            'country'    => $this->settings->getCountry($storeId),
            'format'     => $this->settings->getFormat($storeId),
            'trigger'    => $this->settings->getTrigger($storeId),
            'templateId' => $templateId !== '' ? $templateId : (string) __('(default)'),
            'attachEmail'=> $this->settings->isAttachEmailEnabled($storeId),
        ];
    }
}
