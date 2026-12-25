<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Order;

use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\OrderPaymentStates;

/**
 * Describes an order of Sylius in the format of the API of Shiplico.
 */
final readonly class OrderDescriber
{
    /**
     * Tells whether the order is paid and waits for its parcel.
     */
    public function isWaiting(OrderInterface $order): bool
    {
        return OrderPaymentStates::STATE_PAID === $order->getPaymentState() && null !== $this->waitingShipment($order);
    }

    public function waitingShipment(OrderInterface $order): ?ShipmentInterface
    {
        foreach ($order->getShipments() as $shipment) {
            if (ShipmentInterface::STATE_READY === $shipment->getState()) {
                return $shipment;
            }
        }

        return null;
    }

    /**
     * @return array{reference: string, ...}
     */
    public function describe(OrderInterface $order): array
    {
        $shipment = $this->waitingShipment($order);

        return array_filter([
            'reference' => (string) $order->getNumber(),
            'deliveryMode' => (string) $shipment?->getMethod()?->getName(),
            'placedAt' => $order->getCheckoutCompletedAt()?->format(\DATE_ATOM),
        ], static fn (mixed $value): bool => null !== $value);
    }
}
