<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The pickup point that the buyer chose for an order.
 */
#[ORM\Entity]
#[ORM\Table(name: 'shiplico_pickup_choice')]
class PickupChoice
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::INTEGER)]
        #[ORM\GeneratedValue(strategy: 'NONE')]
        public readonly int $orderId,
        #[ORM\Column(type: Types::STRING, length: 20)]
        public string $point,
        #[ORM\Column(type: Types::STRING, length: 20)]
        public string $network,
        /** The name and the address of the point. */
        #[ORM\Column(type: Types::TEXT)]
        public string $label,
    ) {
    }
}
