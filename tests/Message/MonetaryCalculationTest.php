<?php

namespace Omnipay\Klix\Tests\Message;

use Omnipay\Common\Exception\InvalidRequestException;
use Omnipay\Common\Item;
use Omnipay\Common\ItemBag;
use Omnipay\Klix\Gateway;
use Omnipay\Klix\Tests\TestCase;

/**
 * Item prices are major-unit decimals; Klix expects minor-unit integers.
 * The helpers parse decimals exactly and round each line half-up, so totals do
 * not drift with floating-point arithmetic.
 */
final class MonetaryCalculationTest extends TestCase
{
    public function testEurWithTwoDecimalsAndMultipleProducts(): void
    {
        $data = $this->data('EUR', '39.99', [
            ['name' => 'T-shirt', 'quantity' => '2', 'price' => '19.99'],
            ['name' => 'Sticker', 'quantity' => '1', 'price' => '0.01'],
        ]);

        self::assertSame([
            ['name' => 'T-shirt', 'quantity' => 2.0, 'price' => 1999],
            ['name' => 'Sticker', 'quantity' => 1.0, 'price' => 1],
        ], $data['purchase']['products']);
    }

    public function testJpyWithZeroDecimals(): void
    {
        $data = $this->data('JPY', '2000', [
            ['name' => 'Book', 'quantity' => '2', 'price' => '1000'],
        ]);

        self::assertSame(1000, $data['purchase']['products'][0]['price']);
    }

    public function testJpyRoundsFractionalYenHalfUp(): void
    {
        $data = $this->data('JPY', '2', [
            ['name' => 'Half yen', 'quantity' => '1', 'price' => '1.5'],
        ]);

        self::assertSame(2, $data['purchase']['products'][0]['price']);
    }

    public function testThreeDecimalCurrencyKeepsThousandths(): void
    {
        $data = $this->data('KWD', '2.468', [
            ['name' => 'Dinar item', 'quantity' => '2', 'price' => '1.234'],
        ]);

        self::assertSame(1234, $data['purchase']['products'][0]['price']);
    }

    public function testFractionalQuantities(): void
    {
        $data = $this->data('EUR', '1.50', [
            ['name' => 'Half kilo', 'quantity' => '0.5', 'price' => '3.00'],
        ]);

        self::assertSame(300, $data['purchase']['products'][0]['price']);
        self::assertSame(0.5, $data['purchase']['products'][0]['quantity']);
    }

    public function testLineRoundingIsHalfUp(): void
    {
        $data = $this->data('EUR', '0.02', [
            ['name' => 'Round up', 'quantity' => '1.5', 'price' => '0.01'],
        ]);

        // 1.5 minor units rounds to 2.
        self::assertSame(1, $data['purchase']['products'][0]['price']);
    }

    public function testARoundingTieGoesUp(): void
    {
        $data = $this->data('EUR', '0.02', [
            ['name' => 'Tie', 'quantity' => '0.5', 'price' => '0.03'],
        ]);

        // 1.5 minor units: a tie rounds up to 2.
        self::assertSame(3, $data['purchase']['products'][0]['price']);
    }

    public function testAFractionalLineOnALargePriceStaysExact(): void
    {
        $data = $this->data('EUR', '60.00', [
            ['name' => 'Bulk', 'quantity' => '1.5', 'price' => '40.00'],
        ]);

        self::assertSame(4000, $data['purchase']['products'][0]['price']);
    }

    public function testSixDecimalQuantitiesAreConsumedExactly(): void
    {
        $data = $this->data('EUR', '1.23', [
            ['name' => 'Precise', 'quantity' => '1.234567', 'price' => '1.00'],
        ]);

        // 123.4567 minor units rounds to 123.
        self::assertSame(100, $data['purchase']['products'][0]['price']);
    }

    public function testAFractionalLineThatWouldOverflowIsRejected(): void
    {
        $request = $this->request('KWD', '0.001', [
            ['name' => 'Huge', 'quantity' => '1.5', 'price' => '9223372036854775.807'],
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('too large');

        $request->getData();
    }

    public function testPriceDigitsBeyondCurrencyPrecisionRoundHalfUp(): void
    {
        $data = $this->data('EUR', '1.01', [
            ['name' => 'Up', 'quantity' => '1', 'price' => '1.005'],
        ]);
        self::assertSame(101, $data['purchase']['products'][0]['price']);

        $data = $this->data('EUR', '1.00', [
            ['name' => 'Down', 'quantity' => '1', 'price' => '1.004'],
        ]);
        self::assertSame(100, $data['purchase']['products'][0]['price']);
    }

    public function testExactDecimalTotalsAvoidFloatDrift(): void
    {
        $items = [];

        for ($i = 0; $i < 10; $i++) {
            $items[] = ['name' => 'Penny', 'quantity' => '1', 'price' => '0.10'];
        }

        $data = $this->data('EUR', '1.00', $items);

        self::assertCount(10, $data['purchase']['products']);
        self::assertSame(10, $data['purchase']['products'][0]['price']);
    }

    public function testInvalidQuantitiesAreRejected(): void
    {
        foreach (['0', '-1', 'abc', '1e3'] as $quantity) {
            $request = $this->request('EUR', '1.00', [
                ['name' => 'Bad quantity', 'quantity' => $quantity, 'price' => '1.00'],
            ]);

            try {
                $request->getData();
                self::fail('Expected an InvalidRequestException for quantity ' . $quantity);
            } catch (InvalidRequestException $exception) {
                self::assertStringContainsString('quantit', $exception->getMessage());
            }
        }
    }

    public function testInvalidPriceIsRejected(): void
    {
        $request = $this->request('EUR', '1.00', [
            ['name' => 'Bad price', 'quantity' => '1', 'price' => 'one euro'],
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('price');

        $request->getData();
    }

    public function testMismatchedTotalsAreRejected(): void
    {
        $request = $this->request('EUR', '9.99', [
            ['name' => 'Widget', 'quantity' => '2', 'price' => '5.00'],
        ]);

        $this->expectException(InvalidRequestException::class);
        $this->expectExceptionMessage('does not match the amount');

        $request->getData();
    }

    /**
     * @param list<array{name: string, quantity: string, price: string}> $items
     * @return array<string, mixed>
     */
    private function data(string $currency, string $amount, array $items): array
    {
        return $this->request($currency, $amount, $items)->getData();
    }

    /**
     * @param list<array{name: string, quantity: string, price: string}> $items
     */
    private function request(string $currency, string $amount, array $items)
    {
        $bag = new ItemBag();

        foreach ($items as $item) {
            $bag->add(new Item($item));
        }

        $gateway = new Gateway();
        $gateway->initialize([
            'brandId' => 'brand-1',
            'apiKey' => 'secret',
        ]);

        return $gateway->purchase([
            'amount' => $amount,
            'currency' => $currency,
            'returnUrl' => 'https://shop.test/ok',
            'clientEmail' => 'buyer@example.com',
            'items' => $bag,
        ]);
    }
}
