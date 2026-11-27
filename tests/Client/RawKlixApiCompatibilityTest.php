<?php

namespace Omnipay\Klix\Tests\Client;

use Klix\KlixApi;
use Omnipay\Klix\Client\RawKlixApi;
use Omnipay\Klix\Tests\TestCase;

/**
 * `RawKlixApi` deliberately reaches into two SDK internals: it extends
 * `KlixApi` and uses the protected `$client` property. If an SDK upgrade
 * changes either, these tests fail before a confusing runtime error.
 */
final class RawKlixApiCompatibilityTest extends TestCase
{
    public function testRawClientStillExtendsTheSdkClient(): void
    {
        self::assertTrue(is_subclass_of(RawKlixApi::class, KlixApi::class));
        self::assertFalse((new \ReflectionClass(KlixApi::class))->isFinal());
    }

    public function testSdkStillExposesTheClientPropertyRawClientUses(): void
    {
        $reflection = new \ReflectionClass(KlixApi::class);

        self::assertTrue($reflection->hasProperty('client'), 'KlixApi::$client disappeared');
        self::assertFalse(
            $reflection->getProperty('client')->isPrivate(),
            'RawKlixApi requires KlixApi::$client to be protected or public'
        );
    }

    public function testSdkConstructorStillMatchesWhatRawClientCalls(): void
    {
        $constructor = (new \ReflectionClass(KlixApi::class))->getConstructor();

        self::assertNotNull($constructor, 'KlixApi has no constructor');

        $parameters = $constructor->getParameters();
        self::assertSame(
            ['brandId', 'apiKey', 'base', 'config'],
            array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $parameters)
        );
        self::assertFalse($parameters[0]->isOptional());
        self::assertFalse($parameters[1]->isOptional());
        self::assertTrue($parameters[2]->isOptional());
        self::assertTrue($parameters[3]->isOptional());
    }
}
