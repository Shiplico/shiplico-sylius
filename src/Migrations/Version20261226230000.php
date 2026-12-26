<?php

declare(strict_types=1);

namespace Shiplico\SyliusPlugin\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keeps the pickup point that the buyer chooses.';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('shiplico_pickup_choice');
        $table->addColumn('order_id', Types::INTEGER);
        $table->addColumn('point', Types::STRING, ['length' => 20]);
        $table->addColumn('network', Types::STRING, ['length' => 20]);
        $table->addColumn('label', Types::TEXT);
        $table->setPrimaryKey(['order_id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('shiplico_pickup_choice');
    }
}
