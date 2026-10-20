<?php
declare(strict_types=1);

namespace Synqt\Payment\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\ResourceModel\Order\Payment\CollectionFactory as PaymentCollectionFactory;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Model\Api\Client;

/**
 * Applies the payin state reported by SYNQT to a Magento order.
 *
 * Both the payer return and the callback call this, so it is idempotent and
 * serialised per order. Request data is never trusted: the payin is always
 * re-read from the SYNQT API before the order is changed.
 */
class PaymentProcessor
{
    /**
     * @param Client $client
     * @param Config $config
     * @param OrderRepositoryInterface $orderRepository
     * @param PaymentCollectionFactory $paymentCollectionFactory
     * @param OrderSender $orderSender
     * @param LockManagerInterface $lockManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Client $client,
        private readonly Config $config,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PaymentCollectionFactory $paymentCollectionFactory,
        private readonly OrderSender $orderSender,
        private readonly LockManagerInterface $lockManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Assigns the order its SYNQT idPayin, reusing an existing one.
     *
     * @param Order $order
     * @return string
     */
    public function assignIdPayin(Order $order): string
    {
        $payment = $order->getPayment();
        if (!$payment->getLastTransId()) {
            $prefix = $this->config->getOrderIdPrefix((int)$order->getStoreId());
            $payment->setLastTransId($prefix . $order->getIncrementId());
            $this->orderRepository->save($order);
        }

        return (string)$payment->getLastTransId();
    }

    /**
     * Finds the SYNQT order for an idPayin.
     *
     * @param string $idPayin
     * @return Order|null
     */
    public function getOrderByIdPayin(string $idPayin): ?Order
    {
        $payment = $this->paymentCollectionFactory->create()
            ->addFieldToFilter('method', Config::METHOD_CODE)
            ->addFieldToFilter('last_trans_id', $idPayin)
            ->setPageSize(1)
            ->getFirstItem();

        /** @var Order|null $order */
        $order = $payment->getParentId() ? $this->orderRepository->get((int)$payment->getParentId()) : null;

        return $order;
    }

    /**
     * Fetches the order's payin from SYNQT and updates the order to match.
     *
     * @param Order $order
     * @param bool $cancelIfNotStarted cancel when the payer never submitted the payin
     * @return Order the reloaded order
     * @throws LocalizedException
     */
    public function sync(Order $order, bool $cancelIfNotStarted = false): Order
    {
        $lock = 'synqt_payment_order_' . $order->getId();
        if (!$this->lockManager->lock($lock, 30)) {
            throw new LocalizedException(__('Order %1 is already being updated.', $order->getIncrementId()));
        }

        try {
            /** @var Order $order */
            $order = $this->orderRepository->get((int)$order->getId());
            $idPayin = (string)$order->getPayment()->getLastTransId();
            if ($order->getState() !== Order::STATE_PENDING_PAYMENT || $idPayin === '') {
                return $order;
            }

            $payin = $this->client->getPayin($idPayin, (int)$order->getStoreId());
            $status = (string)($payin['process']['status'] ?? '');

            if ($status === Client::STATUS_SUCCESS) {
                $this->registerPaid($order, $idPayin, $payin);
            } elseif (in_array($status, Client::STATUSES_FAILED, true)
                || ($payin === null && $cancelIfNotStarted)
            ) {
                $order->registerCancellation(
                    (string)__('SYNQT payin %1 was %2.', $idPayin, $status ?: 'not started')
                );
                $this->orderRepository->save($order);
            }

            return $order;
        } finally {
            $this->lockManager->unlock($lock);
        }
    }

    /**
     * Captures the order for a successful payin.
     *
     * Holds it for review instead when SYNQT credited a different amount.
     *
     * @param Order $order
     * @param string $idPayin
     * @param array $payin
     * @return void
     * @throws LocalizedException
     */
    private function registerPaid(Order $order, string $idPayin, array $payin): void
    {
        // paymentMethodResponse.money is what SYNQT credits to the merchant; moneyRequired is
        // only what the payer is asked to send, so it is deliberately not used here.
        $money = $payin['paymentMethodResponse']['money'] ?? $payin['paymentRequested']['money'] ?? [];
        if (($money['currencyCode'] ?? null) !== $order->getOrderCurrencyCode()) {
            throw new LocalizedException(__('SYNQT payin %1 currency does not match the order.', $idPayin));
        }

        $amount = (float)($money['amount'] ?? 0);
        $reasons = $payin['process']['failureReasons'] ?? [];
        $reasonCodes = isset($reasons['failureReasonCode'])
            ? [$reasons['failureReasonCode']]
            : array_column($reasons, 'failureReasonCode');

        if (abs($amount - (float)$order->getGrandTotal()) >= 0.005
            || in_array('DIFFERENT_AMOUNT_CONFIRMED', $reasonCodes, true)
        ) {
            $order->setState(Order::STATE_PAYMENT_REVIEW)
                ->setStatus(Order::STATUS_FRAUD)
                ->addCommentToStatusHistory((string)__(
                    'SYNQT payin %1 succeeded with %2 %3 credited against an order total of %4. '
                    . 'Check it in the SYNQT Merchant Back Office, then accept or deny the payment.',
                    $idPayin,
                    $money['currencyCode'],
                    number_format($amount, 2, '.', ''),
                    number_format((float)$order->getGrandTotal(), 2, '.', '')
                ));
            $this->orderRepository->save($order);

            return;
        }

        // shortcut: Magento checks the amount in base currency, so orders in another
        // currency land in payment review; convert to base before multi-currency stores.
        $order->getPayment()
            ->setTransactionId($idPayin)
            ->setCurrencyCode($money['currencyCode'])
            ->setIsTransactionClosed(true)
            ->registerCaptureNotification($amount);
        $this->orderRepository->save($order);

        try {
            $this->orderSender->send($order);
        } catch (\Exception $e) {
            $this->logger->error('SYNQT: order email failed for ' . $order->getIncrementId(), ['exception' => $e]);
        }
    }
}
