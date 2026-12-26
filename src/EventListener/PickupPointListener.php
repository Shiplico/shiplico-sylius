<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Shiplico\SyliusPlugin\Entity\PickupChoice;
use Shiplico\SyliusPlugin\Event\OrderDescribed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Adds the point of the buyer before the listeners of the project, which can change it.
 */
#[AsEventListener(priority: 100)]
final readonly class PickupPointListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(OrderDescribed $event): void
    {
        $choice = $this->entityManager->find(PickupChoice::class, $event->order->getId());
        if (null !== $choice) {
            $event->data['pickupPoint'] = $choice->point;
            $event->data['pickupNetwork'] = $choice->network;
        }
    }
}
