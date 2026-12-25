<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin\Unit;

use PHPUnit\Framework\TestCase;
use Shiplico\SyliusPlugin\Event\OrderDescribed;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\Order;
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

    /**
     * @return array<string, mixed>
     */
    private static function describe(Order $order): array
    {
        return (new OrderDescriber(new EventDispatcher(), 'kg'))->describe($order);
    }
}
