<?php
/**
 * Uninstall cleanup for Xhubio_InvoiceApiXhub.
 *
 * Drops our two tables + clears module-specific configuration rows.
 * The on-disk file directory (media/invoice-api-xhub/) is intentionally
 * NOT deleted — operators may want to keep generated invoices around for
 * legal retention reasons (UStG: 10 years).
 *
 * Magento 2.3+ supports `bin/magento module:uninstall`; this class is
 * called during that flow.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Setup;

use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\SchemaSetupInterface;
use Magento\Framework\Setup\UninstallInterface;

class UninstallData implements UninstallInterface
{
    public function uninstall(SchemaSetupInterface $setup, ModuleContextInterface $context): void
    {
        $setup->startSetup();
        $connection = $setup->getConnection();

        foreach (['xhubio_invoice_meta', 'xhubio_invoice_seq'] as $name) {
            $table = $setup->getTable($name);
            if ($connection->isTableExists($table)) {
                $connection->dropTable($table);
            }
        }

        // Clean up our config rows. Magento doesn't auto-purge these on
        // module uninstall.
        $configTable = $setup->getTable('core_config_data');
        if ($connection->isTableExists($configTable)) {
            $connection->delete($configTable, ['path LIKE ?' => 'xhubio_invoice/%']);
        }

        $setup->endSetup();
    }
}
