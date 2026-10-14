<?php
declare(strict_types=1);

namespace Synqt\Payment\Gateway\Command;

use Magento\Framework\DataObject;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;

/**
 * Places the order in pending_payment until SYNQT confirms the payment.
 * The payer is sent to the hosted payment page after the order is saved.
 */
class InitializeCommand implements CommandInterface
{
    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject): void
    {
        /** @var DataObject $stateObject */
        $stateObject = $commandSubject['stateObject'];
        $payment = SubjectReader::readPayment($commandSubject)->getPayment();

        /** @var Order $order */
        $order = $payment->getOrder();
        $order->setCanSendNewEmailFlag(false);

        $stateObject->setState(Order::STATE_PENDING_PAYMENT);
        $stateObject->setStatus($order->getConfig()->getStateDefaultStatus(Order::STATE_PENDING_PAYMENT));
        $stateObject->setIsNotified(false);
    }
}
