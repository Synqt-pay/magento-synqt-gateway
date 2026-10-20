<?php
declare(strict_types=1);

namespace Synqt\Payment\Test\Unit\Cron;

use Magento\Framework\DB\Select;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Order\Collection;
use Magento\Sales\Model\ResourceModel\Order\CollectionFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Cron\SyncPendingPayments;
use Synqt\Payment\Model\PaymentProcessor;

class SyncPendingPaymentsTest extends TestCase
{
    public function testOneFailingOrderDoesNotStopTheRest()
    {
        $first = $this->createStub(Order::class);
        $second = $this->createStub(Order::class);

        $select = $this->createStub(Select::class);
        $select->method('join')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $collection = $this->createStub(Collection::class);
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$first, $second]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $processor = $this->createMock(PaymentProcessor::class);
        $processor->expects($this->exactly(2))
            ->method('sync')
            ->willReturnCallback(fn (Order $order) => $order === $first
                ? throw new \RuntimeException('SYNQT unreachable')
                : $order);

        (new SyncPendingPayments($factory, $processor, $this->createStub(LoggerInterface::class)))->execute();
    }
}
