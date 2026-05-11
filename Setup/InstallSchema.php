<?php
/**
 * Install schema for Xhubio_InvoiceApiXhub.
 *
 * Two tables, mirroring the WooCommerce + PrestaShop schemas:
 *
 *   xhubio_invoice_seq
 *     PRIMARY KEY (period)
 *     current      bigint unsigned NOT NULL DEFAULT 0
 *     updated_at   timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE
 *
 *     period values:
 *       'all'      — never reset
 *       'YYYY'     — yearly (default)
 *       'YYYY-MM'  — monthly
 *
 *     The atomic sequence allocation uses LAST_INSERT_ID(expr) to make
 *     INSERT...ON DUPLICATE KEY UPDATE return the new value via
 *     mysql_insert_id (see Model/InvoiceSequence).
 *
 *   xhubio_invoice_meta
 *     PRIMARY KEY (id auto-increment)
 *     order_id        int(10) unsigned NOT NULL UNIQUE  (FK -> sales_order.entity_id CASCADE)
 *     invoice_number  varchar(64) NOT NULL
 *     format          varchar(32) NOT NULL
 *     country         varchar(2)  NOT NULL
 *     template_id     varchar(36) NULL
 *     api_hash        char(64)    NOT NULL  (sha256 of API response — idempotency)
 *     filename        varchar(255) NOT NULL
 *     file_path       varchar(512) NOT NULL  (relative to media/invoice-api-xhub/)
 *     generated_at    timestamp DEFAULT CURRENT_TIMESTAMP
 *
 * Magento 2.3+ has migrated to declarative schema via db_schema.xml, but
 * InstallSchema still works for backward compatibility. For Marketplace
 * submission we'll also ship a db_schema.xml; this file is a runtime
 * safety net.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Setup;

use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\Setup\InstallSchemaInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

class InstallSchema implements InstallSchemaInterface
{
    public function install(SchemaSetupInterface $setup, ModuleContextInterface $context): void
    {
        $setup->startSetup();

        $connection = $setup->getConnection();
        $seqTable = $setup->getTable('xhubio_invoice_seq');
        $metaTable = $setup->getTable('xhubio_invoice_meta');

        // ── xhubio_invoice_seq ──────────────────────────────────────────────
        if (!$connection->isTableExists($seqTable)) {
            $table = $connection->newTable($seqTable)
                ->addColumn(
                    'period',
                    Table::TYPE_TEXT,
                    32,
                    ['nullable' => false, 'primary' => true],
                    'Period key: "all" | "YYYY" | "YYYY-MM"'
                )
                ->addColumn(
                    'current',
                    Table::TYPE_BIGINT,
                    null,
                    ['unsigned' => true, 'nullable' => false, 'default' => 0],
                    'Current sequence value'
                )
                ->addColumn(
                    'updated_at',
                    Table::TYPE_TIMESTAMP,
                    null,
                    ['nullable' => false, 'default' => Table::TIMESTAMP_INIT_UPDATE],
                    'Last update timestamp'
                )
                ->setComment('Invoice-api.xhub atomic sequence counter');
            $connection->createTable($table);
        }

        // ── xhubio_invoice_meta ─────────────────────────────────────────────
        if (!$connection->isTableExists($metaTable)) {
            $orderTable = $setup->getTable('sales_order');
            $table = $connection->newTable($metaTable)
                ->addColumn(
                    'id',
                    Table::TYPE_INTEGER,
                    null,
                    ['identity' => true, 'unsigned' => true, 'nullable' => false, 'primary' => true],
                    'Meta ID'
                )
                ->addColumn(
                    'order_id',
                    Table::TYPE_INTEGER,
                    null,
                    ['unsigned' => true, 'nullable' => false],
                    'sales_order.entity_id'
                )
                ->addColumn('invoice_number', Table::TYPE_TEXT, 64, ['nullable' => false], 'Generated invoice number')
                ->addColumn('format',         Table::TYPE_TEXT, 32, ['nullable' => false], 'Format key (pdf|xrechnung|zugferd)')
                ->addColumn('country',        Table::TYPE_TEXT, 2,  ['nullable' => false], 'ISO 3166-1 alpha-2 country code')
                ->addColumn('template_id',    Table::TYPE_TEXT, 36, ['nullable' => true],  'Template UUID if a custom template was used')
                ->addColumn('api_hash',       Table::TYPE_TEXT, 64, ['nullable' => false], 'sha256(API response body) — idempotency')
                ->addColumn('filename',       Table::TYPE_TEXT, 255, ['nullable' => false], 'Filename as returned by API')
                ->addColumn('file_path',      Table::TYPE_TEXT, 512, ['nullable' => false], 'Path relative to media/invoice-api-xhub/')
                ->addColumn(
                    'generated_at',
                    Table::TYPE_TIMESTAMP,
                    null,
                    ['nullable' => false, 'default' => Table::TIMESTAMP_INIT],
                    'Generation timestamp'
                )
                ->addIndex(
                    $setup->getIdxName($metaTable, ['order_id'], \Magento\Framework\DB\Adapter\AdapterInterface::INDEX_TYPE_UNIQUE),
                    ['order_id'],
                    ['type' => \Magento\Framework\DB\Adapter\AdapterInterface::INDEX_TYPE_UNIQUE]
                )
                ->addForeignKey(
                    $setup->getFkName($metaTable, 'order_id', $orderTable, 'entity_id'),
                    'order_id',
                    $orderTable,
                    'entity_id',
                    Table::ACTION_CASCADE
                )
                ->setComment('Invoice-api.xhub per-order generation metadata');
            $connection->createTable($table);
        }

        $setup->endSetup();
    }
}
