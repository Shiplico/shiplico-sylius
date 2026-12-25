<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\MessageHandler;

use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendOrderHandler
{
    /**
     * @param OrderRepositoryInterface<OrderInterface> $orders
     */
    public function __construct(
        private OrderRepositoryInterface $orders,
        private OrderDescriber $describer,
        private ShiplicoClient $shiplico,
    ) {
    }

    public function __invoke(SendOrder $message): void
    {
        $order = $this->orders->find($message->orderId);
        if (!$order instanceof OrderInterface || !$this->describer->isWaiting($order)) {
            return;
        }

        $this->shiplico->orders->send((string) $order->getId(), $this->describer->describe($order));
    }
}
