<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Delivery;

use Psr\Log\LoggerInterface;
use Shiplico\DeliveryMode;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Shipping\Calculator\CalculatorInterface;
use Sylius\Component\Shipping\Calculator\UndefinedShippingMethodException;
use Sylius\Component\Shipping\Checker\Eligibility\ShippingMethodEligibilityCheckerInterface;
use Sylius\Component\Shipping\Model\ShipmentInterface as BaseShipmentInterface;
use Sylius\Component\Shipping\Model\ShippingMethodInterface;
use Sylius\Component\Shipping\Model\ShippingSubjectInterface;

/**
 * Gives the price of a delivery mode of Shiplico, and hides the shipping method when its mode does not fit the cart.
 */
final readonly class DeliveryModeCalculator implements CalculatorInterface, ShippingMethodEligibilityCheckerInterface
{
    public const string TYPE = 'shiplico';

    public function __construct(
        private DeliveryModes $modes,
        private LoggerInterface $logger,
        private string $weightUnit = '',
    ) {
    }

    public function calculate(BaseShipmentInterface $subject, array $configuration): int
    {
        // Sylius ignores this exception in a cart, and asks for another method before the payment.
        return $this->price($subject, $configuration) ?? throw new UndefinedShippingMethodException('This delivery mode does not fit the cart.');
    }

    public function getType(): string
    {
        return self::TYPE;
    }

    public function isEligible(ShippingSubjectInterface $shippingSubject, ShippingMethodInterface $shippingMethod): bool
    {
        return self::TYPE !== $shippingMethod->getCalculator() || null !== $this->price($shippingSubject, $shippingMethod->getConfiguration());
    }

    /**
     * Gives the delivery mode that the merchant linked to a shipping method.
     *
     * @throws ExceptionInterface
     */
    public function modeOf(ShippingMethodInterface $method): ?DeliveryMode
    {
        return self::TYPE === $method->getCalculator() ? $this->find($method->getConfiguration()) : null;
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function price(ShippingSubjectInterface $shipment, array $configuration): ?int
    {
        $order = $shipment instanceof ShipmentInterface ? $shipment->getOrder() : null;
        $address = $order?->getShippingAddress();
        $grams = OrderDescriber::GRAMS[$this->weightUnit] ?? null;
        if (null === $address?->getCountryCode() || null === $grams) {
            return null;
        }

        try {
            $mode = $this->find($configuration);
        } catch (ExceptionInterface $exception) {
            $this->logger->error('Shiplico does not give the delivery modes.', ['exception' => $exception]);

            return null;
        }
        if (null === $mode || $mode->currency !== $order->getCurrencyCode()) {
            return null;
        }

        return $mode->priceFor($address->getCountryCode(), round($shipment->getShippingWeight() * $grams, 3), $order->getItemsTotal(), $address->getPostcode());
    }

    /**
     * @param array<string, mixed> $configuration
     *
     * @throws ExceptionInterface
     */
    private function find(array $configuration): ?DeliveryMode
    {
        foreach ($this->modes->all() as $mode) {
            if ($mode->id === ($configuration['mode'] ?? null)) {
                return $mode;
            }
        }

        return null;
    }
}
