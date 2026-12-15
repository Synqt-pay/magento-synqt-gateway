<?php
declare(strict_types=1);

namespace Synqt\Payment\Controller\Checkout;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Serialize\Serializer\Json;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Model\PaymentProcessor;

/**
 * Receives SYNQT payin status change callbacks.
 *
 * Callbacks are unsigned and only carry idEntity (the idPayin), so they are
 * treated as a prompt to re-read the payin from the API, which is the only
 * source the order is updated from.
 */
class Callback implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @param HttpRequest $request
     * @param RawFactory $rawFactory
     * @param Json $json
     * @param PaymentProcessor $paymentProcessor
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly HttpRequest $request,
        private readonly RawFactory $rawFactory,
        private readonly Json $json,
        private readonly PaymentProcessor $paymentProcessor,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): Raw
    {
        try {
            $data = $this->json->unserialize((string)$this->request->getContent());
        } catch (\InvalidArgumentException) {
            $data = null;
        }
        $idPayin = is_array($data) ? (string)($data['idEntity'] ?? '') : '';
        if (!preg_match('/^[A-Za-z0-9_-]{1,250}$/', $idPayin)) {
            return $this->respond(400);
        }

        // Unknown payins are acknowledged so SYNQT stops retrying them.
        $order = $this->paymentProcessor->getOrderByIdPayin($idPayin);
        if ($order === null) {
            return $this->respond(200);
        }

        try {
            $this->paymentProcessor->sync($order);
        } catch (\Exception $e) {
            $this->logger->error('SYNQT: callback sync failed for ' . $idPayin, ['exception' => $e]);

            // SYNQT retries non-200 callbacks 4 times at 2 minute intervals.
            return $this->respond(500);
        }

        return $this->respond(200);
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Callbacks cannot carry a form key; the payin is verified via the API instead.
     *
     * @param RequestInterface $request
     * @return bool|null
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    /**
     * Builds an empty response with the given HTTP status.
     *
     * @param int $code
     * @return Raw
     */
    private function respond(int $code): Raw
    {
        return $this->rawFactory->create()->setHttpResponseCode($code)->setContents('');
    }
}
