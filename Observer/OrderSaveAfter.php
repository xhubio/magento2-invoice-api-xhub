<?php
/**
 * Listens to `sales_order_save_after` and triggers invoice generation
 * when the order state matches the configured `trigger` setting.
 *
 * Triggers:
 *   off            — never auto-generate
 *   on_pending     — state == STATE_PENDING (or STATE_NEW)
 *   on_processing  — state == STATE_PROCESSING
 *   on_complete    — state == STATE_COMPLETE
 *   on_invoice     — handled by a separate event (sales_order_invoice_save_after);
 *                    this observer no-ops for that trigger
 *
 * Idempotency is handled in OrderHandler::generate (skip if a meta
 * row already exists, unless $force=true).
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Xhubio\InvoiceApiXhub\Model\OrderHandler;
use Xhubio\InvoiceApiXhub\Model\Settings;

class OrderSaveAfter implements ObserverInterface
{
    /** @var Settings */
    private $settings;

    /** @var OrderHandler */
    private $orderHandler;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Settings $settings,
        OrderHandler $orderHandler,
        LoggerInterface $logger
    ) {
        $this->settings = $settings;
        $this->orderHandler = $orderHandler;
        $this->logger = $logger;
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        if (!$order instanceof Order) {
            return;
        }

        $storeId = (int) $order->getStoreId();
        $trigger = $this->settings->getTrigger($storeId);

        if ($trigger === 'off' || $trigger === 'on_invoice') {
            return;
        }

        $state = (string) $order->getState();
        $expectedState = $this->triggerToState($trigger);
        if ($expectedState === null || $state !== $expectedState) {
            return;
        }

        // Only fire when state actually CHANGED — Magento triggers
        // sales_order_save_after on any order save (status comment,
        // address edit, ...). $order->dataHasChangedFor('state') is
        // false on no-op saves, so we skip those.
        if (!$order->dataHasChangedFor('state')) {
            return;
        }

        try {
            $this->orderHandler->generate($order, false);
        } catch (\Throwable $e) {
            $this->logger->error(
                'Invoice-api.xhub auto-generate threw for order #' . $order->getId() . ': ' . $e->getMessage()
            );
        }
    }

    private function triggerToState(string $trigger): ?string
    {
        switch ($trigger) {
            case 'on_pending':    return Order::STATE_PENDING_PAYMENT;
            case 'on_processing': return Order::STATE_PROCESSING;
            case 'on_complete':   return Order::STATE_COMPLETE;
            default:              return null;
        }
    }
}
