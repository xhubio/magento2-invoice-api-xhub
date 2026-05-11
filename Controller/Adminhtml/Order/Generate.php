<?php
/**
 * Admin controller: manually trigger invoice generation for one order.
 *
 * URL: /admin/invoiceapixhub/order/generate?order_id=<id>&force=1
 *
 * ACL: Xhubio_InvoiceApiXhub::config
 *
 * Sets a Magento success/error message and redirects back to the
 * sales order view. `force=1` lets the operator re-generate over an
 * existing meta row.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\Controller\ResultFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Xhubio\InvoiceApiXhub\Model\OrderHandler;

class Generate extends Action
{
    public const ADMIN_RESOURCE = 'Xhubio_InvoiceApiXhub::config';

    /** @var OrderRepositoryInterface */
    private $orderRepository;

    /** @var OrderHandler */
    private $orderHandler;

    public function __construct(
        Context $context,
        OrderRepositoryInterface $orderRepository,
        OrderHandler $orderHandler
    ) {
        parent::__construct($context);
        $this->orderRepository = $orderRepository;
        $this->orderHandler = $orderHandler;
    }

    public function execute()
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        $force = (bool) $this->getRequest()->getParam('force');

        $resultRedirect = $this->resultFactory->create(ResultFactory::TYPE_REDIRECT);

        if ($orderId <= 0) {
            $this->messageManager->addErrorMessage((string) __('Missing or invalid order_id parameter.'));
            return $resultRedirect->setPath('sales/order/index');
        }

        try {
            $order = $this->orderRepository->get($orderId);
        } catch (\Throwable $e) {
            $this->messageManager->addErrorMessage((string) __('Order not found: %1', $e->getMessage()));
            return $resultRedirect->setPath('sales/order/index');
        }

        $result = $this->orderHandler->generate($order, $force);
        if (!empty($result['success'])) {
            $msg = !empty($result['skipped'])
                ? (string) __('Already generated. Use Re-generate to force a new run.')
                : (string) __('Invoice generated: %1', $result['message']);
            $this->messageManager->addSuccessMessage($msg);
        } else {
            $this->messageManager->addErrorMessage(
                (string) __('Invoice generation failed: %1', $result['message'] ?? 'unknown error')
            );
        }

        return $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);
    }
}
