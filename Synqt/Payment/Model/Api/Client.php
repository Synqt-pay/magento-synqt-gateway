<?php
declare(strict_types=1);

namespace Synqt\Payment\Model\Api;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Payment\Model\Method\Logger;
use Magento\Sales\Model\Order;
use Synqt\Payment\Model\Config;

/**
 * Client for the SYNQT Public API and Payment Web App.
 *
 * @see https://developers.synqt.io/api/payin-webapp.html
 */
class Client
{
    public const STATUS_SUCCESS = 'SUCCESS';
    public const STATUSES_FAILED = ['FAILED', 'REFUSED'];

    private const API_VERSION = '2';
    private const WEB_APP_TOKEN_VALIDITY = 3600;
    private const SERVER_TOKEN_VALIDITY = 60;

    /**
     * @param CurlFactory $curlFactory
     * @param Json $json
     * @param Config $config
     * @param UrlInterface $urlBuilder
     * @param Logger $logger
     */
    public function __construct(
        private readonly CurlFactory $curlFactory,
        private readonly Json $json,
        private readonly Config $config,
        private readonly UrlInterface $urlBuilder,
        private readonly Logger $logger
    ) {
    }

    /**
     * Builds the Payment Web App URL that the payer is redirected to.
     *
     * The token only allows the Web App to create and read this one payin, for
     * exactly the order amount and currency.
     *
     * @param Order $order
     * @param string $idPayin
     * @return string
     * @throws LocalizedException
     */
    public function getWebAppUrl(Order $order, string $idPayin): string
    {
        $storeId = (int)$order->getStoreId();
        $money = [
            'amount' => round((float)$order->getGrandTotal(), 2),
            'currencyCode' => $order->getOrderCurrencyCode(),
        ];
        $token = $this->createToken($storeId, self::WEB_APP_TOKEN_VALIDITY, [
            'POST /payins/!availablePaymentOptions',
            'POST /payins/' . $idPayin,
            'GET /payins/' . $idPayin,
            'GET /merchant-info',
        ], $money);
        $returnUrl = $this->urlBuilder->getUrl('synqt/checkout/complete', ['_secure' => true]);

        return $this->config->getWebAppUrl($storeId) . '?' . http_build_query([
            'merchantCode' => $this->config->getMerchantId($storeId),
            'idPayin' => $idPayin,
            'token' => $token,
            'amount' => $money['amount'],
            'currencyCode' => $money['currencyCode'],
            'callbackUrl' => $this->urlBuilder->getUrl('synqt/checkout/callback', ['_secure' => true]),
            'returnUrl' => $returnUrl,
        ]);
    }

    /**
     * Fetches the payin detail, or null when the payer never submitted it.
     *
     * @param string $idPayin
     * @param int $storeId
     * @return array<string, mixed>|null
     * @throws LocalizedException
     */
    public function getPayin(string $idPayin, int $storeId): ?array
    {
        $path = 'payins/' . $idPayin;
        $token = $this->createToken($storeId, self::SERVER_TOKEN_VALIDITY, ['GET /' . $path]);

        return $this->request('GET', $path, $storeId, ['Authorization' => 'Bearer ' . $token], null, [410]);
    }

    /**
     * Issues a JWT limited to the given operations.
     *
     * @param int $storeId
     * @param int $validitySecs
     * @param string[] $operations
     * @param array|null $money
     * @return string
     * @throws LocalizedException
     */
    private function createToken(int $storeId, int $validitySecs, array $operations, ?array $money = null): string
    {
        $payload = array_filter([
            'merchantCode' => $this->config->getMerchantId($storeId),
            'validitySecs' => $validitySecs,
            'operations' => $operations,
            'money' => $money,
            'timestamp' => time(),
        ]);

        $headers = [];
        $privateKey = $this->config->getPrivateKey($storeId);
        if ($privateKey !== '') {
            $body = $this->json->serialize($payload);
            $key = openssl_pkey_get_private($privateKey);
            if ($key === false || !openssl_sign($body, $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new LocalizedException(__('The SYNQT private key is not valid.'));
            }
            $headers['X-SIGNATURE'] = base64_encode($signature);
        } else {
            $payload['secret'] = $this->config->getSecret($storeId);
            $body = $this->json->serialize($payload);
        }

        $response = $this->request('POST', 'auth-tokens', $storeId, $headers, $body);
        if (empty($response['token'])) {
            throw new LocalizedException(__('SYNQT did not issue an authorisation token.'));
        }

        return (string)$response['token'];
    }

    /**
     * Sends an API request and decodes the JSON response.
     *
     * @param string $method
     * @param string $path
     * @param int $storeId
     * @param array $headers
     * @param string|null $body
     * @param int[] $nullStatuses HTTP statuses that mean "no such entity"
     * @return array<string, mixed>|null
     * @throws LocalizedException
     */
    private function request(
        string $method,
        string $path,
        int $storeId,
        array $headers,
        ?string $body = null,
        array $nullStatuses = []
    ): ?array {
        $url = $this->config->getApiUrl($storeId) . $path;
        $curl = $this->curlFactory->create();
        $curl->setTimeout(30);
        $curl->setHeaders($headers + [
            'X-API-Version' => self::API_VERSION,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ]);

        $log = [
            'method' => $method,
            'url' => $url,
            'request' => $body === null ? null : $this->json->unserialize($body),
        ];
        try {
            $method === 'POST' ? $curl->post($url, (string)$body) : $curl->get($url);
            $status = $curl->getStatus();
            $responseBody = (string)$curl->getBody();
            $data = $responseBody === '' ? [] : $this->json->unserialize($responseBody);
            $log += ['status' => $status, 'response' => $data];
        } catch (\Exception $e) {
            $log['error'] = $e->getMessage();
            throw new LocalizedException(__('Unable to reach SYNQT. Please try again.'), $e);
        } finally {
            $this->logger->debug($log, ['secret', 'token']);
        }

        if (in_array($status, $nullStatuses, true)) {
            return null;
        }
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            throw new LocalizedException(__('SYNQT rejected the request (HTTP %1).', $status));
        }

        return $data;
    }
}
