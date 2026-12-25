<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\MessageHandler;

use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\ConflictException;
use Shiplico\Exception\RateLimitException;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

#[AsMessageHandler]
final readonly class SendOrderHandler
{
    /** 30 minutes, in milliseconds. */
    private const RETRY_DELAY = 1_800_000;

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
        } catch (ApiConnectionException | ApiErrorException $exception) {
            if ($exception instanceof ApiErrorException && $exception->status < 500 && !$exception instanceof RateLimitException) {
                // The same call cannot succeed later.
                throw new UnrecoverableMessageHandlingException($exception->getMessage(), previous: $exception);
            }

            throw new RecoverableMessageHandlingException($exception->getMessage(), previous: $exception, retryDelay: self::RETRY_DELAY);
        }
    }
}
