<?php
declare(strict_types=1);

namespace Synqt\Payment\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect as ResultRedirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Model\Config;
use Synqt\Payment\Model\PaymentProcessor;

/**
 * Landing page when the payer returns from the SYNQT Payment Web App.
 * The outcome is read from the SYNQT API, never from the request.
 */
class Complete implements HttpGetActionInterface
{
    /**
     * @param CheckoutSession $checkoutSession
     * @param PaymentProcessor $paymentProcessor
     * @param RedirectFactory $redirectFactory
     * @param ManagerInterface $messageManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly PaymentProcessor $paymentProcessor,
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

        if (!$order->getId() || $order->getPayment()?->getMethod() !== Config::METHOD_CODE) {
            return $result->setPath('checkout/cart');
        }

        try {
            $order = $this->paymentProcessor->sync($order, true);
        } catch (\Exception $e) {
            $this->logger->error('SYNQT: return sync failed for ' . $order->getIncrementId(), ['exception' => $e]);
        }

        if ($order->getState() === Order::STATE_CANCELED) {
            $this->checkoutSession->restoreQuote();
            $this->messageManager->addErrorMessage(__('Your payment was not completed. Please try again.'));

            return $result->setPath('checkout/cart');
        }

        // Still pending: the SYNQT callback will settle the order once SYNQT confirms.
        return $result->setPath('checkout/onepage/success');
    }
}
