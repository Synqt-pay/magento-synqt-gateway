<?php
declare(strict_types=1);

namespace Synqt\Payment\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;

class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @param UrlInterface $urlBuilder
     */
    public function __construct(private readonly UrlInterface $urlBuilder)
    {
    }

    /**
     * @inheritdoc
     */
    public function getConfig(): array
    {
        return [
            'payment' => [
                Config::METHOD_CODE => [
                    'redirectUrl' => $this->urlBuilder->getUrl('synqt/checkout/redirect'),
                ],
            ],
        ];
    }
}
