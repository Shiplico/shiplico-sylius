<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Psr\Http\Client\ClientInterface;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\EventListener\OrderListener;
use Shiplico\SyliusPlugin\MessageHandler\SendOrderHandler;
use Shiplico\SyliusPlugin\Order\OrderDescriber;

return static function (ContainerConfigurator $container): void {
    $container->parameters()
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

    $services->set(OrderDescriber::class)
        ->arg('$weightUnit', env('SHIPLICO_WEIGHT_UNIT'))
    ;

    $services->set(SendOrderHandler::class)
        ->arg('$orders', service('sylius.repository.order'))
    ;

    $services->set(OrderListener::class);
};
