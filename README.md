<p align="center">
  <img alt="Synqt" src="assets/images/synqt-logo.svg#gh-light-mode-only" width="180">
  <img alt="Synqt" src="assets/images/synqt%20logo%20-%20white.svg#gh-dark-mode-only" width="180">
</p>

<h1 align="center">Synqt Payments for Magento</h1>

Magento 2 payment method that takes payments through the SYNQT Payment Web App.

## What it does

At checkout the payer chooses **Pay with SYNQT** and places the order. Magento saves the order as *Pending Payment* and redirects the payer to the SYNQT Payment Web App, where they pay with any method enabled on your SYNQT merchant account. Card and bank details are entered on SYNQT's pages only and never pass through Magento.

When the payment finishes, SYNQT sends a status callback to the store and redirects the payer back. In both cases the module reads the payment status from the SYNQT API (`GET /payins/{idPayin}`) and never trusts the request itself. Then:

| SYNQT status | Magento result |
|---|---|
| `SUCCESS` | Invoice created, order moves to *Processing*, confirmation email sent |
| `FAILED` or `REFUSED` | Order cancelled, cart restored so the payer can try again |
| `PROCESSING` | Order stays *Pending Payment* until the callback arrives |
| Payer returns without paying | Order cancelled, cart restored |

If SYNQT reports a different amount from the order total, the order goes to *Payment Review* instead of *Processing*.

API requests are authenticated with short-lived tokens from `POST /auth-tokens`, signed with your RSA private key. The token given to the Web App only allows that one payment, for the exact order amount and currency.

## Requirements

- Magento Open Source or Adobe Commerce 2.4.x (built and tested on 2.4.9)
- PHP 8.2 to 8.5 with the `openssl` and `curl` extensions
- A SYNQT merchant account (sandbox or live) and its Merchant ID
- A store reachable over public HTTPS, so SYNQT can deliver callbacks

## Installation

### With Composer (recommended)

The module is on [Packagist](https://packagist.org/packages/synqt/magento-gateway). From the Magento root:

```sh
composer require synqt/magento-gateway
```

### From a release zip

Each [GitHub release](https://github.com/Synqt-pay/magento-synqt-gateway/releases) has two zips of the same module:

- `synqt-magento-gateway-<version>-app-code.zip`: unzip it in the Magento root. The files land in `app/code/Synqt/Payment/`.
- `synqt-magento-gateway-<version>.zip`: the Composer package layout, for an artifact repository. Put it in a folder such as `packages/`, add `"repositories": [{"type": "artifact", "url": "packages/"}]` to your project's `composer.json`, then run `composer require synqt/magento-gateway`.

### Enable the module

Whichever way you installed it, run this from the Magento root:

```sh
bin/magento module:enable Synqt_Payment
bin/magento setup:upgrade
bin/magento setup:di:compile            # production mode only
bin/magento setup:static-content:deploy # production mode only
bin/magento cache:flush
```

## Configuration

### 1. Create a signing key

SYNQT validates auth token requests against your public key. Generate a key pair:

```sh
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out synqt-private.pem
openssl pkey -in synqt-private.pem -pubout -out synqt-public.pem
```

Register `synqt-public.pem` with SYNQT for your merchant account. Keep `synqt-private.pem` out of version control.

### 2. Configure the payment method

Go to **Stores > Configuration > Sales > Payment Methods > SYNQT**:

| Field | What to enter |
|---|---|
| Enabled | *Yes* once the settings below are filled in |
| Title | Name shown at checkout (default *Pay with SYNQT*) |
| API URL | Sandbox: `https://api.sandbox.synqt.io/`. Live: `https://api.synqt.io/` |
| Payment Web App URL | Sandbox: `https://payment.sandbox.synqt.io/`. Live: get this URL from SYNQT |
| Merchant ID | Your SYNQT Merchant ID |
| Private Key (PEM) | Paste the full contents of `synqt-private.pem`, including the `BEGIN` and `END` lines. Pasting it on one line is fine. Stored encrypted |
| Merchant Secret Key | Leave empty. SYNQT has deprecated it and it is only used when no private key is set |
| Order ID Prefix | Optional. Give each store or environment that shares one SYNQT merchant account its own prefix (for example `staging_`), or their order numbers will clash |
| Allowed Currencies | The method only shows for these currencies (default ZAR, NGN, KES, GHS, NAD) |
| Applicable Countries, Min/Max Order Total | Standard Magento restrictions on when the method is shown |
| Debug Logging | Logs API traffic to `var/log/payment.log` with tokens and secrets masked. Turn it off in production |
| Sort Order | Position in the checkout payment list |

Settings can be set per website, so each website can use its own SYNQT merchant account.

### 3. Callbacks

You do not need to register a callback URL. The module sends `https://<your-store>/synqt/checkout/callback` with each payment. Make sure that path is reachable from the internet and not blocked by a firewall, basic auth or a maintenance page. SYNQT retries a failed callback 4 times, 2 minutes apart.

### 4. Abandoned payments

If a payer abandons the payment and never returns, the order stays *Pending Payment* until Magento's cron cancels it. You can set how long that takes under **Stores > Configuration > Sales > Sales > Orders Cron Settings > Pending Payment Order Lifetime**. Make sure Magento cron is running.

## Going live

1. Test a full payment on sandbox: success, failure and an abandoned payment.
2. Change **API URL** and **Payment Web App URL** to the live values and enter your live Merchant ID and key.
3. Turn **Debug Logging** off.

## Known limitations

- **Refunds are offline only.** The SYNQT payin API has no refund endpoint, so issue refunds through SYNQT and create an offline credit memo in Magento.
- **Single-currency stores.** Magento checks the paid amount against the base currency. If the order currency differs from the store's base currency, SYNQT orders go to *Payment Review* and need manual approval.
- **No admin orders.** The method is not offered when creating orders in the Magento admin.

## Tests

```sh
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/Synqt/Payment/Test/Unit
```
