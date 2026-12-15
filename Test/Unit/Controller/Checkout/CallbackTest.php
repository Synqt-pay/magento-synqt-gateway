<?php
declare(strict_types=1);

namespace Synqt\Payment\Test\Unit\Controller\Checkout;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Synqt\Payment\Controller\Checkout\Callback;
use Synqt\Payment\Model\PaymentProcessor;

class CallbackTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function invalidBodyProvider(): array
    {
        return [
            'not json' => ['not json'],
            'json scalar' => ['"T-1"'],
            'missing idEntity' => ['{}'],
            'illegal characters' => ['{"idEntity":"T-1\' OR 1=1"}'],
        ];
    }

    #[DataProvider('invalidBodyProvider')]
    public function testInvalidBodyIsRejectedWithoutLookup(string $body)
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getContent')->willReturn($body);
        $raw = $this->createMock(Raw::class);
        $raw->method('setContents')->willReturnSelf();
        $raw->expects($this->once())->method('setHttpResponseCode')->with(400)->willReturnSelf();
        $rawFactory = $this->createStub(RawFactory::class);
        $rawFactory->method('create')->willReturn($raw);
        $processor = $this->createMock(PaymentProcessor::class);
        $processor->expects($this->never())->method('getOrderByIdPayin');

        (new Callback($request, $rawFactory, new Json(), $processor, $this->createStub(LoggerInterface::class)))
            ->execute();
    }
}
