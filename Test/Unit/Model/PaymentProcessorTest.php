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
     * @param string $status
     * @param array $extra
     * @return array
     */
    private static function payin(string $status, array $extra = []): array
    {
        return array_replace_recursive([
            'paymentRequested' => ['money' => ['amount' => 123.45, 'currencyCode' => 'ZAR']],
            'process' => ['status' => $status],
        ], $extra);
    }

    /**
     * @return array<string, array{?array, bool, ?string}>
     */
    public static function payinProvider(): array
    {
        $credited = fn (float $amount) => ['paymentMethodResponse' => ['money' => [
            'amount' => $amount, 'currencyCode' => 'ZAR',
        ]]];

        return [
            'success captures' => [self::payin('SUCCESS'), false, 'capture'],
            'success with matching credit captures' => [self::payin('SUCCESS', $credited(123.45)), false, 'capture'],
            'success with lower credit is reviewed' => [self::payin('SUCCESS', $credited(100.00)), false, 'review'],
            'success with different amount flag is reviewed' => [self::payin('SUCCESS', ['process' => [
                'failureReasons' => ['failureReasonCode' => 'DIFFERENT_AMOUNT_CONFIRMED'],
            ]]), false, 'review'],
            'failed cancels' => [self::payin('FAILED'), false, 'cancel'],
            'refused cancels' => [self::payin('REFUSED'), false, 'cancel'],
            'processing waits' => [self::payin('PROCESSING'), true, null],
            'not started waits for callback' => [null, false, null],
            'not started cancels on return' => [null, true, 'cancel'],
        ];
    }

    #[DataProvider('payinProvider')]
    public function testSyncAppliesPayinStatus(?array $payin, bool $cancelIfNotStarted, ?string $outcome)
    {
        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['registerCaptureNotification', 'getLastTransId'])
            ->getMock();
        $payment->method('getLastTransId')->willReturn('T-1');
        $payment->expects($outcome === 'capture' ? $this->once() : $this->never())
            ->method('registerCaptureNotification')
            ->with(123.45);

        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods([
                'getId', 'getStoreId', 'getState', 'getPayment', 'getOrderCurrencyCode', 'getGrandTotal',
                'registerCancellation', 'setState', 'setStatus', 'addCommentToStatusHistory',
            ])
            ->getMock();
        $order->method('getId')->willReturn(7);
        $order->method('getStoreId')->willReturn(1);
        $order->method('getState')->willReturn(Order::STATE_PENDING_PAYMENT);
        $order->method('getPayment')->willReturn($payment);
        $order->method('getOrderCurrencyCode')->willReturn('ZAR');
        $order->method('getGrandTotal')->willReturn(123.45);
        $order->method('setStatus')->willReturnSelf();
        $order->expects($outcome === 'cancel' ? $this->once() : $this->never())->method('registerCancellation');
        $order->expects($outcome === 'review' ? $this->once() : $this->never())
            ->method('setState')
            ->with(Order::STATE_PAYMENT_REVIEW)
            ->willReturnSelf();

        $client = $this->createStub(Client::class);
        $client->method('getPayin')->willReturn($payin);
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
