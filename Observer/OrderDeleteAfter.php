<?php
/**
 * GDPR — when an order is hard-deleted (rare in Magento — usually
 * orders are kept for tax compliance), purge the corresponding
 * invoice meta + file.
 *
 * The FK on xhubio_invoice_meta.order_id has ON DELETE CASCADE, so
 * the row is auto-removed at the DB layer. This observer's job is
 * the on-disk-file cleanup that the FK can't do.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Xhubio\InvoiceApiXhub\Model\Privacy;

class OrderDeleteAfter implements ObserverInterface
{
    /** @var Privacy */
    private $privacy;

    public function __construct(Privacy $privacy)
    {
        $this->privacy = $privacy;
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order) {
            return;
        }
        $orderId = (int) $order->getId();
        if ($orderId <= 0) {
            return;
        }
        $this->privacy->purgeOrder($orderId);
    }
}
