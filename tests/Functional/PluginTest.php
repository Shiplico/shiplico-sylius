<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Message\ShipOrder;
use Shiplico\SyliusPlugin\MessageHandler\SendOrderHandler;
use Shiplico\SyliusPlugin\MessageHandler\ShipOrderHandler;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Bundle\CoreBundle\Mailer\ShipmentEmailManagerInterface;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Core\OrderPaymentTransitions;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Tests\Shiplico\SyliusPlugin\OrderFactory;
use Tests\Shiplico\SyliusPlugin\TestApplication\ShiplicoAnswers;

final class PluginTest extends WebTestCase
{
    private const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    private const NUMBER = '1Z999AA10123456784';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
    }

    public function testAPaidOrderGoesToTheQueue(): void
    {
        $order = OrderFactory::create();
        $order->setPaymentState(OrderPaymentStates::STATE_AWAITING_PAYMENT);
        self::getContainer()->get(StateMachineInterface::class)->apply($order, OrderPaymentTransitions::GRAPH, OrderPaymentTransitions::TRANSITION_PAY);

        self::assertEquals([new SendOrder(7)], $this->queued());
        self::assertSame([], $this->answers()->calls);
    }

    public function testAnOrderThatTheMerchantCorrectsGoesToTheQueue(): void
    {
        self::getContainer()->get('event_dispatcher')->dispatch(new GenericEvent(OrderFactory::create()), 'sylius.order.post_update');

        self::assertEquals([new SendOrder(7)], $this->queued());
    }

    public function testSendsTheOrder(): void
    {
        $this->save(OrderFactory::create());
        $this->handle(new SendOrder(7));

        self::assertSame('PUT', $this->answers()->calls[0]['method']);
        self::assertSame(ShiplicoClient::API_URL . '/orders/7', $this->answers()->calls[0]['url']);
        self::assertSame('1.6', $this->answers()->calls[0]['body']['weight']);
    }

    public function testAcceptsThatTheOrderAlreadyHasALabel(): void
    {
        $this->save(OrderFactory::create());
        $this->answers()->status = 409;
        $this->handle(new SendOrder(7));

        self::assertCount(1, $this->answers()->calls);
    }

    public function testDoesNotTryAgainWhenShiplicoRefusesTheOrder(): void
    {
        $this->save(OrderFactory::create());
        $this->answers()->status = 422;

        $this->expectException(UnrecoverableMessageHandlingException::class);
        $this->handle(new SendOrder(7));
    }

    public function testTriesAgainLaterWhenShiplicoDoesNotAnswer(): void
    {
        $this->save(OrderFactory::create());
        $this->answers()->status = 503;

        try {
            $this->handle(new SendOrder(7));
            self::fail('The handler hides the failure.');
        } catch (RecoverableMessageHandlingException $exception) {
            self::assertSame(1_800_000, $exception->getRetryDelay());
        }
    }

    public function testShipsTheOrderOnce(): void
    {
        $this->save($order = OrderFactory::create());
        $emails = $this->createMock(ShipmentEmailManagerInterface::class);
        $emails->expects(self::once())->method('sendConfirmationEmail');
        self::getContainer()->set('sylius.mailer.shipment_email_manager', $emails);

        self::assertSame(202, $this->receive('label.created'));
        self::assertEquals([$message = new ShipOrder('7', '000000007', self::NUMBER)], $this->queued());
        $this->handle($message);
        $this->handle($message);

        $shipment = $order->getShipments()->first();
        self::assertSame(ShipmentInterface::STATE_SHIPPED, $shipment->getState());
        self::assertSame(self::NUMBER, $shipment->getTracking());
    }

    public function testDoesNotShipTheOrderOfAnotherShop(): void
    {
        $this->save($order = OrderFactory::create());
        $this->handle(new ShipOrder('7', 'OTHER-7', self::NUMBER));

        self::assertSame(ShipmentInterface::STATE_READY, $order->getShipments()->first()->getState());
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('otherMessages')]
    public function testIgnoresTheOtherMessages(string $type, array $changes): void
    {
        self::assertSame(202, $this->receive($type, $changes));
        self::assertSame([], $this->queued());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function otherMessages(): iterable
    {
        yield 'specimen' => ['label.created', ['simulated' => true]];
        yield 'return' => ['return.created', ['isReturn' => true]];
        yield 'test' => ['ping', []];
    }

    public function testRefusesAWrongSignature(): void
    {
        self::assertSame(401, $this->receive('label.created', secret: 'whsec_d3Jvbmc='));
        self::assertSame([], $this->queued());
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function receive(string $type, array $changes = [], string $secret = self::SECRET): int
    {
        $body = json_encode(['type' => $type, 'timestamp' => date(\DATE_ATOM), 'data' => $changes + [
            'order' => ['id' => '7', 'reference' => '000000007'],
            'trackingNumber' => self::NUMBER,
            'isReturn' => false,
            'simulated' => false,
        ]], \JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = base64_encode(hash_hmac('sha256', "msg_1.$timestamp.$body", base64_decode(substr($secret, 6), true), true));
        $this->client->request('POST', '/shiplico/webhook', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => 'msg_1',
            'HTTP_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => "v1,$signature",
        ], content: $body);

        return $this->client->getResponse()->getStatusCode();
    }

    private function save(Order $order): void
    {
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('find')->willReturn($order);
        self::getContainer()->set('sylius.repository.order', $orders);
    }

    private function handle(object $message): void
    {
        self::getContainer()->get($message instanceof SendOrder ? SendOrderHandler::class : ShipOrderHandler::class)($message);
    }

    private function answers(): ShiplicoAnswers
    {
        return self::getContainer()->get(ShiplicoAnswers::class);
    }

    /**
     * @return list<object>
     */
    private function queued(): array
    {
        return array_values(array_map(static fn ($envelope) => $envelope->getMessage(), self::getContainer()->get('messenger.transport.main')->getSent()));
    }
}
