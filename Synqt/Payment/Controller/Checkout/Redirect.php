<?php
declare(strict_types=1);

namespace Synqt\Payment\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect as ResultRedirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Model\Api\Client;
use Synqt\Payment\Model\Config;
use Synqt\Payment\Model\PaymentProcessor;

/**
 * Sends the payer of the just-placed order to the SYNQT Payment Web App.
 */
class Redirect implements HttpGetActionInterface
{
    /**
     * @param CheckoutSession $checkoutSession
     * @param Client $client
     * @param PaymentProcessor $paymentProcessor
     * @param OrderRepositoryInterface $orderRepository
     * @param RedirectFactory $redirectFactory
     * @param ManagerInterface $messageManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly Client $client,
        private readonly PaymentProcessor $paymentProcessor,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly RedirectFactory $redirectFactory,
        private readonly ManagerInterface $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): ResultRedirect
    {
        $result = $this->redirectFactory->create();
        $order = $this->checkoutSession->getLastRealOrder();

        if (!$order->getId()
            || $order->getPayment()?->getMethod() !== Config::METHOD_CODE
            || $order->getState() !== Order::STATE_PENDING_PAYMENT
        ) {
            return $result->setPath('checkout/cart');
        }

        try {
            return $result->setUrl($this->client->getWebAppUrl($order, $this->paymentProcessor->assignIdPayin($order)));
        } catch (\Exception $e) {
            $this->logger->error('SYNQT: redirect failed for ' . $order->getIncrementId(), ['exception' => $e]);
            $order->registerCancellation((string)__('SYNQT payment could not be started.'));
            $this->orderRepository->save($order);
            $this->checkoutSession->restoreQuote();
            $this->messageManager->addErrorMessage(
                $e instanceof LocalizedException
                    ? $e->getMessage()
                    : __('Payment could not be started. Please try again.')
            );

            return $result->setPath('checkout/cart');
        }
    }
}
