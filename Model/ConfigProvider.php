<?php
declare(strict_types=1);

namespace Synqt\Payment\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository;

class ConfigProvider implements ConfigProviderInterface
{
    /**
     * @param UrlInterface $urlBuilder
     * @param Repository $assetRepo
     */
    public function __construct(
        private readonly UrlInterface $urlBuilder,
        private readonly Repository $assetRepo
    ) {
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
                    'iconUrl' => $this->assetRepo->getUrl('Synqt_Payment::images/icon.png'),
                ],
            ],
        ];
    }
}
