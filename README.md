# Shiplico for Sylius

[![CI](https://github.com/Shiplico/shiplico-sylius/actions/workflows/ci.yml/badge.svg)](https://github.com/Shiplico/shiplico-sylius/actions/workflows/ci.yml)

This Sylius plugin sends the paid orders of your shop to [Shiplico](https://github.com/Shiplico) and writes the tracking numbers in them.

## Requirements

- Sylius 2.3 or later
- PHP 8.3 or later
- A Shiplico plan that includes the API: Pro, Business or Scale

## Installation

1. In Shiplico, click **Add a shop** and choose the source **CSV file**. This source receives the orders of the plugin.
2. Open **API keys** and create a key.
3. Install the plugin in your Sylius project:

    ```bash
    composer config repositories.shiplico-php vcs https://github.com/Shiplico/shiplico-php
    composer config repositories.shiplico-sylius vcs https://github.com/Shiplico/shiplico-sylius
    composer require shiplico/shiplico-sylius
    ```

4. Check that `config/bundles.php` has the plugin:

    ```php
    return [
        // ...
        Shiplico\SyliusPlugin\ShiplicoSyliusPlugin::class => ['all' => true],
    ];
    ```

5. Import the route in `config/routes/shiplico_sylius.yaml`:

    ```yaml
    shiplico_sylius:
        resource: "@ShiplicoSyliusPlugin/config/routes.yaml"
    ```

6. Put the key in `.env.local`:

    ```dotenv
    SHIPLICO_KEY=
    ```

7. To receive the tracking numbers, open **Webhooks** in Shiplico and add the address `https://<your shop>/shiplico/webhook` with the event **label.created**. Copy the secret into `SHIPLICO_WEBHOOK_SECRET`.

## Configuration

| Variable | Content |
|---|---|
| `SHIPLICO_KEY` | Required. The API key of the shop |
| `SHIPLICO_WEBHOOK_SECRET` | The secret of the webhook address. Without it, the plugin refuses every message |
| `SHIPLICO_WEIGHT_UNIT` | `kg`, `g`, `lb` or `oz`. Sylius has no unit of weight. Without this variable, Shiplico uses the unit of its settings |
