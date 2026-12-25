<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\EventListener;

use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Workflow\Event\CompletedEvent;

final readonly class OrderListener
{
    /** Sylius saves the order after the transition, so the message waits for a few seconds. */
    private const DELAY = 10_000;

    public function __construct(
        private MessageBusInterface $bus,
        private OrderDescriber $describer,
    ) {
    }

    /**
     * @param CompletedEvent<OrderInterface> $event
     */
    #[AsEventListener('workflow.sylius_order_payment.completed.pay')]
    public function onPayment(CompletedEvent $event): void
    {
        $this->send($event->getSubject());
    }

    /**
     * The merchant corrected the address in the admin.
     */
    #[AsEventListener('sylius.order.post_update')]
    public function onUpdate(GenericEvent $event): void
    {
        $this->send($event->getSubject());
    }

    private function send(mixed $order): void
    {
        if ($order instanceof OrderInterface && $this->describer->isWaiting($order)) {
            $this->bus->dispatch(new SendOrder($order->getId()), [new DelayStamp(self::DELAY)]);
        }
    }
}
