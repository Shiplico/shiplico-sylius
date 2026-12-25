<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Message;

/**
 * Asks to ship an order whose label was created in Shiplico.
 */
final readonly class ShipOrder
{
    public function __construct(
        public string $orderId,
        public string $orderNumber,
        public string $trackingNumber,
    ) {
    }
}
