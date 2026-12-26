<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin;

use Sylius\Component\Core\Model\Address;
use Sylius\Component\Core\Model\Adjustment;
use Sylius\Component\Core\Model\AdjustmentInterface;
use Sylius\Component\Core\Model\Customer;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\OrderItem;
use Sylius\Component\Core\Model\OrderItemUnit;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Model\Shipment;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\Model\ShippingMethod;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Core\OrderShippingStates;

final class OrderFactory
{
    /**
     * @param list<float|null> $weights the weight of each unit
     */
    public static function create(array $weights = [0.8, 0.8], string $country = 'US', ?string $province = 'US-TX'): Order
    {
        $address = new Address();
        $address->setFirstName('Alix');
        $address->setLastName('Example');
        $address->setStreet('1 Test Street');
        $address->setPostcode('78701');
        $address->setCity('Austin');
        $address->setCountryCode($country);
        $address->setProvinceCode($province);
        $address->setPhoneNumber('+15125550100');

        $customer = new Customer();
        $customer->setEmail('buyer@example.com');

        $method = new ShippingMethod();
        $method->setCurrentLocale('en_US');
        $method->setFallbackLocale('en_US');
        $method->setName('Express delivery');

        $shipment = new Shipment();
        $shipment->setMethod($method);
        $shipment->setState(ShipmentInterface::STATE_READY);

        $order = new Order();
        (new \ReflectionProperty($order, 'id'))->setValue($order, 7);
        $order->setNumber('000000007');
        $order->setTokenValue('token7');
        $order->setState(Order::STATE_NEW);
        $order->setCheckoutCompletedAt(new \DateTime('2026-12-25T10:00:00+00:00'));
        $order->setPaymentState(OrderPaymentStates::STATE_PAID);
        $order->setShippingState(OrderShippingStates::STATE_READY);
        $order->setCustomer($customer);
        $order->setShippingAddress($address);
        $order->addShipment($shipment);
        $order->setCurrencyCode('EUR');
        $delivery = new Adjustment();
        $delivery->setType(AdjustmentInterface::SHIPPING_ADJUSTMENT);
        $delivery->setAmount(1290);
        $shipment->addAdjustment($delivery);

        foreach ($weights as $weight) {
            $variant = new ProductVariant();
            $variant->setWeight($weight);
            $variant->setCode('SOAP');
            $item = new OrderItem();
            $item->setVariant($variant);
            $item->setProductName('Soap');
            $item->setVariantName('Lavender');
            $item->setUnitPrice(650);
            $order->addItem($item);
            $shipment->addUnit(new OrderItemUnit($item));
        }

        return $order;
    }
}
