<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\MessageHandler;

use Shiplico\SyliusPlugin\Message\ShipOrder;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\CoreBundle\Mailer\ShipmentEmailManagerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Sylius\Component\Shipping\ShipmentTransitions;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Ships the order with its tracking number and tells the buyer, as the button of the admin does.
 */
#[AsMessageHandler]
final readonly class ShipOrderHandler
{
    /**
     * @param OrderRepositoryInterface<OrderInterface> $orders
     */
    public function __construct(
        private OrderRepositoryInterface $orders,
        private OrderDescriber $describer,
        private StateMachineInterface $stateMachine,
        private ShipmentEmailManagerInterface $emails,
    ) {
    }

    public function __invoke(ShipOrder $message): void
    {
        $order = $this->orders->find($message->orderId);
        // Another shop can use the same key, so the identifier alone does not prove that the order is here.
        if (!$order instanceof OrderInterface || $message->orderNumber !== $order->getNumber()) {
            return;
        }

        // A second message finds no waiting shipment.
        $shipment = $this->describer->waitingShipment($order);
        if (null === $shipment || !$this->stateMachine->can($shipment, ShipmentTransitions::GRAPH, ShipmentTransitions::TRANSITION_SHIP)) {
            return;
        }

        $shipment->setTracking($message->trackingNumber);
        $this->stateMachine->apply($shipment, ShipmentTransitions::GRAPH, ShipmentTransitions::TRANSITION_SHIP);
        $this->emails->sendConfirmationEmail($shipment);
    }
}
