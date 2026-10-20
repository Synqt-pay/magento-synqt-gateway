<?php
declare(strict_types=1);

namespace Synqt\Payment\Cron;

use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Model\Config;
use Synqt\Payment\Model\PaymentProcessor;

/**
 * Re-checks pending SYNQT orders in case both the callback and the payer's
 * return were missed, so a paid order is not cancelled by Magento's
 * pending payment cleanup.
 */
class SyncPendingPayments
{
    /**
     * @param CollectionFactory $orderCollectionFactory
     * @param PaymentProcessor $paymentProcessor
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CollectionFactory $orderCollectionFactory,
        private readonly PaymentProcessor $paymentProcessor,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Syncs every pending payment order that has been sent to SYNQT.
     *
     * @return void
     */
    public function execute(): void
    {
        // shortcut: polls all pending orders one by one; page the query if volume nears SYNQT's 5 req/s limit.
        $orders = $this->orderCollectionFactory->create()
            ->addFieldToFilter('main_table.state', Order::STATE_PENDING_PAYMENT);
        $orders->getSelect()
            ->join(
                ['payment' => $orders->getTable('sales_order_payment')],
                'payment.parent_id = main_table.entity_id',
                []
            )
            ->where('payment.method = ?', Config::METHOD_CODE)
            ->where('payment.last_trans_id IS NOT NULL');

        foreach ($orders as $order) {
            try {
                $this->paymentProcessor->sync($order);
            } catch (\Exception $e) {
                $this->logger->error('SYNQT: cron sync failed for ' . $order->getIncrementId(), ['exception' => $e]);
            }
        }
    }
}
