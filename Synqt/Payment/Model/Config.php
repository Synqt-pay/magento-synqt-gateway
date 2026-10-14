<?php
declare(strict_types=1);

namespace Synqt\Payment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Payment\Gateway\Config\Config as GatewayConfig;

/**
 * Typed access to the payment/synqt configuration group.
 */
class Config extends GatewayConfig
{
    public const METHOD_CODE = 'synqt';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     * @param string $methodCode
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor,
        string $methodCode = self::METHOD_CODE
    ) {
        parent::__construct($scopeConfig, $methodCode);
    }

    /**
     * Base URL of the SYNQT Public API, with a trailing slash.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getApiUrl(?int $storeId = null): string
    {
        return rtrim((string)$this->getValue('api_url', $storeId), '/') . '/';
    }

    /**
     * Base URL of the SYNQT Payment Web App, with a trailing slash.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getWebAppUrl(?int $storeId = null): string
    {
        return rtrim((string)$this->getValue('webapp_url', $storeId), '/') . '/';
    }

    /**
     * SYNQT Merchant ID (merchantCode).
     *
     * @param int|null $storeId
     * @return string
     */
    public function getMerchantId(?int $storeId = null): string
    {
        return trim((string)$this->getValue('merchant_id', $storeId));
    }

    /**
     * PEM private key used to sign auth token requests, or '' if not set.
     *
     * Admin "obscure" fields are single-line, so the PEM body is re-wrapped.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPrivateKey(?int $storeId = null): string
    {
        $pem = trim($this->encryptor->decrypt((string)$this->getValue('private_key', $storeId)));
        if (!preg_match('/^(-----BEGIN [A-Z ]+-----)(.+)(-----END [A-Z ]+-----)$/s', $pem, $parts)) {
            return $pem;
        }

        return $parts[1] . "\n" . chunk_split(preg_replace('/\s+/', '', $parts[2]), 64, "\n") . $parts[3] . "\n";
    }

    /**
     * Deprecated Merchant Secret Key, used only when no private key is set.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSecret(?int $storeId = null): string
    {
        return $this->encryptor->decrypt((string)$this->getValue('secret', $storeId));
    }

    /**
     * Prefix that keeps idPayin unique across stores sharing one merchant account.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getOrderIdPrefix(?int $storeId = null): string
    {
        return trim((string)$this->getValue('order_id_prefix', $storeId));
    }

    /**
     * Currencies the method is offered for.
     *
     * @param int|null $storeId
     * @return string[]
     */
    public function getAllowedCurrencies(?int $storeId = null): array
    {
        return array_filter(explode(',', (string)$this->getValue('allowed_currencies', $storeId)));
    }
}
