<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Psr\Http\Client\ClientInterface;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Controller\PickupPointController;
use Shiplico\SyliusPlugin\Delivery\DeliveryModeCalculator;
use Shiplico\SyliusPlugin\Delivery\DeliveryModes;
use Shiplico\SyliusPlugin\EventListener\OrderListener;
use Shiplico\SyliusPlugin\EventListener\PickupPointListener;
use Shiplico\SyliusPlugin\Form\DeliveryModeConfigurationType;
use Shiplico\SyliusPlugin\MessageHandler\SendOrderHandler;
use Shiplico\SyliusPlugin\MessageHandler\ShipOrderHandler;
use Shiplico\SyliusPlugin\Order\OrderDescriber;
use Shiplico\SyliusPlugin\Pickup\PickupPoints;
use Shiplico\SyliusPlugin\Webhook\ShiplicoConsumer;
use Shiplico\SyliusPlugin\Webhook\ShiplicoRequestParser;

return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('env(SHIPLICO_WEBHOOK_SECRET)', '')
        ->set('env(SHIPLICO_WEIGHT_UNIT)', '')
    ;

    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->set(ShiplicoClient::class)
        ->arg('$apiKey', env('SHIPLICO_KEY'))
        ->arg('$httpClient', service(ClientInterface::class)->nullOnInvalid())
    ;

    $services->set(DeliveryModes::class);
    $services->set(DeliveryModeConfigurationType::class);
    $services->set(DeliveryModeCalculator::class)
        ->arg('$weightUnit', env('SHIPLICO_WEIGHT_UNIT'))
        ->tag('sylius.shipping_calculator', [
            'calculator' => DeliveryModeCalculator::TYPE,
            'form_type' => DeliveryModeConfigurationType::class,
            'label' => 'shiplico_sylius.delivery_mode.calculator',
        ])
        ->tag('sylius.shipping_method_eligibility_checker')
    ;

    $services->set(OrderDescriber::class)
        ->arg('$weightUnit', env('SHIPLICO_WEIGHT_UNIT'))
    ;

    $services->set(SendOrderHandler::class)
        ->arg('$orders', service('sylius.repository.order'))
    ;

    $services->set(ShipOrderHandler::class)
        ->arg('$orders', service('sylius.repository.order'))
        ->arg('$stateMachine', service('sylius_abstraction.state_machine'))
        ->arg('$emails', service('sylius.mailer.shipment_email_manager'))
    ;

    $services->set(PickupPoints::class);
    $services->set(PickupPointController::class)
        ->arg('$orders', service('sylius.repository.order'))
        ->public()
    ;

    $services->set(OrderListener::class);
    $services->set(PickupPointListener::class);
    $services->set(ShiplicoRequestParser::class);
    $services->set(ShiplicoConsumer::class);
};
