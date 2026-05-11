<?php
/**
 * Admin controller: stream the stored invoice file to the operator's browser.
 *
 * URL: /admin/invoiceapixhub/order/download?order_id=<id>
 *
 * ACL: Xhubio_InvoiceApiXhub::config
 *
 * MIME-Type derivation:
 *   - .xml          → application/xml
 *   - .pdf          → application/pdf
 *   - everything else → application/octet-stream (browser will prompt save)
 *
 * Content-Disposition is always `attachment` — never inline. XML in particular
 * should NEVER be sent inline because some browsers will try to render it as
 * HTML, which can trigger an XXE-style preview if the file has external refs.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Controller\Adminhtml\Order;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NotFoundException;
use Xhubio\InvoiceApiXhub\Model\InvoiceMeta;

class Download extends Action
{
    public const ADMIN_RESOURCE = 'Xhubio_InvoiceApiXhub::config';

    /** @var InvoiceMeta */
    private $invoiceMeta;

    /** @var FileFactory */
    private $fileFactory;

    /** @var ForwardFactory */
    private $forwardFactory;

    public function __construct(
        Context $context,
        InvoiceMeta $invoiceMeta,
        FileFactory $fileFactory,
        ForwardFactory $forwardFactory
    ) {
        parent::__construct($context);
        $this->invoiceMeta = $invoiceMeta;
        $this->fileFactory = $fileFactory;
        $this->forwardFactory = $forwardFactory;
    }

    /**
     * @return ResultInterface|\Magento\Framework\App\ResponseInterface
     */
    public function execute()
    {
        $orderId = (int) $this->getRequest()->getParam('order_id');
        if ($orderId <= 0) {
            return $this->forwardNoRoute();
        }
        $meta = $this->invoiceMeta->findByOrderId($orderId);
        if ($meta === null || empty($meta['file_path'])) {
            return $this->forwardNoRoute();
        }
        $abs = $this->invoiceMeta->absolutePath((string) $meta['file_path']);
        if ($abs === '' || !is_file($abs)) {
            return $this->forwardNoRoute();
        }

        $filename = (string) ($meta['filename'] ?: ('invoice-' . $orderId . '.bin'));
        $mime = $this->guessMime($filename);

        return $this->fileFactory->create(
            $filename,
            ['type' => 'filename', 'value' => $abs, 'rm' => false],
            \Magento\Framework\App\Filesystem\DirectoryList::MEDIA,
            $mime
        );
    }

    private function guessMime(string $filename): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        switch ($ext) {
            case 'pdf': return 'application/pdf';
            case 'xml': return 'application/xml';
            default:    return 'application/octet-stream';
        }
    }

    private function forwardNoRoute(): Forward
    {
        /** @var Forward $forward */
        $forward = $this->forwardFactory->create();
        $forward->forward('noroute');
        return $forward;
    }
}
