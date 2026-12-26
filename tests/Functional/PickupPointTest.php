<?php

declare(strict_types=1);

namespace Tests\Shiplico\SyliusPlugin\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Shiplico\SyliusPlugin\Entity\PickupChoice;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Sylius\Component\Core\Model\Order;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Tests\Shiplico\SyliusPlugin\OrderFactory;
use Tests\Shiplico\SyliusPlugin\TestApplication\ShiplicoAnswers;
use Twig\Environment;

final class PickupPointTest extends WebTestCase
{
    private const URL = '/shiplico/orders/token7/pickup-points';

    private KernelBrowser $client;

    private Order $order;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->createQueryBuilder()->delete(PickupChoice::class, 'choice')->getQuery()->execute();

        $this->order = OrderFactory::create();
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('findOneByTokenValue')->willReturnCallback(fn (string $token): ?Order => 'token7' === $token ? $this->order : null);
        self::getContainer()->set('sylius.repository.order', $orders);
    }

    public function testTheBuyerSeesThePointsOfTheDeliveryMode(): void
    {
        $answer = $this->ask('GET', self::URL);

        self::assertSame(['choice', '78701', null], [$answer['status'], $answer['postalCode'], $answer['chosen']]);
        self::assertSame('8 Test Street, 78701 Austin', $answer['points'][0]['address']);
        parse_str((string) parse_url($this->answers()->calls[0]['url'], \PHP_URL_QUERY), $query);
        self::assertSame(['deliveryMode' => 'Express delivery', 'country' => 'US', 'postalCode' => '78701', 'city' => 'Austin', 'weight' => '1600'], $query);
    }

    public function testASearchElsewhereForgetsTheCityOfTheOrder(): void
    {
        self::assertSame('10001', $this->ask('GET', self::URL . '?postalCode=10001')['postalCode']);
        self::assertStringNotContainsString('city=', $this->answers()->calls[0]['url']);
    }

    public function testAHomeDeliveryShowsNothing(): void
    {
        $this->answers()->pointsStatus = 404;

        self::assertSame(['status' => 'none'], $this->ask('GET', self::URL));
    }

    public function testAShippedOrderShowsNothing(): void
    {
        $this->order->getShipments()->first()->setState(ShipmentInterface::STATE_SHIPPED);

        self::assertSame(['status' => 'none'], $this->ask('GET', self::URL));
        self::assertSame([], $this->answers()->calls);
    }

    public function testNobodyReadsTheOrderWithoutItsToken(): void
    {
        $this->ask('GET', '/shiplico/orders/7/pickup-points', status: 404);
    }

    public function testTheChoiceGoesToShiplico(): void
    {
        self::assertSame(['chosen' => 'Corner Shop, 8 Test Street, 78701 Austin'], $this->ask('POST', self::URL, ['point' => '066974']));

        $call = $this->answers()->calls[1];
        self::assertSame(['PUT', '066974', 'mondial_relay'], [$call['method'], $call['body']['pickupPoint'], $call['body']['pickupNetwork']]);
        self::assertNotNull($this->ask('GET', self::URL)['chosen']);
    }

    public function testAnUnpaidOrderKeepsTheChoiceForLater(): void
    {
        $this->order->setPaymentState(OrderPaymentStates::STATE_AWAITING_PAYMENT);
        $this->ask('POST', self::URL, ['point' => '066974']);

        self::assertCount(1, $this->answers()->calls);
        self::assertSame('066974', self::getContainer()->get(OrderDescriber::class)->describe($this->order)['pickupPoint'] ?? null);
    }

    public function testAnUnknownPointIsRefused(): void
    {
        $this->ask('POST', self::URL, ['point' => '000001'], 422);

        self::assertNull($this->ask('GET', self::URL)['chosen']);
    }

    public function testThePointDoesNotChangeAfterTheLabel(): void
    {
        $this->ask('POST', self::URL, ['point' => '066974']);
        $this->answers()->status = 409;
        $this->ask('POST', self::URL, ['point' => '066974'], 409);

        self::assertNotNull($this->ask('GET', self::URL)['chosen']);
    }

    public function testTheChoiceStaysWhenShiplicoDoesNotAnswer(): void
    {
        $this->answers()->status = 503;
        $this->ask('POST', self::URL, ['point' => '066974']);

        self::assertCount(1, self::getContainer()->get('messenger.transport.main')->getSent());
    }

    public function testThePagesOfTheOrderHaveTheMap(): void
    {
        $page = self::getContainer()->get(Environment::class)->render('@ShiplicoSyliusPlugin/pickup_point.html.twig', [
            'hookable_metadata' => ['context' => ['order' => $this->order]],
        ]);

        self::assertStringContainsString('data-shiplico-pickup-point="' . self::URL . '"', $page);
        self::assertStringContainsString('Your pickup point', $page);
        self::assertFileExists(__DIR__ . '/../../public/pickup-point.js');
    }

    /**
     * @param array<string, string>|null $body
     *
     * @return array<string, mixed>
     */
    private function ask(string $method, string $url, ?array $body = null, int $status = 200): array
    {
        $this->client->request($method, $url, server: ['CONTENT_TYPE' => 'application/json'], content: null === $body ? null : json_encode($body, \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame($status);

        return 200 === $status ? json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR) : [];
    }

    private function answers(): ShiplicoAnswers
    {
        return self::getContainer()->get(ShiplicoAnswers::class);
    }
}
