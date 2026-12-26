<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Shiplico\SyliusPlugin\Delivery\DeliveryModeCalculator;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Shiplico\SyliusPlugin\Webhook\ShiplicoConsumer;
use Sylius\Bundle\AdminBundle\Form\Type\ShippingMethodType;
use Sylius\Component\Addressing\Matcher\ZoneMatcherInterface;
use Sylius\Component\Addressing\Model\Zone;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\ShippingMethod;
use Sylius\Component\Shipping\Calculator\DelegatingCalculatorInterface;
use Sylius\Component\Shipping\Calculator\UndefinedShippingMethodException;
use Sylius\Component\Shipping\Checker\Eligibility\ShippingMethodEligibilityCheckerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Tests\Shiplico\SyliusPlugin\OrderFactory;
use Tests\Shiplico\SyliusPlugin\TestApplication\ShiplicoAnswers;

final class DeliveryModeTest extends KernelTestCase
{
    private const string ID = '01a2b37d-e983-759f-9665-cf30719afbec';

    private const array MODE = [
        'id' => self::ID,
        'name' => 'Tracked delivery',
        'carrier' => 'ups',
        'carrierName' => 'UPS',
        'service' => 'ups_standard',
        'currency' => 'EUR',
        'prices' => [
            ['country' => 'US', 'maxWeight' => 1000, 'amount' => 990],
            ['country' => 'US', 'maxWeight' => 5000, 'amount' => 1490],
            ['country' => 'RE', 'maxWeight' => 5000, 'amount' => 2990],
        ],
    ];

    protected function setUp(): void
    {
        self::getContainer()->get('cache.app')->clear();
        $this->answers()->modes = [self::MODE];
    }

    /**
     * @param \Closure(Order): void $change
     */
    #[DataProvider('carts')]
    public function testGivesThePriceOfTheCart(int $price, \Closure $change): void
    {
        $change($order = $this->cart());

        self::assertTrue($this->isEligible($order));
        self::assertSame($price, self::getContainer()->get(DelegatingCalculatorInterface::class)->calculate($order->getShipments()->first()));
    }

    /**
     * @return iterable<string, array{int, \Closure(Order): void}>
     */
    public static function carts(): iterable
    {
        yield 'two articles' => [1490, static function (Order $order): void {}];
        yield 'light' => [990, static fn (Order $order) => $order->getItems()->first()->getVariant()->setWeight(0.1)];
        yield 'overseas territory' => [2990, static function (Order $order): void {
            $order->getShippingAddress()->setCountryCode('FR');
            $order->getShippingAddress()->setPostcode('97400');
        }];
    }

    /**
     * @param \Closure(Order): void $change
     */
    #[DataProvider('otherCarts')]
    public function testHidesAModeThatDoesNotFit(\Closure $change): void
    {
        $change($order = $this->cart());

        self::assertFalse($this->isEligible($order));
        $this->expectException(UndefinedShippingMethodException::class);
        self::getContainer()->get(DelegatingCalculatorInterface::class)->calculate($order->getShipments()->first());
    }

    /**
     * @return iterable<string, array{\Closure(Order): void}>
     */
    public static function otherCarts(): iterable
    {
        yield 'another country' => [static fn (Order $order) => $order->getShippingAddress()->setCountryCode('CH')];
        yield 'heavy' => [static fn (Order $order) => $order->getItems()->first()->getVariant()->setWeight(9)];
        yield 'another currency' => [static fn (Order $order) => $order->setCurrencyCode('USD')];
        yield 'deleted mode' => [static fn (Order $order) => self::method($order)->setConfiguration(['mode' => 'deleted'])];
    }

    public function testTheDeliveryIsFreeFromAnAmount(): void
    {
        $this->answers()->modes = [['freeFrom' => 1300] + self::MODE];
        $order = $this->cart();
        self::assertSame(1300, $order->getItemsTotal());

        self::assertSame(0, self::getContainer()->get(DelegatingCalculatorInterface::class)->calculate($order->getShipments()->first()));
    }

    public function testAShopWithoutAnswerHidesTheMode(): void
    {
        $this->answers()->status = 503;

        self::assertFalse($this->isEligible($this->cart()));
    }

    public function testTheOtherMethodsStay(): void
    {
        $order = $this->cart();
        self::method($order)->setCalculator('flat_rate');

        self::assertTrue($this->isEligible($order));
        self::assertSame([], $this->answers()->calls);
    }

    public function testAMessageOfShiplicoReadsTheModesAgain(): void
    {
        self::assertTrue($this->isEligible($order = $this->cart()));
        $this->answers()->modes = [];
        self::assertTrue($this->isEligible($order));

        self::getContainer()->get(ShiplicoConsumer::class)->consume(new RemoteEvent('delivery_modes.updated', 'msg_1', []));

        self::assertFalse($this->isEligible($order));
    }

    public function testTheOrderGivesTheNameOfTheMode(): void
    {
        $order = $this->cart();

        self::assertSame('Express delivery', self::method($order)->getName());
        self::assertSame('Tracked delivery', self::getContainer()->get(OrderDescriber::class)->describe($order)['deliveryMode']);
    }

    public function testTheMerchantChoosesTheMode(): void
    {
        $form = self::getContainer()->get('form.factory')->create(ShippingMethodType::class, options: ['csrf_protection' => false]);
        $form->submit(['calculator' => DeliveryModeCalculator::TYPE, 'configuration' => ['mode' => self::ID]], false);

        self::assertSame(['mode' => self::ID], $form->get('configuration')->getData());
        self::assertSame('Tracked delivery (UPS, EUR)', $form->get('configuration')->get('mode')->createView()->vars['choices'][0]->label);
    }

    private function cart(): Order
    {
        $zone = new Zone();
        $zone->setCode('world');
        $zones = $this->createStub(ZoneMatcherInterface::class);
        $zones->method('matchAll')->willReturn([$zone]);
        self::getContainer()->set('sylius.matcher.zone', $zones);

        $order = OrderFactory::create();
        self::method($order)->setZone($zone);
        self::method($order)->setCalculator(DeliveryModeCalculator::TYPE);
        self::method($order)->setConfiguration(['mode' => self::ID]);

        return $order;
    }

    private static function method(OrderInterface $order): ShippingMethod
    {
        $method = $order->getShipments()->first()->getMethod();
        \assert($method instanceof ShippingMethod);

        return $method;
    }

    private function isEligible(Order $order): bool
    {
        return self::getContainer()->get(ShippingMethodEligibilityCheckerInterface::class)->isEligible($order->getShipments()->first(), self::method($order));
    }

    private function answers(): ShiplicoAnswers
    {
        return self::getContainer()->get(ShiplicoAnswers::class);
    }
}
