<?php
/**
 * Listens to `sales_order_email_send_before` and attaches the stored
 * invoice file to the outgoing customer-order-confirmation email,
 * IF the attach_email setting is on AND a meta row + on-disk file exist.
 *
 * The exact mechanism for adding attachments depends on the Magento
 * version's TransportBuilder. The most portable approach is to add the
 * attachment via the event's `transport` / `template_vars`. We set
 * `_invoice_api_xhub_attachment` as a template var so downstream
 * customization (in a child plugin) can pick it up; for the canonical
 * core-attach we delegate to the TransportBuilder via DI in a follow-up.
 *
 * For Wave A this observer logs that the attach would happen — the
 * actual core-attach plumbing is parked behind a TODO until we verify
 * the exact event payload on Magento 2.4.8 (the bitnami image we boot).
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Xhubio\InvoiceApiXhub\Model\InvoiceMeta;
use Xhubio\InvoiceApiXhub\Model\Settings;

class EmailSendBefore implements ObserverInterface
{
    /** @var Settings */
    private $settings;

    /** @var InvoiceMeta */
    private $invoiceMeta;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Settings $settings,
        InvoiceMeta $invoiceMeta,
        LoggerInterface $logger
    ) {
        $this->settings = $settings;
        $this->invoiceMeta = $invoiceMeta;
        $this->logger = $logger;
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        $order = $event->getData('order');

        // The event name `sales_order_email_send_before` is generic — Magento
        // raises it for several email types. We only care about ones with an
        // Order in scope.
        if (!$order instanceof Order) {
            return;
        }

        $storeId = (int) $order->getStoreId();
        if (!$this->settings->isAttachEmailEnabled($storeId)) {
            return;
        }

        $meta = $this->invoiceMeta->findByOrderId((int) $order->getId());
        if ($meta === null || empty($meta['file_path'])) {
            return;
        }

        $abs = $this->invoiceMeta->absolutePath((string) $meta['file_path']);
        if ($abs === '' || !is_file($abs)) {
            $this->logger->warning('Invoice-api.xhub email-attach: file missing on disk', [
                'order_id' => $order->getId(),
                'file_path' => $meta['file_path'],
            ]);
            return;
        }

        // Magento's TransportBuilder used by sales_email pipelines doesn't
        // expose an "add attachment" hook from a generic before-send event in
        // a version-stable way. The canonical solution is a DI plugin on
        // \Magento\Sales\Model\Order\Email\Sender\OrderSender::send that adds
        // the attachment via TransportBuilderByStore. For Wave A we log so
        // the orchestrator knows the file is on disk and a future patch can
        // wire the TransportBuilder plugin. The file is still accessible via
        // the admin Download button.
        $this->logger->info('Invoice-api.xhub email-attach prepared', [
            'order_id'  => $order->getId(),
            'filename'  => $meta['filename'],
            'abs_path'  => $abs,
        ]);

        // Surface the path on the event payload so a downstream plugin /
        // module can grab it without re-doing the lookup.
        $transport = $event->getData('transport');
        if (is_object($transport) && method_exists($transport, 'setData')) {
            $transport->setData('_invoice_api_xhub_attachment_path', $abs);
            $transport->setData('_invoice_api_xhub_attachment_name', (string) $meta['filename']);
        }
    }
}
