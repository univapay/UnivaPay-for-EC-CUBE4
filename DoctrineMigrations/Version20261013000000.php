<?php

namespace Plugin\UnivaPay\DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Columns added after 1.5.0. EC-CUBE's own schema update can't add them on an admin-upload update because that
 * request still has the 1.5.0 entity classes loaded. Fresh installs already have them, hence the hasColumn checks.
 */
final class Version20261013000000 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $config = $schema->getTable('plg_univa_pay_config');
        if (!$config->hasColumn('webhook_auth')) {
            $config->addColumn('webhook_auth', 'string', ['length' => 36, 'notnull' => false]);
        }
        if (!$config->hasColumn('customer_url')) {
            $config->addColumn('customer_url', 'string', ['length' => 1024, 'notnull' => false]);
        }

        $order = $schema->getTable('dtb_order');
        if (!$order->hasColumn('univa_pay_parent_subscription_id')) {
            $order->addColumn('univa_pay_parent_subscription_id', 'string', ['length' => 64, 'notnull' => false]);
        }
        if (!$order->hasColumn('univa_pay_subscription_period')) {
            $order->addColumn('univa_pay_subscription_period', 'integer', ['notnull' => false]);
        }
        if (!$order->hasColumn('univa_pay_next_charge_date')) {
            $order->addColumn('univa_pay_next_charge_date', 'date', ['notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $config = $schema->getTable('plg_univa_pay_config');
        $config->dropColumn('webhook_auth');
        $config->dropColumn('customer_url');

        $order = $schema->getTable('dtb_order');
        $order->dropColumn('univa_pay_parent_subscription_id');
        $order->dropColumn('univa_pay_subscription_period');
        $order->dropColumn('univa_pay_next_charge_date');
    }
}
