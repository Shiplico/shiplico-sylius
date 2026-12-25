<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\MessageHandler;

use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\Exception\RateLimitException;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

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

        try {
            $this->shiplico->orders->send((string) $order->getId(), $this->describer->describe($order));
        } catch (ConflictException) {
            // The order is in a batch or has a label in Shiplico, so the change comes too late.
        } catch (RateLimitException $exception) {
            throw $exception;
        } catch (ApiErrorException $exception) {
            // The same call cannot succeed later.
            if ($exception->status < 500) {
                throw new UnrecoverableMessageHandlingException($exception->getMessage(), previous: $exception);
            }

            throw $exception;
        }
    }
}
