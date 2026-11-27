<?php

namespace Omnipay\Klix\Tests;

use PHPUnit\Framework\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * @return array<string, mixed>
     */
    protected function fixture(string $name): array
    {
        $data = json_decode($this->fixtureRaw($name), true);

        if (!is_array($data)) {
            throw new \RuntimeException('Fixture is not a JSON object: ' . $name);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    protected function fixtureRaw(string $name): string
    {
        $path = __DIR__ . '/Mock/' . $name;

        if (!is_file($path)) {
            throw new \RuntimeException('Fixture not found: ' . $path);
        }

        return (string) file_get_contents($path);
    }
}
