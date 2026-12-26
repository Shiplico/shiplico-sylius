<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Order;

use Psr\EventDispatcher\EventDispatcherInterface;
use Shiplico\Exception\ExceptionInterface;
use Shiplico\SyliusPlugin\Delivery\DeliveryModeCalculator;
use Shiplico\SyliusPlugin\Event\OrderDescribed;
use Sylius\Component\Core\Model\AdjustmentInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Core\Model\OrderItemUnitInterface;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Shipping\Model\ShippingMethodInterface;

/**
 * Describes an order of Sylius in the format of the API of Shiplico.
 */
final readonly class OrderDescriber
{
    public const array GRAMS = ['kg' => 1000, 'g' => 1, 'lb' => 453.59237, 'oz' => 28.349523125];

    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private string $weightUnit = '',
        private ?DeliveryModeCalculator $deliveryModes = null,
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
            'deliveryMode' => $this->nameDelivery($shipment?->getMethod()),
            'weight' => $weight,
            'weightUnit' => null === $weight || '' === $this->weightUnit ? null : $this->weightUnit,
            'placedAt' => $order->getCheckoutCompletedAt()?->format(\DATE_ATOM),
            'recipient' => $this->describeRecipient($order),
            'articles' => null === $shipment ? null : $this->describeArticles($shipment),
            'currency' => $order->getCurrencyCode(),
            'shippingPrice' => max(0, $order->getAdjustmentsTotalRecursively(AdjustmentInterface::SHIPPING_ADJUSTMENT) + $order->getAdjustmentsTotalRecursively(AdjustmentInterface::ORDER_SHIPPING_PROMOTION_ADJUSTMENT)),
        ], static fn (mixed $value): bool => null !== $value));
        $this->dispatcher->dispatch($event);

        return $event->data;
    }

    /**
     * Gives the weight of the parcel in grams, or nothing when the unit is unknown.
     */
    public function grams(OrderInterface $order): ?int
    {
        $shipment = $this->waitingShipment($order);
        $weight = null === $shipment ? null : $this->weigh($shipment);

        return null === $weight || !isset(self::GRAMS[$this->weightUnit]) ? null : (int) ceil((float) $weight * self::GRAMS[$this->weightUnit]);
    }

    /**
     * The merchant can give another name to the shipping method of a delivery mode, but Shiplico only knows its own.
     */
    private function nameDelivery(?ShippingMethodInterface $method): string
    {
        try {
            $mode = null === $method ? null : $this->deliveryModes?->modeOf($method);
        } catch (ExceptionInterface) {
            $mode = null;
        }

        return $mode->name ?? (string) $method?->getName();
    }

    /**
     * Describes the articles for the customs declaration, with their price after the discounts and without the taxes.
     *
     * @return list<array<string, int|string>>
     */
    private function describeArticles(ShipmentInterface $shipment): array
    {
        $articles = [];
        foreach ($shipment->getUnits() as $unit) {
            \assert($unit instanceof OrderItemUnitInterface);
            $variant = $unit->getShippable();
            $item = $unit->getOrderItem();
            \assert($item instanceof OrderItemInterface);
            $weight = $variant?->getShippingWeight() ?? 0.0;
            $article = array_filter([
                'name' => mb_substr(trim($item->getProductName() . ' ' . $item->getVariantName()), 0, 255) ?: '?',
                'reference' => mb_substr((string) $item->getVariant()?->getCode(), 0, 190) ?: null,
                'weight' => $weight > 0 && isset(self::GRAMS[$this->weightUnit]) ? max(1, (int) round($weight * self::GRAMS[$this->weightUnit])) : null,
            ], static fn (int|string|null $value): bool => null !== $value) + ['unitPrice' => max(0, $unit->getTotal() - $unit->getTaxTotal())];

            // A discount can change the price of one unit only.
            $key = serialize($article);
            $articles[$key] ??= $article + ['quantity' => 0];
            ++$articles[$key]['quantity'];
        }

        return array_values($articles);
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
