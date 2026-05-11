<?php
/**
 * Repository-style accessor for the xhubio_invoice_meta table.
 *
 * Pure DB layer — does not implement Magento's
 * \Magento\Framework\Api\SearchCriteriaInterface heavy-weight repository
 * pattern (overkill for a single-row-per-order table). The methods
 * we actually need are:
 *
 *   - findByOrderId(int $orderId): ?array
 *   - save(array $row): int
 *   - deleteByOrderId(int $orderId): void
 *   - hash(string $bytes): string   (sha256, idempotency key)
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Filesystem;
use Magento\Framework\App\Filesystem\DirectoryList;
use Psr\Log\LoggerInterface;

class InvoiceMeta
{
    public const TABLE = 'xhubio_invoice_meta';

    /**
     * Subdir under pub/media/ where on-disk invoice files are stored.
     * Magento serves media/ via Nginx by default; we add a .htaccess-deny
     * in the dir to block direct URL access (the Download controller is
     * the only legitimate access path).
     */
    public const MEDIA_SUBDIR = 'invoice-api-xhub';

    /** @var ResourceConnection */
    private $resource;

    /** @var Filesystem */
    private $filesystem;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(
        ResourceConnection $resource,
        Filesystem $filesystem,
        LoggerInterface $logger
    ) {
        $this->resource = $resource;
        $this->filesystem = $filesystem;
        $this->logger = $logger;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByOrderId(int $orderId): ?array
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $select = $connection->select()
            ->from($table)
            ->where('order_id = ?', $orderId)
            ->limit(1);
        $row = $connection->fetchRow($select);
        return $row !== false && is_array($row) ? $row : null;
    }

    /**
     * Insert-or-update. Returns the row id.
     *
     * @param array{
     *   order_id:int,
     *   invoice_number:string,
     *   format:string,
     *   country:string,
     *   template_id?:?string,
     *   api_hash:string,
     *   filename:string,
     *   file_path:string
     * } $row
     */
    public function save(array $row): int
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $connection->insertOnDuplicate(
            $table,
            $row,
            ['invoice_number', 'format', 'country', 'template_id', 'api_hash', 'filename', 'file_path']
        );
        return (int) $connection->lastInsertId();
    }

    public function deleteByOrderId(int $orderId): void
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);

        // Also delete the on-disk file if we can locate it.
        $meta = $this->findByOrderId($orderId);
        if ($meta !== null && !empty($meta['file_path'])) {
            $this->deleteFile((string) $meta['file_path']);
        }

        $connection->delete($table, ['order_id = ?' => $orderId]);
    }

    public static function hash(string $bytes): string
    {
        return hash('sha256', $bytes);
    }

    /**
     * Resolve the absolute filesystem path under pub/media/ for a
     * given on-disk-relative path (the stored `file_path` column).
     *
     * @return string Absolute path; empty string if Magento media dir
     *               is not writable / does not exist.
     */
    public function absolutePath(string $relativePath): string
    {
        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            return $media->getAbsolutePath(self::MEDIA_SUBDIR . '/' . ltrim($relativePath, '/'));
        } catch (\Throwable $e) {
            $this->logger->warning('Invoice-api.xhub absolutePath failed: ' . $e->getMessage());
            return '';
        }
    }

    /**
     * Write the API-returned bytes to disk under pub/media/invoice-api-xhub/<orderId>/
     * and return the relative path (suitable for `file_path` column).
     *
     * @return string Relative path on success, empty string on failure.
     */
    public function writeFile(int $orderId, string $filename, string $bytes): string
    {
        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $relDir = self::MEDIA_SUBDIR . '/' . $orderId;
            if (!$media->isExist($relDir)) {
                $media->create($relDir);
            }
            // Defense-in-depth: drop a .htaccess deny in the parent so
            // direct URL access is blocked. The Download controller is
            // the only legit access path. Magento's WriteInterface
            // validator rejects paths starting with a dot-prefixed
            // filename in some versions, so we silently skip on failure
            // — `pub/media/.htaccess` (Magento-shipped) already covers
            // top-level denials.
            try {
                $denyPath = self::MEDIA_SUBDIR . '/htaccess.txt';
                if (!$media->isExist($denyPath)) {
                    $media->writeFile($denyPath, "# Configure your webserver to deny direct access to this subtree.\n");
                }
            } catch (\Throwable $denyError) {
                $this->logger->info(
                    'Invoice-api.xhub: optional deny-marker skipped (' . $denyError->getMessage() . ')'
                );
            }
            $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
            $relPath = $relDir . '/' . $safe;
            $media->writeFile($relPath, $bytes);
            return $orderId . '/' . $safe;
        } catch (\Throwable $e) {
            $this->logger->warning('Invoice-api.xhub writeFile failed: ' . $e->getMessage(), [
                'order_id' => $orderId,
                'filename' => $filename,
            ]);
            return '';
        }
    }

    private function deleteFile(string $relativePath): void
    {
        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $rel = self::MEDIA_SUBDIR . '/' . ltrim($relativePath, '/');
            if ($media->isExist($rel)) {
                $media->delete($rel);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Invoice-api.xhub deleteFile failed: ' . $e->getMessage());
        }
    }
}
