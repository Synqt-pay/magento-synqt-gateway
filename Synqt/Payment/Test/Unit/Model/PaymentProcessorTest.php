<?php
declare(strict_types=1);

namespace Synqt\Payment\Test\Unit\Model;

use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\ResourceModel\Order\Payment\CollectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Model\Api\Client;
use Synqt\Payment\Model\Config;
use Synqt\Payment\Model\PaymentProcessor;

class PaymentProcessorTest extends TestCase
{
    /**
     * @return array<string, array{?string, bool, bool, bool}>
     */
    public static function payinProvider(): array
    {
        return [
            'success captures' => ['SUCCESS', false, true, false],
            'failed cancels' => ['FAILED', false, false, true],
            'refused cancels' => ['REFUSED', false, false, true],
            'processing waits' => ['PROCESSING', true, false, false],
            'not started waits for callback' => [null, false, false, false],
            'not started cancels on return' => [null, true, false, true],
        ];
    }

    #[DataProvider('payinProvider')]
    public function testSyncAppliesPayinStatus(?string $status, bool $cancelIfNotStarted, bool $capture, bool $cancel)
    {
        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['registerCaptureNotification', 'getLastTransId'])
            ->getMock();
        $payment->method('getLastTransId')->willReturn('T-1');
        $payment->expects($capture ? $this->once() : $this->never())
            ->method('registerCaptureNotification')
            ->with(123.45);

        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'getId', 'getStoreId', 'getState', 'getPayment', 'getOrderCurrencyCode', 'registerCancellation',
            ])
            ->getMock();
        $order->method('getId')->willReturn(7);
        $order->method('getStoreId')->willReturn(1);
        $order->method('getState')->willReturn(Order::STATE_PENDING_PAYMENT);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getOrderCurrencyCode')->willReturn('ZAR');
        $order->expects($cancel ? $this->once() : $this->never())->method('registerCancellation');

        $client = $this->createStub(Client::class);
        $client->method('getPayin')->willReturn($status === null ? null : [
            'paymentRequested' => ['money' => ['amount' => 123.45, 'currencyCode' => 'ZAR']],
            'process' => ['status' => $status],
        ]);
        $repository = $this->createStub(OrderRepositoryInterface::class);
        $repository->method('get')->willReturn($order);
        $lockManager = $this->createStub(LockManagerInterface::class);
        $lockManager->method('lock')->willReturn(true);

        (new PaymentProcessor(
            $client,
            $this->createStub(Config::class),
            $repository,
            $this->createStub(CollectionFactory::class),
            $this->createStub(OrderSender::class),
            $lockManager,
            $this->createStub(LoggerInterface::class)
        ))->sync($order, $cancelIfNotStarted);
    }
}
