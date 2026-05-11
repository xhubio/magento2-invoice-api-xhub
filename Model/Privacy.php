<?php
/**
 * GDPR helper.
 *
 * When an order or customer is hard-deleted or anonymized, the
 * corresponding xhubio_invoice_meta row + on-disk file should be
 * removed. The observers (CustomerDeleteAfter, OrderDeleteAfter)
 * delegate to this class.
 *
 * For customer deletion we have to walk all orders for that customer
 * because the meta row is keyed by order_id, not customer_id.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Psr\Log\LoggerInterface;

class Privacy
{
    /** @var InvoiceMeta */
    private $invoiceMeta;

    /** @var ResourceConnection */
    private $resource;

    /** @var OrderRepositoryInterface */
    private $orderRepository;

    /** @var SearchCriteriaBuilder */
    private $searchCriteriaBuilder;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        InvoiceMeta $invoiceMeta,
        ResourceConnection $resource,
        OrderRepositoryInterface $orderRepository,
        SearchCriteriaBuilder $searchCriteriaBuilder,
        LoggerInterface $logger
    ) {
        $this->invoiceMeta = $invoiceMeta;
        $this->resource = $resource;
        $this->orderRepository = $orderRepository;
        $this->searchCriteriaBuilder = $searchCriteriaBuilder;
        $this->logger = $logger;
    }

    /**
     * Purge all invoice meta + files for a single order.
     */
    public function purgeOrder(int $orderId): void
    {
        try {
            $this->invoiceMeta->deleteByOrderId($orderId);
        } catch (\Throwable $e) {
            $this->logger->warning('Invoice-api.xhub purgeOrder failed: ' . $e->getMessage(), [
                'order_id' => $orderId,
            ]);
        }
    }

    /**
     * Purge all invoice meta + files for every order belonging to a
     * customer. Use only on hard-delete / full anonymization — not
     * needed for "redact PII" GDPR flows because the meta row contains
     * no PII (only filename + invoice number + format).
     */
    public function purgeCustomer(int $customerId): void
    {
        try {
            $search = $this->searchCriteriaBuilder
                ->addFilter('customer_id', $customerId)
                ->create();
            $orders = $this->orderRepository->getList($search)->getItems();
            foreach ($orders as $order) {
                $this->purgeOrder((int) $order->getEntityId());
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Invoice-api.xhub purgeCustomer failed: ' . $e->getMessage(), [
                'customer_id' => $customerId,
            ]);
        }
    }
}
