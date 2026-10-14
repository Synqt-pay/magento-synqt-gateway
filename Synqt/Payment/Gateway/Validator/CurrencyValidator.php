<?php
declare(strict_types=1);

namespace Synqt\Payment\Gateway\Validator;

use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterface;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;
use Synqt\Payment\Model\Config;

/**
 * Hides the method at checkout when the order currency is not enabled for SYNQT.
 */
class CurrencyValidator extends AbstractValidator
{
    /**
     * @param ResultInterfaceFactory $resultFactory
     * @param Config $config
     */
    public function __construct(
        ResultInterfaceFactory $resultFactory,
        private readonly Config $config
    ) {
        parent::__construct($resultFactory);
    }

    /**
     * @inheritdoc
     */
    public function validate(array $validationSubject): ResultInterface
    {
        $storeId = isset($validationSubject['storeId']) ? (int)$validationSubject['storeId'] : null;

        return $this->createResult(
            in_array($validationSubject['currency'], $this->config->getAllowedCurrencies($storeId), true)
        );
    }
}
