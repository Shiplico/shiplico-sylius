<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Pickup;

use Doctrine\ORM\EntityManagerInterface;
use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\PickupPoint;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Entity\PickupChoice;
use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Finds the points near a buyer and saves the choice.
 */
final readonly class PickupPoints
{
    /** What the API accepts, in grams. */
    private const MAX_WEIGHT = 999_999;

    public function __construct(
        private ShiplicoClient $shiplico,
        private OrderDescriber $describer,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * Tells whether the parcel can still go to another point.
     */
    public function canChange(OrderInterface $order): bool
    {
        if (null === $this->describer->waitingShipment($order)) {
            return false;
        }

        // The project can have its own points.
        return null !== $this->choice($order) || !isset($this->describer->describe($order)['pickupPoint']);
    }

    public function choice(OrderInterface $order): ?PickupChoice
    {
        return $this->entityManager->find(PickupChoice::class, $order->getId());
    }

    /**
     * @return list<PickupPoint>
     *
     * @throws ApiConnectionException|ApiErrorException
     */
    public function near(OrderInterface $order, string $postalCode): array
    {
        $data = $this->describer->describe($order);
        $recipient = $data['recipient'] ?? [];
        if ('' === $postalCode || !isset($recipient['country']) || '' === ($data['deliveryMode'] ?? '')) {
            return [];
        }

        $weight = $this->describer->grams($order);

        return $this->shiplico->pickupPoints->list(array_filter([
            'deliveryMode' => $data['deliveryMode'],
            'country' => $recipient['country'],
            'postalCode' => $postalCode,
            // The city belongs to the postal code of the order only.
            'city' => $postalCode === ($recipient['postalCode'] ?? null) ? $recipient['city'] ?? null : null,
            'weight' => null === $weight ? null : min(self::MAX_WEIGHT, $weight),
        ], static fn (int|string|null $value): bool => null !== $value));
    }

    /**
     * Saves the point, then sends it to Shiplico if the order is paid.
     *
     * @return bool false when the parcel is already in a batch or has a label
     */
    public function choose(OrderInterface $order, PickupPoint $point): bool
    {
        $choice = $this->choice($order);
        $previous = null === $choice ? null : clone $choice;
        if (null === $choice) {
            $choice = new PickupChoice($order->getId(), '', '', '');
            $this->entityManager->persist($choice);
        }
        $choice->point = $point->id;
        $choice->network = $point->network;
        $choice->label = $point->name . ', ' . self::address($point);
        $this->entityManager->flush();

        // An order without a payment leaves later, with its point.
        if (!$this->describer->isWaiting($order)) {
            return true;
        }

        try {
            $this->shiplico->orders->send((string) $order->getId(), $this->describer->describe($order));
        } catch (ConflictException) {
            // The parcel goes to the previous point.
            if (null === $previous) {
                $this->entityManager->remove($choice);
            } else {
                [$choice->point, $choice->network, $choice->label] = [$previous->point, $previous->network, $previous->label];
            }
            $this->entityManager->flush();

            return false;
        } catch (ApiConnectionException | ApiErrorException) {
            $this->bus->dispatch(new SendOrder($order->getId()));
        }

        return true;
    }

    public static function address(PickupPoint $point): string
    {
        return \sprintf('%s, %s %s', $point->address, $point->postalCode, $point->city);
    }
}
