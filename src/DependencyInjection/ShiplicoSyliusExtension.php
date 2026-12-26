<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\DependencyInjection;

use Shiplico\SyliusPlugin\Message\SendOrder;
use Shiplico\SyliusPlugin\Message\ShipOrder;
use Shiplico\SyliusPlugin\Webhook\ShiplicoRequestParser;
use Sylius\Bundle\CoreBundle\DependencyInjection\PrependDoctrineMigrationsTrait;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class ShiplicoSyliusExtension extends Extension implements PrependExtensionInterface
{
    use PrependDoctrineMigrationsTrait;

    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../../config'));

        $loader->load('services.php');
    }

    public function prepend(ContainerBuilder $container): void
    {
        $this->prependDoctrineMigrations($container);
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

        $hook = ['shiplico_pickup_point' => ['template' => '@ShiplicoSyliusPlugin/pickup_point.html.twig', 'priority' => 50]];
        $container->prependExtensionConfig('sylius_twig_hooks', [
            'hooks' => [
                'sylius_shop.order.thank_you.content' => $hook,
                'sylius_shop.order.show.content' => $hook,
                'sylius_shop.account.order.show.content.main' => $hook,
            ],
        ]);
    }

    protected function getMigrationsNamespace(): string
    {
        return 'Shiplico\SyliusPlugin\Migrations';
    }

    protected function getMigrationsDirectory(): string
    {
        return '@ShiplicoSyliusPlugin/src/Migrations';
    }

    /**
     * @return list<string>
     */
    protected function getNamespacesOfMigrationsExecutedBefore(): array
    {
        return ['Sylius\Bundle\CoreBundle\Migrations'];
    }
}
