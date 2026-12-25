<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Event;

use Sylius\Component\Core\Model\OrderInterface;

/**
 * Lets the project change an order before it goes to Shiplico, for example to add a pickup point.
 */
final class OrderDescribed
{
    /**
     * @param array{reference: string, ...} $data the order in the format of the API
     */
    public function __construct(
        public readonly OrderInterface $order,
        public array $data,
    ) {
    }
}
