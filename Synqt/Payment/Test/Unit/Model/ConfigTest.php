<?php
declare(strict_types=1);

namespace Synqt\Payment\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Synqt\Payment\Model\Config;

class ConfigTest extends TestCase
{
    public function testGetPrivateKeyRewrapsSingleLinePem()
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(str_replace("\n", ' ', $pem));

        $key = (new Config($scopeConfig, Config::METHOD_CODE))->getPrivateKey();

        $this->assertNotFalse(openssl_pkey_get_private($key));
    }

    public function testGetSecretReturnsLoadedValueWithoutDecryptingAgain()
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('plain-secret');

        $this->assertSame('plain-secret', (new Config($scopeConfig, Config::METHOD_CODE))->getSecret());
    }
}
