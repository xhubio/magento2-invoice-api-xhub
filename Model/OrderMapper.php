<?php
/**
 * Maps a Magento Sales\Model\Order into the invoice JSON shape required
 * by invoice-api.xhub.io (POST /api/v1/invoice/{country}/{format}/generate).
 *
 * Schema reference (live API spec 1.2.0):
 *   - flat seller/buyer addresses (street, city, postalCode, countryCode)
 *   - items[] with position/description/quantity/unit/unitPrice/taxRate/
 *     netAmount/taxAmount/grossAmount
 *   - subtotal + total + taxSummary[]
 *   - paymentTerms.dueDays
 *   - countrySpecific.{countryCode, leitwegId | buyerReference} for DE
 *
 * Mirrors WooCommerce class-invoice-api-xhub-order-mapper.php 1:1.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Address;

class OrderMapper
{
    private const PAYMENT_DUE_DAYS_DEFAULT = 14;

    /** @var Settings */
    private $settings;

    /** @var InvoiceSequence */
    private $sequence;

    public function __construct(Settings $settings, InvoiceSequence $sequence)
    {
        $this->settings = $settings;
        $this->sequence = $sequence;
    }

    /**
     * Build the API-ready invoice payload.
     *
     * @return array<string,mixed>
     */
    public function mapOrder(Order $order): array
    {
        $storeId = (int) $order->getStoreId();
        $country = $this->settings->getCountry($storeId);

        $issueDate = $this->dateToIso((string) $order->getCreatedAt());
        $dueDays = self::PAYMENT_DUE_DAYS_DEFAULT;
        $dueDate = $this->addDaysIso($issueDate, $dueDays);

        $items = $this->buildItems($order);
        $taxSummary = $this->buildTaxSummary($items);
        $subtotal = $this->sumKey($items, 'netAmount');
        $total = $this->sumKey($items, 'grossAmount');

        $invoice = [
            'invoiceNumber' => $this->buildInvoiceNumber($order, $storeId),
            'type'          => 'invoice',
            'issueDate'     => $issueDate,
            'dueDate'       => $dueDate,
            'currency'      => $order->getOrderCurrencyCode() ?: 'EUR',
            'seller'        => $this->buildSeller($storeId),
            'buyer'         => $this->buildBuyer($order),
            'items'         => $items,
            'subtotal'      => $this->round($subtotal),
            'total'         => $this->round($total),
            'taxSummary'    => $taxSummary,
            'paymentTerms'  => ['dueDays' => $dueDays],
        ];

        $countrySpecific = $this->buildCountrySpecific($country, $order);
        if (!empty($countrySpecific)) {
            $invoice['countrySpecific'] = $countrySpecific;
        }

        $note = trim((string) $order->getCustomerNote());
        if ($note !== '') {
            $invoice['note'] = $note;
        }

        return $invoice;
    }

    private function buildInvoiceNumber(Order $order, int $storeId): string
    {
        $format = $this->settings->getNumberFormat($storeId);
        if ($format === '') {
            $format = 'INV-{order_number}';
        }

        $createdAt = (string) $order->getCreatedAt();
        $year = $createdAt !== '' ? substr($createdAt, 0, 4) : gmdate('Y');
        $month = $createdAt !== '' ? substr($createdAt, 5, 2) : gmdate('m');
        $day = $createdAt !== '' ? substr($createdAt, 8, 2) : gmdate('d');

        // Resolve {seq} / {seq:NNNN} first so the counter only advances when
        // the format actually requests it. Padding width is the string-length
        // of the hint (so {seq:0000} = 4 digits) — using strlen() avoids
        // (int) '0000' == 0.
        if (preg_match('/\{seq(?::([0-9]+))?\}/', $format, $m)) {
            $padding = isset($m[1]) ? strlen($m[1]) : 0;
            $seq = $this->sequence->next(InvoiceSequence::RESET_YEARLY, $year, $month);
            $seqStr = $padding > 0 ? str_pad((string) $seq, $padding, '0', STR_PAD_LEFT) : (string) $seq;
            $format = preg_replace('/\{seq(?::[0-9]+)?\}/', $seqStr, $format);
        }

        $orderNumber = (string) ($order->getIncrementId() ?: $order->getId());

        return strtr($format, [
            '{order_number}' => $orderNumber,
            '{order_id}'     => (string) $order->getId(),
            '{year}'         => $year,
            '{month}'        => $month,
            '{day}'          => $day,
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function buildSeller(int $storeId): array
    {
        $seller = $this->settings->getSellerArray($storeId);
        $required = [
            'name'        => $seller['name'],
            'street'      => $seller['street'],
            'city'        => $seller['city'],
            'postalCode'  => $seller['postalCode'],
            'countryCode' => $seller['countryCode'] !== '' ? $seller['countryCode'] : 'DE',
        ];
        $optional = array_filter([
            'vatId' => trim($seller['vatId']),
            'email' => trim($seller['email']),
        ], static function ($v) { return $v !== ''; });
        $result = array_merge($required, $optional);
        $bankAccount = $this->buildSellerBankAccount($storeId, $required['name']);
        if ($bankAccount !== null) {
            $result['bankAccount'] = $bankAccount;
        }
        return $result;
    }

    /**
     * Build the seller.bankAccount block when an IBAN is configured.
     * Required for ZUGFeRD / Factur-X SEPA payment terms; optional for
     * pure XRechnung B2G (Leitweg-ID covers the payment routing).
     *
     * @return array<string,string>|null
     */
    private function buildSellerBankAccount(int $storeId, string $sellerNameFallback): ?array
    {
        $iban = trim($this->settings->getSellerIban($storeId));
        if ($iban === '') {
            return null;
        }
        $bic = trim($this->settings->getSellerBic($storeId));
        $bankName = trim($this->settings->getSellerBankName($storeId));
        $holder = trim($this->settings->getSellerAccountHolder($storeId));
        if ($holder === '') {
            $holder = $sellerNameFallback;
        }
        $out = ['iban' => $iban];
        if ($bic !== '') {
            $out['bic'] = $bic;
        }
        if ($bankName !== '') {
            $out['bankName'] = $bankName;
        }
        if ($holder !== '') {
            $out['accountHolder'] = $holder;
        }
        return $out;
    }

    /**
     * @return array<string,string>
     */
    private function buildBuyer(Order $order): array
    {
        $billing = $order->getBillingAddress();
        if (!$billing instanceof Address) {
            return [
                'name'        => (string) __('Customer'),
                'street'      => '',
                'city'        => '',
                'postalCode'  => '',
                'countryCode' => 'DE',
            ];
        }
        $company = (string) $billing->getCompany();
        $first   = (string) $billing->getFirstname();
        $last    = (string) $billing->getLastname();
        $name = $company !== '' ? $company : trim($first . ' ' . $last);

        $streetParts = $billing->getStreet();
        $street = is_array($streetParts) ? trim(implode(' ', array_filter($streetParts))) : (string) $streetParts;

        $required = [
            'name'        => $name !== '' ? $name : (string) __('Customer'),
            'street'      => $street,
            'city'        => (string) $billing->getCity(),
            'postalCode'  => (string) $billing->getPostcode(),
            'countryCode' => strtoupper((string) $billing->getCountryId()),
        ];
        $email = trim((string) ($billing->getEmail() ?: $order->getCustomerEmail()));
        if ($email !== '') {
            $required['email'] = $email;
        }
        return $required;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function buildItems(Order $order): array
    {
        $items = [];
        $position = 1;

        foreach ($order->getAllVisibleItems() as $orderItem) {
            $qty = (float) $orderItem->getQtyOrdered();
            $netTotal = (float) $orderItem->getRowTotal();
            $taxTotal = (float) $orderItem->getTaxAmount();
            $taxRate = $this->deriveTaxRate($netTotal, $taxTotal);
            $unitNet = $qty > 0 ? $netTotal / $qty : $netTotal;

            $items[] = [
                'position'        => $position++,
                'description'     => (string) $orderItem->getName(),
                'quantity'        => $this->round($qty),
                'unit'            => 'H87',
                'unitPrice'       => $this->round($unitNet),
                'taxRate'         => $taxRate,
                'taxCategoryCode' => $this->deriveTaxCategoryCode($taxRate),
                'netAmount'       => $this->round($netTotal),
                'taxAmount'       => $this->round($taxTotal),
                'grossAmount'     => $this->round($netTotal + $taxTotal),
            ];
        }

        $shippingNet = (float) $order->getShippingAmount();
        $shippingTax = (float) $order->getShippingTaxAmount();
        if ($shippingNet > 0 || $shippingTax > 0) {
            $rate = $this->deriveTaxRate($shippingNet, $shippingTax);
            $items[] = [
                'position'        => $position++,
                'description'     => (string) ($order->getShippingDescription() ?: __('Shipping')),
                'quantity'        => 1,
                'unit'            => 'H87',
                'unitPrice'       => $this->round($shippingNet),
                'taxRate'         => $rate,
                'taxCategoryCode' => $this->deriveTaxCategoryCode($rate),
                'netAmount'       => $this->round($shippingNet),
                'taxAmount'       => $this->round($shippingTax),
                'grossAmount'     => $this->round($shippingNet + $shippingTax),
            ];
        }

        return $items;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function buildTaxSummary(array $items): array
    {
        $byRate = [];
        foreach ($items as $item) {
            $rate = (string) $item['taxRate'];
            if (!isset($byRate[$rate])) {
                $byRate[$rate] = [
                    'taxRate'         => $item['taxRate'],
                    'taxCategoryCode' => $this->deriveTaxCategoryCode($item['taxRate']),
                    'netAmount'       => 0.0,
                    'taxAmount'       => 0.0,
                ];
            }
            $byRate[$rate]['netAmount'] += $item['netAmount'];
            $byRate[$rate]['taxAmount'] += $item['taxAmount'];
        }

        $summary = [];
        foreach ($byRate as $entry) {
            $summary[] = [
                'taxRate'         => $entry['taxRate'],
                'taxCategoryCode' => $entry['taxCategoryCode'],
                'netAmount'       => $this->round($entry['netAmount']),
                'taxAmount'       => $this->round($entry['taxAmount']),
            ];
        }
        return $summary;
    }

    /**
     * UNTDID 5305 tax category code:
     *   S = Standard rated (default for any rate > 0)
     *   Z = Zero rated
     */
    private function deriveTaxCategoryCode($taxRate): string
    {
        return ((float) $taxRate) > 0 ? 'S' : 'Z';
    }

    /**
     * @return array<string,string>
     */
    private function buildCountrySpecific(string $country, Order $order): array
    {
        if ($country !== 'DE') {
            return [];
        }
        // No first-class storage for Leitweg-ID / buyer reference on
        // standard Magento orders. We fall back to the order increment
        // id as a buyerReference. If a downstream module sets these on
        // the order's extension attributes, future versions can read them.
        $cs = ['countryCode' => 'DE'];
        $cs['buyerReference'] = (string) ($order->getIncrementId() ?: $order->getId());
        return $cs;
    }

    private function deriveTaxRate(float $net, float $tax): float
    {
        if ($net <= 0) {
            return 0.0;
        }
        return round(($tax / $net) * 100.0, 2);
    }

    private function dateToIso(string $createdAt): string
    {
        if ($createdAt === '') {
            return gmdate('Y-m-d');
        }
        // Magento `created_at` is 'Y-m-d H:i:s' UTC.
        $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $createdAt);
        if ($dt instanceof \DateTime) {
            return $dt->format('Y-m-d');
        }
        // Fallback: substring the first 10 chars if it looks like ISO.
        if (strlen($createdAt) >= 10 && substr($createdAt, 4, 1) === '-' && substr($createdAt, 7, 1) === '-') {
            return substr($createdAt, 0, 10);
        }
        return gmdate('Y-m-d');
    }

    private function addDaysIso(string $iso, int $days): string
    {
        $dt = \DateTime::createFromFormat('Y-m-d', $iso);
        if (!$dt) {
            $dt = new \DateTime();
        }
        $dt->modify('+' . max(0, $days) . ' days');
        return $dt->format('Y-m-d');
    }

    private function sumKey(array $items, string $key): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $total += isset($item[$key]) ? (float) $item[$key] : 0.0;
        }
        return $total;
    }

    private function round($value): float
    {
        return round((float) $value, 2);
    }
}
