<?php
declare(strict_types=1);

namespace Synqt\Payment\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use PHPUnit\Framework\TestCase;
use Synqt\Payment\Model\Config;

class ConfigTest extends TestCase
{
    public function testGetPrivateKeyRewrapsSingleLinePem()
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), $pem);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(str_replace("\n", ' ', $pem));
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnArgument(0);

        $key = (new Config($scopeConfig, $encryptor))->getPrivateKey();

        $this->assertNotFalse(openssl_pkey_get_private($key));
    }
}
