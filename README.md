# Shiplico for Sylius

[![CI](https://github.com/Shiplico/shiplico-sylius/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-sylius/actions/workflows/ci.yml)

This plugin connects a Sylius shop to [Shiplico](https://github.com/Shiplico). It covers the two parts of a delivery:

- **At the checkout**: your buyers see the carriers of the shop, with the price for their address and the weight of their cart.
- **After the payment**: Shiplico gets the order, checks the address and makes the label. The tracking number arrives in the order. The buyer can choose a pickup point on a map.

## Requirements

- Sylius 2.3 or later
- PHP 8.3 or later
- A Shiplico plan that includes the API: Pro, Business or Scale

## Installation

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the plugin.
2. Open **API keys** and create a key.
3. Install the plugin in your Sylius project:

    ```bash
    composer require shiplico/shiplico-sylius
    ```

4. Check that `config/bundles.php` has the plugin:

    ```php
    return [
        // ...
        Shiplico\SyliusPlugin\ShiplicoSyliusPlugin::class => ['all' => true],
    ];
    ```

5. Import the routes in `config/routes/shiplico_sylius.yaml`:

    ```yaml
    shiplico_sylius:
        resource: "@ShiplicoSyliusPlugin/config/routes.yaml"
    ```

6. Create the table that keeps the pickup points, and copy the files of the map:

    ```bash
    bin/console doctrine:migrations:migrate
    bin/console assets:install
    ```

7. Put the key in `.env.local`:

    ```dotenv
    SHIPLICO_KEY=
    ```

8. To receive the tracking numbers, open **Webhooks** in Shiplico and add the address `https://<your shop>/shiplico/webhook` with the events **label.created** and **delivery_modes.updated**. Copy the secret into `SHIPLICO_WEBHOOK_SECRET`.

## Configuration

| Variable | Content |
|---|---|
| `SHIPLICO_KEY` | Required. The API key of the shop |
| `SHIPLICO_WEBHOOK_SECRET` | The secret of the webhook address. Without it, the plugin refuses every message |
| `SHIPLICO_WEIGHT_UNIT` | `kg`, `g`, `lb` or `oz`. Sylius has no unit of weight. The checkout needs this variable to give a price. Without it, the orders use the unit of the settings of Shiplico |

## Checkout

You choose the carriers, the countries and the prices under **Delivery modes** in Shiplico. In the admin of Sylius, create a shipping method for each mode:

1. Open **Shipping methods** and create a method. Choose its zone and its channels.
2. Choose the calculator **Price of Shiplico**, then the delivery mode.
3. Type the delay in days or in the description. The buyer sees them with the price.

- The checkout hides the method when the mode does not go to the country of the buyer, when the cart is too heavy, or when the currency is not the one of the channel.
- The price includes the taxes. Give no tax category to the method, or a tax rate that is included in the price.
- The amount that gives a free delivery is the total of the articles after their discounts.
- A variant without a weight counts for 0.
- The shop keeps a copy of the modes in `cache.app` for one day, so the checkout does not wait for Shiplico. The event `delivery_modes.updated` refreshes the copy at once.

You can give another name to the method. The plugin sends the name of the mode to Shiplico, which finds the service of your contract with it.

## How it works

1. An order is paid. The plugin puts it in the `main` queue of Sylius, so the checkout never waits for Shiplico.
2. The worker of your shop sends the order: `bin/console messenger:consume main`. If Shiplico does not answer, the plugin tries again every 30 minutes.
3. Shiplico shows what is missing in the order, such as a phone number. You correct the order in the admin, and the plugin sends it again.
4. You create the label in Shiplico. The plugin writes the tracking number, ships the order and sends the shipment email of Sylius to the buyer.

A product that needs no delivery is not sent. If a variant has no weight, the order goes without a weight: the plugin never invents a weight. The number of a specimen label never arrives in the shop. If an order leaves in several parcels, only the first number goes to Sylius.

For a parcel that needs a customs declaration, the plugin also sends the products and their prices without the taxes. You type the customs code and the country of origin once for each product in Shiplico.

## Pickup points

The buyer chooses the point after the order, in a list and on a map. The block appears in the page that thanks the buyer and in the page of the order. To use it:

1. In Shiplico, select a carrier with pickup points under **Carriers**: Mondial Relay, Chronopost or GLS.
2. In Shiplico, create a delivery mode with this service, then create its shipping method in Sylius. With another calculator, create a delivery rule in Shiplico that links the name of the method to the service.

The block appears only for the orders whose rule goes to a pickup point. The buyer can search with another postal code, and can change the point until you create the label or put the order in a batch.

If your project changed the templates of these pages, add the block where you want it: `{% include '@ShiplicoSyliusPlugin/pickup_point.html.twig' with {hookable_metadata: {context: {order: order}}} %}`.

The map comes from [OpenStreetMap](https://www.openstreetmap.org/copyright) and needs no key. OpenStreetMap receives the IP address of the buyer, so name it in the privacy policy of the shop. OpenStreetMap can block a shop with a lot of visits: such a shop chooses another provider with two global variables of Twig:

```yaml
twig:
    globals:
        shiplico_map_tiles: 'https://maps.example.com/{z}/{x}/{y}.png'
        shiplico_map_attribution: '&copy; My provider'
```

If your project already saves a pickup point, the block does not appear. Give the point to the plugin with a listener:

```php
use Shiplico\SyliusPlugin\Event\OrderDescribed;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class PickupPointListener
{
    public function __invoke(OrderDescribed $event): void
    {
        $event->data['pickupPoint'] = $event->order->getShippingAddress()->getPickupPoint();
        $event->data['pickupNetwork'] = 'mondial_relay';
    }
}
```

`pickupPoint` is the complete number, with its letters and leading zeros. `pickupNetwork` is `colissimo`, `mondial_relay`, `gls`, `dpd` or `chronopost`. The listener can change every field of the order. The page "API" of the Shiplico documentation lists the fields.

The map uses [Leaflet](https://leafletjs.com), under the BSD 2-Clause license.

## Development

The tests need a MySQL or MariaDB database. Give its address in `tests/TestApplication/.env.test.local`:

```bash
composer install
APP_ENV=test vendor/bin/console doctrine:database:create
APP_ENV=test vendor/bin/console doctrine:schema:create
vendor/bin/phpunit
vendor/bin/phpstan analyse
vendor/bin/ecs check
```

### Release

The commits follow [Conventional Commits](https://www.conventionalcommits.org/). To publish a version, merge `main` into `stable`:

```bash
git switch stable
git merge main
git push
```

GitHub runs the tests, then chooses the number from the commits: `fix` changes `0.0.1`, `feat` changes `0.1.0`, and `feat!` changes `1.0.0`. It writes the changelog and creates the release. Packagist reads the new version from its tag.

## License

This plugin is released under the [MIT license](LICENSE).
