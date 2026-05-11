<?php
/**
 * GDPR — when a customer record is hard-deleted, purge all invoice
 * meta + files for every order belonging to that customer.
 *
 * Magento doesn't have a "right to be forgotten" workflow in core
 * (that's the Magento_GdprCookie module / 3rd-party). This observer
 * gives us the integration point for any merchant that does run
 * customer hard-delete.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Observer;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Xhubio\InvoiceApiXhub\Model\Privacy;

class CustomerDeleteAfter implements ObserverInterface
{
    /** @var Privacy */
    private $privacy;

    public function __construct(Privacy $privacy)
    {
        $this->privacy = $privacy;
    }

    public function execute(Observer $observer): void
    {
        $customer = $observer->getEvent()->getData('customer');
        $customerId = null;
        if ($customer instanceof CustomerInterface) {
            $customerId = (int) $customer->getId();
        } elseif (is_object($customer) && method_exists($customer, 'getId')) {
            $customerId = (int) $customer->getId();
        }
        if ($customerId === null || $customerId <= 0) {
            return;
        }
        $this->privacy->purgeCustomer($customerId);
    }
}
