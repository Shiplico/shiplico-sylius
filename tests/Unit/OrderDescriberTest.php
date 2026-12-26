<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shiplico\SyliusPlugin\Event\OrderDescribed;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\OrderPaymentStates;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Tests\Shiplico\SyliusPlugin\OrderFactory;

final class OrderDescriberTest extends TestCase
{
    public function testDescribesTheOrder(): void
    {
        self::assertSame([
            'reference' => '000000007',
            'deliveryMode' => 'Express delivery',
            'weight' => '1.6',
            'weightUnit' => 'kg',
            'placedAt' => '2026-12-25T10:00:00+00:00',
            'recipient' => [
                'name' => 'Alix Example',
                'line1' => '1 Test Street',
                'postalCode' => '78701',
                'city' => 'Austin',
                'state' => 'TX',
                'country' => 'US',
                'phone' => '+15125550100',
                'email' => 'buyer@example.com',
            ],
            'articles' => [['name' => 'Soap Lavender', 'reference' => 'SOAP', 'weight' => 800, 'unitPrice' => 650, 'quantity' => 2]],
            'currency' => 'EUR',
            'shippingPrice' => 1290,
        ], self::describe(OrderFactory::create()));
    }

    public function testNeverInventsAWeight(): void
    {
        $data = self::describe(OrderFactory::create([0.8, null]));

        self::assertArrayNotHasKey('weight', $data);
        self::assertArrayNotHasKey('weightUnit', $data);
    }

    public function testDoesNotSendTheProvinceOfTheOtherCountries(): void
    {
        self::assertArrayNotHasKey('state', self::describe(OrderFactory::create(country: 'FR', province: 'FR-76'))['recipient']);
    }

    public function testTheProjectCanAddAPickupPoint(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(OrderDescribed::class, static function (OrderDescribed $event): void {
            $event->data['pickupPoint'] = '012345';
        });

        self::assertSame('012345', (new OrderDescriber($dispatcher))->describe(OrderFactory::create())['pickupPoint']);
    }

    #[DataProvider('orders')]
    public function testChoosesTheOrdersThatWaitForAParcel(bool $expected, \Closure $change): void
    {
        $change($order = OrderFactory::create());

        self::assertSame($expected, (new OrderDescriber(new EventDispatcher()))->isWaiting($order));
    }

    /**
     * @return iterable<string, array{bool, \Closure(Order): void}>
     */
    public static function orders(): iterable
    {
        yield 'paid' => [true, static function (Order $order): void {}];
        yield 'not paid' => [false, static fn (Order $order) => $order->setPaymentState(OrderPaymentStates::STATE_AWAITING_PAYMENT)];
        yield 'shipped' => [false, static fn (Order $order) => $order->getShipments()->first()->setState('shipped')];
        yield 'download' => [false, static fn (Order $order) => $order->removeShipments()];
    }

    /**
     * @return array<string, mixed>
     */
    private static function describe(Order $order): array
    {
        return (new OrderDescriber(new EventDispatcher(), 'kg'))->describe($order);
    }
}
