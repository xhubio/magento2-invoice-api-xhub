<?php
/**
 * HTTP wrapper for invoice-api.xhub.io.
 *
 * Uses Magento's HTTP\Client\Curl helper so we inherit framework-wide
 * proxy / SSL settings. Bearer auth header is set per request.
 *
 * Mirrors the WooCommerce ApiClient pattern:
 *   - get_all_formats   → getFormats()
 *   - generate          → generate(country, format, payload, templateId)
 *   - validate          → validate(country, payload)
 *   - build_error_message → static buildErrorMessage($response)
 *
 * NO usage of raw `curl_*()` or `eval()` — only Magento\Framework\HTTP\Client\Curl.
 */

declare(strict_types=1);

namespace Xhubio\InvoiceApiXhub\Model;

use Magento\Framework\HTTP\Client\Curl;
use Psr\Log\LoggerInterface;

class ApiClient
{
    private const TIMEOUT_SECONDS = 30;

    /** @var Curl */
    private $curl;

    /** @var LoggerInterface */
    private $logger;

    public function __construct(Curl $curl, LoggerInterface $logger)
    {
        $this->curl   = $curl;
        $this->logger = $logger;
    }

    /**
     * GET /api/v1/invoice/formats
     *
     * @return array{success:bool,formats?:array,error?:string,statusCode?:int}
     */
    public function getFormats(string $apiKey, string $baseUrl): array
    {
        return $this->request('GET', rtrim($baseUrl, '/') . '/api/v1/invoice/formats', null, $apiKey);
    }

    /**
     * POST /api/v1/invoice/{country}/{format}/generate
     *
     * @param array  $invoice    Mapped invoice payload (see OrderMapper)
     * @param string $templateId Optional template UUID (empty = API default)
     */
    public function generate(
        string $country,
        string $format,
        array $invoice,
        string $apiKey,
        string $baseUrl,
        string $templateId = ''
    ): array {
        $path = '/api/v1/invoice/' . rawurlencode(strtolower($country))
              . '/' . rawurlencode(strtolower($format))
              . '/generate';
        $body = ['invoice' => $invoice];
        if ($templateId !== '') {
            $body['templateId'] = $templateId;
        }
        return $this->request('POST', rtrim($baseUrl, '/') . $path, $body, $apiKey);
    }

    /**
     * POST /api/v1/invoice/{country}/validate
     */
    public function validate(string $country, array $invoice, string $apiKey, string $baseUrl): array
    {
        $path = '/api/v1/invoice/' . rawurlencode(strtolower($country)) . '/validate';
        return $this->request('POST', rtrim($baseUrl, '/') . $path, ['invoice' => $invoice], $apiKey);
    }

    /**
     * Low-level HTTP. Returns array with `success` flag plus decoded JSON
     * body, or `success=false` + `error` string on transport errors.
     */
    private function request(string $method, string $url, ?array $body, string $apiKey): array
    {
        if ($apiKey === '') {
            return [
                'success' => false,
                'error'   => (string) __('API key is not configured. Open Stores -> Configuration -> Sales -> Invoice-api.xhub to add it.'),
            ];
        }

        $this->curl->setTimeout(self::TIMEOUT_SECONDS);
        $this->curl->setHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json',
        ]);

        try {
            if ($method === 'GET') {
                $this->curl->get($url);
            } else {
                $payload = $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
                $this->curl->post($url, $payload);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Invoice-api.xhub HTTP error: ' . $e->getMessage(), [
                'url' => $url,
                'method' => $method,
            ]);
            return [
                'success' => false,
                'error'   => $e->getMessage(),
            ];
        }

        $status = (int) $this->curl->getStatus();
        $raw    = (string) $this->curl->getBody();
        $parsed = json_decode($raw, true);

        if (!is_array($parsed)) {
            return [
                'success'    => false,
                'statusCode' => $status,
                'error'      => sprintf((string) __('Invoice API returned a non-JSON response (HTTP %d).'), $status),
            ];
        }

        if ($status < 200 || $status >= 300) {
            $parsed['success']    = isset($parsed['success']) ? (bool) $parsed['success'] : false;
            $parsed['statusCode'] = $status;
            if (empty($parsed['error']) && empty($parsed['errors']) && empty($parsed['message'])) {
                $parsed['error'] = sprintf((string) __('Invoice API HTTP error %d.'), $status);
            }
            return $parsed;
        }

        if (!isset($parsed['success'])) {
            $parsed['success'] = true;
        }
        return $parsed;
    }

    /**
     * Build a human-readable error string from a failed API response.
     * Mirrors the WC version 1:1 (Zod errors -> business-rule errors ->
     * compliance errors -> string error -> message -> fallback).
     */
    public static function buildErrorMessage($response): string
    {
        if (!is_array($response)) {
            return (string) __('Unknown invoice API error.');
        }
        // Zod-validation-style errors: `error` is an array of {code, path, message}
        if (!empty($response['error']) && is_array($response['error'])) {
            $first = reset($response['error']);
            if (is_array($first) && !empty($first['message'])) {
                $msg = $first['message'];
                if (!empty($first['path']) && is_array($first['path'])) {
                    $msg .= ' (' . (string) __('field:') . ' ' . implode('.', $first['path']) . ')';
                }
                return $msg;
            }
        }
        if (!empty($response['errors']) && is_array($response['errors'])) {
            $first = reset($response['errors']);
            if (is_array($first) && !empty($first['message'])) {
                $msg = $first['message'];
                if (!empty($first['field'])) {
                    $msg .= ' (' . (string) __('field:') . ' ' . $first['field'] . ')';
                }
                return $msg;
            }
        }
        if (!empty($response['complianceErrors']) && is_array($response['complianceErrors'])) {
            $first = reset($response['complianceErrors']);
            if (is_array($first) && !empty($first['message'])) {
                return $first['message'];
            }
        }
        if (!empty($response['error']) && is_string($response['error'])) {
            return $response['error'];
        }
        if (!empty($response['message']) && is_string($response['message'])) {
            return $response['message'];
        }
        return (string) __('Unknown invoice API error.');
    }
}
