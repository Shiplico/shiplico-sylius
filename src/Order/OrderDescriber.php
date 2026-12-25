<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Order;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shiplico\SyliusPlugin\Event\OrderDescribed;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\OrderPaymentStates;

/**
 * Describes an order of Sylius in the format of the API of Shiplico.
 */
final readonly class OrderDescriber
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private string $weightUnit = '',
    ) {
    }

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
        $weight = null === $shipment ? null : $this->weigh($shipment);

        $event = new OrderDescribed($order, array_filter([
            'reference' => (string) $order->getNumber(),
            'deliveryMode' => (string) $shipment?->getMethod()?->getName(),
            'weight' => $weight,
            'weightUnit' => null === $weight || '' === $this->weightUnit ? null : $this->weightUnit,
            'placedAt' => $order->getCheckoutCompletedAt()?->format(\DATE_ATOM),
            'recipient' => $this->describeRecipient($order),
        ], static fn (mixed $value): bool => null !== $value));
        $this->dispatcher->dispatch($event);

        return $event->data;
    }

    /**
     * Adds the weights of the variants. One unknown weight makes the total unknown, never too low.
     */
    private function weigh(ShipmentInterface $shipment): ?string
    {
        $total = 0.0;
        foreach ($shipment->getUnits() as $unit) {
            $weight = $unit->getShippable()?->getShippingWeight() ?? 0.0;
            if ($weight <= 0) {
                return null;
            }
            $total += $weight;
        }

        return $total > 0 ? rtrim(rtrim(number_format($total, 6, '.', ''), '0'), '.') : null;
    }

    /**
     * @return array<string, string>
     */
    private function describeRecipient(OrderInterface $order): array
    {
        $address = $order->getShippingAddress();
        $country = $address?->getCountryCode();
        // Sylius writes "US-NY".
        $state = \in_array($country, ['US', 'CA'], true) ? substr((string) $address->getProvinceCode(), 3) : null;

        return array_filter([
            'name' => $address?->getFullName(),
            'company' => $address?->getCompany(),
            'line1' => $address?->getStreet(),
            'postalCode' => $address?->getPostcode(),
            'city' => $address?->getCity(),
            'state' => $state,
            'country' => $country,
            'phone' => $address?->getPhoneNumber(),
            'email' => $order->getCustomer()?->getEmail(),
        ], static fn (?string $value): bool => null !== $value && '' !== trim($value));
    }
}
