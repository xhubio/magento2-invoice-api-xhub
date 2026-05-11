<?php
/**
 * Magento 2 module registration for Xhubio_InvoiceApiXhub.
 *
 * Magento auto-discovers modules under app/code/<Vendor>/<Module>/ that
 * contain registration.php at the module root. This file declares the
 * module to Magento's component registry; module.xml then declares
 * dependencies and version.
 */

declare(strict_types=1);

\Magento\Framework\Component\ComponentRegistrar::register(
    \Magento\Framework\Component\ComponentRegistrar::MODULE,
    'Xhubio_InvoiceApiXhub',
    __DIR__
);
