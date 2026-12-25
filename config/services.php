<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Psr\Http\Client\ClientInterface;
use Shiplico\ShiplicoClient;
use Shiplico\SyliusPlugin\Order\OrderDescriber;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->set(ShiplicoClient::class)
        ->arg('$apiKey', env('SHIPLICO_KEY'))
        ->arg('$httpClient', service(ClientInterface::class)->nullOnInvalid())
    ;

    $services->set(OrderDescriber::class);
};
