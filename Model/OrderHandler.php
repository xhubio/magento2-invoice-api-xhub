<?php
/**
 * High-level "generate an invoice for this order" orchestrator.
 *
 *   - Reads settings (api_key, base_url, country, format, templateId)
 *   - Maps the order via OrderMapper
 *   - Calls ApiClient::generate
 *   - On success: writes the file to disk + stores meta row
 *   - On failure: logs + adds a status-history comment on the order
 *
 * Called both from the auto-generate Observer (OrderSaveAfter) and from
 * the manual Generate-now action on the order-view block.
 *
 * Idempotency: the meta row's `api_hash` (sha256 of API response bytes)
 * lets us skip re-running generate if nothing about the order has
 * changed. Per-template/per-format/per-country changes invalidate the
 * cache automatically because the URL path includes them.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class OrderHandler
{
    /** @var Settings */
    private $settings;

    /** @var ApiClient */
    private $apiClient;

    /** @var OrderMapper */
    private $orderMapper;

    /** @var InvoiceMeta */
    private $invoiceMeta;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        Settings $settings,
        ApiClient $apiClient,
        OrderMapper $orderMapper,
        InvoiceMeta $invoiceMeta,
        LoggerInterface $logger
    ) {
        $this->settings = $settings;
        $this->apiClient = $apiClient;
        $this->orderMapper = $orderMapper;
        $this->invoiceMeta = $invoiceMeta;
        $this->logger = $logger;
    }

    /**
     * Generate (or re-generate) the invoice for the given order.
     *
     * @return array{success:bool,message:string,skipped?:bool}
     */
    public function generate(Order $order, bool $force = false): array
    {
        $orderId = (int) $order->getId();
        $storeId = (int) $order->getStoreId();

        if (!$this->settings->isConfigured($storeId)) {
            $msg = (string) __('Invoice-api.xhub is not fully configured (missing API key or seller details).');
            $this->logger->info('Invoice-api.xhub skipped order #' . $orderId . ': ' . $msg);
            return ['success' => false, 'message' => $msg, 'skipped' => true];
        }

        // Idempotency: if a meta row exists AND we're not forcing,
        // skip. (Force = manual "Re-generate" button.)
        $existing = $this->invoiceMeta->findByOrderId($orderId);
        if ($existing !== null && !$force) {
            return [
                'success' => true,
                'message' => (string) __('Already generated.'),
                'skipped' => true,
            ];
        }

        $apiKey = $this->settings->getApiKey($storeId);
        $baseUrl = $this->settings->getBaseUrl($storeId);
        $country = $this->settings->getCountry($storeId);
        $format = $this->settings->getFormat($storeId);
        $templateId = $this->settings->getTemplateId($storeId);

        try {
            $payload = $this->orderMapper->mapOrder($order);
        } catch (\Throwable $e) {
            $this->logger->error('Invoice-api.xhub mapOrder failed for order #' . $orderId . ': ' . $e->getMessage());
            $this->addOrderHistory($order, (string) __('Invoice-api.xhub: payload mapping failed — %1', $e->getMessage()));
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $response = $this->apiClient->generate($country, $format, $payload, $apiKey, $baseUrl, $templateId);

        // Data presence + string-type are the authoritative success signal.
        // The API's `success` flag may be false even when generation
        // produced a valid file (compliance warnings vs. hard errors).
        if (empty($response['data']) || !is_string($response['data'])) {
            $msg = ApiClient::buildErrorMessage($response);
            $this->logger->error('Invoice-api.xhub generate failed for order #' . $orderId . ': ' . $msg);
            $this->addOrderHistory($order, (string) __('Invoice-api.xhub generate failed: %1', $msg));
            return ['success' => false, 'message' => $msg];
        }

        $decoded = base64_decode($response['data'], true);
        if ($decoded === false) {
            $msg = (string) __('Invoice-api.xhub returned non-base64 data.');
            $this->logger->error('Invoice-api.xhub bad-data response for order #' . $orderId);
            $this->addOrderHistory($order, $msg);
            return ['success' => false, 'message' => $msg];
        }

        $filename = isset($response['filename']) ? (string) $response['filename'] : ('invoice-' . $orderId . '.xml');
        $fmtKey = isset($response['format']) ? (string) $response['format'] : $format;

        $filePath = $this->invoiceMeta->writeFile($orderId, $filename, $decoded);
        if ($filePath === '') {
            $msg = (string) __('Invoice-api.xhub: file write failed (media dir not writable).');
            $this->logger->error($msg . ' order #' . $orderId);
            $this->addOrderHistory($order, $msg);
            return ['success' => false, 'message' => $msg];
        }

        $this->invoiceMeta->save([
            'order_id'       => $orderId,
            'invoice_number' => (string) ($payload['invoiceNumber'] ?? ''),
            'format'         => $fmtKey,
            'country'        => strtoupper($country),
            'template_id'    => $templateId !== '' ? $templateId : null,
            'api_hash'       => InvoiceMeta::hash($decoded),
            'filename'       => $filename,
            'file_path'      => $filePath,
        ]);

        $bytes = strlen($decoded);
        $this->addOrderHistory(
            $order,
            (string) __('Invoice-api.xhub generated: format=%1 file=%2 bytes=%3', $fmtKey, $filename, $bytes)
        );
        $this->logger->info(sprintf(
            'Invoice-api.xhub generated order #%d: %s (%d bytes, country=%s, format=%s, template=%s)',
            $orderId,
            $filename,
            $bytes,
            $country,
            $fmtKey,
            $templateId !== '' ? $templateId : 'default'
        ));

        return ['success' => true, 'message' => $filename];
    }

    private function addOrderHistory(Order $order, string $comment): void
    {
        try {
            $order->addCommentToStatusHistory($comment);
            $order->save();
        } catch (\Throwable $e) {
            $this->logger->warning('Invoice-api.xhub history-comment save failed: ' . $e->getMessage());
        }
    }
}
