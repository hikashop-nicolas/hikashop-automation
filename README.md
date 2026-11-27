# HikaShop for Zapier, Make and n8n

Three free plugins, each for Joomla and WordPress, built from one source. Each
connects [HikaShop](https://www.hikashop.com) to one automation platform:

| Package | Joomla | WordPress | Platform app |
|---|---|---|---|
| HikaShop for Zapier | `plg_system_hikashopzapier.zip` | `hikashop-zapier.zip` | HikaShop on Zapier |
| HikaShop for Make | `plg_system_hikashopmake.zip` | `hikashop-make.zip` | HikaShop on Make |
| HikaShop for n8n | `plg_system_hikashopn8n.zip` | `hikashop-n8n.zip` | `n8n-nodes-hikashop` |

Works with every HikaShop edition (Starter, Essential, Business), Joomla 4 to 6 and
WordPress 6.5+, PHP 7.4+. Nothing changes in HikaShop itself.

**Getting the Zapier app:** the HikaShop app is in beta on Zapier and not listed in Zapier's app
directory yet. [Contact us](https://www.hikashop.com/contact) for the invitation link that adds it to
your Zapier account; the user guide is on
[hikashop.com](https://www.hikashop.com/support/documentation/724-hikashop-zapier).

## Layout

- `apps/zapier/`: the HikaShop app on Zapier (Platform CLI), see its README. The Make app goes in `apps/make/`.

- `core/`: platform-free code (routes, auth, webhooks, serializers). Never names Joomla or WordPress.
- `joomla/`, `wordpress/`: the adapters (request in, JSON out, settings, HikaShop event listeners).
- `build/build.php`: makes the six zips. The source says "automation" everywhere; each
  package gets its own namespace (`HikashopZapier\`...), route (`/hikashop-zapier/v1`),
  tables (`#__hikashop_zapier_*`), option and slug, so two packages on one site never clash.

## API

The full reference, with bodies, records and webhook signatures: [docs/API.md](docs/API.md).

Base URL: shown in the plugin settings (`https://<site>/hikashop-<platform>/v1`, or
`/index.php/...` on Joomla without URL rewriting, or `/wp-json/...` on WordPress).
Auth: `X-Api-Key: <key>` or `Authorization: Bearer <key>`, the key of the plugin settings.

| Method | Path | |
|---|---|---|
| GET | `me` | connection test, site name |
| GET | `events` | the 7 events |
| GET, POST | `webhooks` | list, subscribe `{event, url, filters?: {status}}` (answers the signing secret) |
| GET, DELETE | `webhooks/{id}` | one, unsubscribe (also `POST webhooks/{id}/delete`) |
| GET | `samples/{event}` | up to 3 recent records in the webhook's data shape |
| GET | `orders`, `orders/{id}` | `?status= &search= &number= &email= &limit &offset`, newest first |
| POST | `orders/{id}/status` | `{status, notify, comment}` |
| GET | `order-statuses` | |
| GET, POST | `customers` | `?email= &search=`; POST creates or updates by email |
| GET | `customers/{id}` | |
| GET, POST | `products` | `?code= &search= &category_id= &low_stock=1`; POST creates |
| GET | `products/{id}` | |
| POST | `products/stock` | `{product_id or code, stock, mode}` (mode: set, add or subtract) |
| POST | `products/price` | `{product_id or code, price}` (base price, main currency) |
| GET | `categories` | |
| GET, POST | `coupons` | `?code=`; POST creates (code generated when empty) |

Events: `order.created`, `order.paid`, `order.status_changed`, `customer.created`,
`product.created`, `product.low_stock`, `coupon.created`.

Deliveries: `POST` of `{id, event, created_at, data}`, where `data` is the record in
the same shape as `GET`. Headers `X-HikaShop-Event`, `X-HikaShop-Delivery` (unique id),
`X-HikaShop-Signature: t=<unix>,v1=<hex hmac-sha256(secret, t + "." + body)>`. Sent
after the page is done, retried 5 times (1 min to 12 h). A `410` answer deletes the
subscription. Private and local addresses are refused unless the settings allow them.

## Develop

```bash
php build/check-structure.php      # core/joomla/wordpress kept apart, every file parses
php build/build.php                # dist/*.zip
composer install && composer run-script wp-check     # Plugin Check's code rules
php build/jed-check.php /usr/local/var/www/joomla6_jedcheck dist/plg_system_hikashopzapier.zip
php -S 127.0.0.1:8099 tests/receiver.php &           # webhook receiver
php tests/smoke.php <api url> <key>                  # 54 checks over HTTP, on a test shop
```

Release: bump `VERSION` and the readme changelog, push a tag `v<VERSION>` to the forge.
