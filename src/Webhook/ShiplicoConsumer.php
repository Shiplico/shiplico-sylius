<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Webhook;

use Shiplico\SyliusPlugin\Delivery\DeliveryModes;
use Shiplico\SyliusPlugin\Message\ShipOrder;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RemoteEvent\Attribute\AsRemoteEventConsumer;
use Symfony\Component\RemoteEvent\Consumer\ConsumerInterface;
use Symfony\Component\RemoteEvent\RemoteEvent;

#[AsRemoteEventConsumer('shiplico')]
final readonly class ShiplicoConsumer implements ConsumerInterface
{
    public function __construct(
        private MessageBusInterface $bus,
        private DeliveryModes $deliveryModes,
    ) {
    }

    public function consume(RemoteEvent $event): void
    {
        if ('delivery_modes.updated' === $event->getName()) {
            $this->deliveryModes->refresh();

            return;
        }

        $parcel = $event->getPayload();
        // The number of a specimen does not exist at the carrier.
        if ('label.created' !== $event->getName() || $parcel['simulated'] || $parcel['isReturn'] || null === $parcel['trackingNumber']) {
            return;
        }

        $this->bus->dispatch(new ShipOrder($parcel['order']['id'], $parcel['order']['reference'], $parcel['trackingNumber']));
    }
}
