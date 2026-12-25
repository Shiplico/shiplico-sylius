<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\DependencyInjection;

use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Message\ShipOrder;
use Shiplico\SyliusPlugin\Webhook\ShiplicoRequestParser;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class ShiplicoSyliusExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../../config'));

        $loader->load('services.php');
    }

    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('framework', [
            'messenger' => [
                // The queue that Sylius uses, so the checkout never waits for Shiplico.
                'routing' => [
                    SendOrder::class => 'main',
                    ShipOrder::class => 'main',
                ],
            ],
            'webhook' => [
                'routing' => [
                    'shiplico' => [
                        'service' => ShiplicoRequestParser::class,
                        'secret' => '%env(SHIPLICO_WEBHOOK_SECRET)%',
                    ],
                ],
            ],
        ]);
    }
}
