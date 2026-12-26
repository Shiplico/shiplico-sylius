<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Controller;

use Shiplico\Exception\ApiConnectionException;
use Shiplico\Exception\ApiErrorException;
use Shiplico\Exception\NotFoundException;
use Shiplico\PickupPoint;
use Shiplico\SyliusPlugin\Pickup\PickupPoints;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Answers to the map of the buyer. Only the buyer knows the token of the order.
 */
final readonly class PickupPointController
{
    /**
     * @param OrderRepositoryInterface<OrderInterface> $orders
     */
    public function __construct(
        private OrderRepositoryInterface $orders,
        private PickupPoints $points,
    ) {
    }

    public function find(Request $request, string $tokenValue): JsonResponse
    {
        $order = $this->order($tokenValue);
        if (!$this->points->canChange($order)) {
            return new JsonResponse(['status' => 'none']);
        }

        $postalCode = $this->postalCode($order, $request->query->getString('postalCode'));

        try {
            $points = $this->points->near($order, $postalCode);
        } catch (NotFoundException) {
            // The delivery mode does not go to a pickup point.
            return new JsonResponse(['status' => 'none']);
        } catch (ApiConnectionException | ApiErrorException $exception) {
            throw new HttpException(503, $exception->getMessage(), $exception);
        }

        return new JsonResponse([
            'status' => 'choice',
            'points' => array_map(static fn (PickupPoint $point): array => [
                'id' => $point->id,
                'name' => $point->name,
                'address' => PickupPoints::address($point),
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
            ], $points),
            'postalCode' => $postalCode,
            'chosen' => $this->points->choice($order)?->label,
        ]);
    }

    public function choose(Request $request, string $tokenValue): JsonResponse
    {
        $order = $this->order($tokenValue);
        if (!$this->points->canChange($order)) {
            throw new HttpException(409);
        }

        $body = $request->getPayload();

        try {
            $points = $this->points->near($order, $this->postalCode($order, $body->getString('postalCode')));
        } catch (ApiConnectionException | ApiErrorException $exception) {
            throw new HttpException(503, $exception->getMessage(), $exception);
        }

        // The browser of the buyer sends the number, so it must be one of the real points.
        $number = $body->getString('point');
        foreach ($points as $point) {
            if ($number !== $point->id) {
                continue;
            }
            if (!$this->points->choose($order, $point)) {
                throw new HttpException(409);
            }

            return new JsonResponse(['chosen' => $this->points->choice($order)?->label]);
        }

        throw new HttpException(422);
    }

    private function order(string $tokenValue): OrderInterface
    {
        $order = $this->orders->findOneByTokenValue($tokenValue);

        return $order instanceof OrderInterface && OrderInterface::STATE_CART !== $order->getState() ? $order : throw new NotFoundHttpException();
    }

    private function postalCode(OrderInterface $order, string $typed): string
    {
        return mb_substr(trim($typed), 0, 20) ?: (string) $order->getShippingAddress()?->getPostcode();
    }
}
