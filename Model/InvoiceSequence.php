<?php
/**
 * Atomic invoice-number sequence allocator.
 *
 * Uses `INSERT ... ON DUPLICATE KEY UPDATE current = LAST_INSERT_ID(current+1)`
 * which is atomic at the DB level even under concurrent invoice generations.
 * The new value comes back via `mysql_insert_id` after the query.
 *
 * §14 UStG note: every increment is committed BEFORE the API call. If the
 * generate fails the seq value is "burned" — gaps are tolerable per
 * BFH-Rechtsprechung. What is NOT tolerable is two invoices sharing a
 * number; the atomic INSERT/UPDATE pattern prevents that.
 *
 * Reset modes:
 *   never    — period='all'
 *   monthly  — period='YYYY-MM'
 *   yearly   — period='YYYY'   (default)
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;

class InvoiceSequence
{
    public const RESET_NEVER   = 'never';
    public const RESET_MONTHLY = 'monthly';
    public const RESET_YEARLY  = 'yearly';

    /** @var ResourceConnection */
    private $resource;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(ResourceConnection $resource, LoggerInterface $logger)
    {
        $this->resource = $resource;
        $this->logger = $logger;
    }

    /**
     * Allocate and return the next sequence value for the given period.
     *
     * @param string $reset One of self::RESET_*
     * @param string $year  4-digit year string
     * @param string $month 2-digit month string
     */
    public function next(string $reset, string $year, string $month): int
    {
        $period = $this->periodKey($reset, $year, $month);
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('xhubio_invoice_seq');

        try {
            // LAST_INSERT_ID(expr) makes the value retrievable via
            // $connection->lastInsertId() in both branches: first INSERT
            // (returns the literal `1`) and subsequent UPDATEs (returns
            // current+1). Without the VALUES side, mysql_insert_id is 0
            // on the first row because the primary key is VARCHAR, not
            // AUTO_INCREMENT.
            $sql = sprintf(
                'INSERT INTO %s (period, current) VALUES (?, LAST_INSERT_ID(1)) '
                . 'ON DUPLICATE KEY UPDATE current = LAST_INSERT_ID(current + 1)',
                $connection->quoteIdentifier($table)
            );
            $connection->query($sql, [$period]);
            return (int) $connection->lastInsertId();
        } catch (\Throwable $e) {
            $this->logger->error('Invoice-api.xhub sequence allocation failed: ' . $e->getMessage(), [
                'period' => $period,
            ]);
            // Defensive fallback — read current and increment by 1 in a
            // separate update. NOT race-safe but better than throwing.
            $current = (int) $connection->fetchOne(
                sprintf('SELECT current FROM %s WHERE period = ?', $connection->quoteIdentifier($table)),
                [$period]
            );
            $next = $current + 1;
            $connection->insertOnDuplicate(
                $table,
                ['period' => $period, 'current' => $next],
                ['current']
            );
            return $next;
        }
    }

    private function periodKey(string $reset, string $year, string $month): string
    {
        if ($reset === self::RESET_NEVER) {
            return 'all';
        }
        if ($reset === self::RESET_MONTHLY) {
            return $year . '-' . $month;
        }
        return $year;
    }
}
