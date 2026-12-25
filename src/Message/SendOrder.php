<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Message;

/**
 * Asks to send an order to Shiplico. Sending the same order twice only updates it.
 */
final readonly class SendOrder
{
    public function __construct(
        public int|string $orderId,
    ) {
    }
}
