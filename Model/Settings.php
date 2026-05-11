<?php
/**
 * Configuration accessor for Xhubio_InvoiceApiXhub.
 *
 * Wraps ScopeConfigInterface so callers don't have to know about
 * the `xhubio_invoice/*` config-path layout. EncryptorInterface decrypts
 * the obscured api_key field on read.
 *
 * Scope: Store. Store-scope overrides fall back to website -> default.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;

class Settings
{
    public const PATH_API_KEY        = 'xhubio_invoice/general/api_key';
    public const PATH_BASE_URL       = 'xhubio_invoice/general/base_url';
    public const PATH_COUNTRY        = 'xhubio_invoice/general/country';
    public const PATH_FORMAT         = 'xhubio_invoice/general/format';
    public const PATH_TRIGGER        = 'xhubio_invoice/general/trigger';
    public const PATH_NUMBER_FORMAT  = 'xhubio_invoice/general/number_format';
    public const PATH_TEMPLATE_ID    = 'xhubio_invoice/general/template_id';
    public const PATH_ATTACH_EMAIL   = 'xhubio_invoice/general/attach_email';

    public const PATH_SELLER_NAME         = 'xhubio_invoice/seller/name';
    public const PATH_SELLER_VAT_ID       = 'xhubio_invoice/seller/vat_id';
    public const PATH_SELLER_STREET       = 'xhubio_invoice/seller/street';
    public const PATH_SELLER_POSTAL_CODE  = 'xhubio_invoice/seller/postal_code';
    public const PATH_SELLER_CITY         = 'xhubio_invoice/seller/city';
    public const PATH_SELLER_COUNTRY_CODE = 'xhubio_invoice/seller/country_code';
    public const PATH_SELLER_EMAIL        = 'xhubio_invoice/seller/email';
    public const PATH_SELLER_IBAN           = 'xhubio_invoice/seller/iban';
    public const PATH_SELLER_BIC            = 'xhubio_invoice/seller/bic';
    public const PATH_SELLER_BANK_NAME      = 'xhubio_invoice/seller/bank_name';
    public const PATH_SELLER_ACCOUNT_HOLDER = 'xhubio_invoice/seller/account_holder';

    public const DEFAULT_BASE_URL = 'https://service.invoice-api.xhub.io';

    /** @var ScopeConfigInterface */
    private $scopeConfig;

    /** @var EncryptorInterface */
    private $encryptor;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        EncryptorInterface $encryptor
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
    }

    public function getApiKey(?int $storeId = null): string
    {
        $raw = (string) $this->scopeConfig->getValue(
            self::PATH_API_KEY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if ($raw === '') {
            return '';
        }
        // ScopeConfig may return either the encrypted blob (admin form
        // path) or already-decrypted plaintext (other code paths).
        // EncryptorInterface::decrypt returns the input unchanged if it
        // doesn't recognize the format, which makes this safe either way.
        return (string) $this->encryptor->decrypt($raw);
    }

    public function getBaseUrl(?int $storeId = null): string
    {
        $url = (string) $this->scopeConfig->getValue(
            self::PATH_BASE_URL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return rtrim($url !== '' ? $url : self::DEFAULT_BASE_URL, '/');
    }

    public function getCountry(?int $storeId = null): string
    {
        $v = (string) $this->scopeConfig->getValue(self::PATH_COUNTRY, ScopeInterface::SCOPE_STORE, $storeId);
        return strtoupper($v !== '' ? $v : 'DE');
    }

    public function getFormat(?int $storeId = null): string
    {
        $v = (string) $this->scopeConfig->getValue(self::PATH_FORMAT, ScopeInterface::SCOPE_STORE, $storeId);
        return strtolower($v !== '' ? $v : 'xrechnung');
    }

    public function getTrigger(?int $storeId = null): string
    {
        $v = (string) $this->scopeConfig->getValue(self::PATH_TRIGGER, ScopeInterface::SCOPE_STORE, $storeId);
        return $v !== '' ? $v : 'on_complete';
    }

    public function getNumberFormat(?int $storeId = null): string
    {
        $v = (string) $this->scopeConfig->getValue(self::PATH_NUMBER_FORMAT, ScopeInterface::SCOPE_STORE, $storeId);
        return $v !== '' ? $v : 'INV-{order_number}';
    }

    public function getTemplateId(?int $storeId = null): string
    {
        return trim((string) $this->scopeConfig->getValue(
            self::PATH_TEMPLATE_ID,
            ScopeInterface::SCOPE_STORE,
            $storeId
        ));
    }

    public function isAttachEmailEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::PATH_ATTACH_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @return array<string,string>
     */
    public function getSellerArray(?int $storeId = null): array
    {
        return [
            'name'        => (string) $this->scopeConfig->getValue(self::PATH_SELLER_NAME, ScopeInterface::SCOPE_STORE, $storeId),
            'vatId'       => (string) $this->scopeConfig->getValue(self::PATH_SELLER_VAT_ID, ScopeInterface::SCOPE_STORE, $storeId),
            'street'      => (string) $this->scopeConfig->getValue(self::PATH_SELLER_STREET, ScopeInterface::SCOPE_STORE, $storeId),
            'postalCode'  => (string) $this->scopeConfig->getValue(self::PATH_SELLER_POSTAL_CODE, ScopeInterface::SCOPE_STORE, $storeId),
            'city'        => (string) $this->scopeConfig->getValue(self::PATH_SELLER_CITY, ScopeInterface::SCOPE_STORE, $storeId),
            'countryCode' => strtoupper((string) $this->scopeConfig->getValue(self::PATH_SELLER_COUNTRY_CODE, ScopeInterface::SCOPE_STORE, $storeId)),
            'email'       => (string) $this->scopeConfig->getValue(self::PATH_SELLER_EMAIL, ScopeInterface::SCOPE_STORE, $storeId),
        ];
    }

    public function getSellerIban(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(self::PATH_SELLER_IBAN, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getSellerBic(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(self::PATH_SELLER_BIC, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getSellerBankName(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(self::PATH_SELLER_BANK_NAME, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function getSellerAccountHolder(?int $storeId = null): string
    {
        return (string) $this->scopeConfig->getValue(self::PATH_SELLER_ACCOUNT_HOLDER, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Quick boolean: is the module fully configured (API key + seller name
     * + seller country)? Used by the OrderHandler to short-circuit before
     * even attempting the API call.
     */
    public function isConfigured(?int $storeId = null): bool
    {
        if ($this->getApiKey($storeId) === '') {
            return false;
        }
        $seller = $this->getSellerArray($storeId);
        return $seller['name'] !== '' && $seller['countryCode'] !== '';
    }
}
