# HikaShop Automation REST API

The REST API that the HikaShop for Zapier, HikaShop for Make and HikaShop for n8n plugins add to a
HikaShop shop (Joomla or WordPress). Each plugin answers under its own base URL and with its own API
key, so the three can be installed on the same site. Everything below is the same for the three;
`zapier` stands for the package name (`zapier`, `make` or `n8n`).

## Base URL

The plugin settings show it (Joomla: System > Plugins > System - HikaShop for Zapier; WordPress:
Settings > HikaShop for Zapier). It depends on the CMS and on its URL settings:

| Site | Base URL |
|---|---|
| Joomla, URL rewriting on | `https://example.com/hikashop-zapier/v1` |
| Joomla, URL rewriting off | `https://example.com/index.php/hikashop-zapier/v1` |
| WordPress, pretty permalinks | `https://example.com/wp-json/hikashop-zapier/v1` |
| WordPress, plain permalinks | `https://example.com/?rest_route=/hikashop-zapier/v1` |

With plain permalinks, a route is appended to the `rest_route` value (`?rest_route=/hikashop-zapier/v1/orders`)
and the query parameters follow with `&`.

## Authentication

Every request carries the API key of the plugin settings, in either header:

```
X-Api-Key: hka_...
Authorization: Bearer hka_...
```

A missing or wrong key answers 401. The key is 44 characters (`hka_` and 40 hexadecimal digits);
a new one is made in the settings (Joomla: empty the field and save; WordPress: tick "Make a new key
on save"), which stops the old one at once.

## Requests and answers

- Request bodies are JSON (`Content-Type: application/json`); form-encoded bodies are accepted too.
- Answers are JSON, UTF-8. Dates are ISO 8601 in UTC (`2026-11-27T10:15:00Z`), `null` when not set.
  Amounts are numbers rounded to 2 decimals, currencies are ISO 4217 codes.
- Listings are arrays, newest first, paged with `limit` (1 to 100, default 25) and `offset` (default 0).
- An error answers its HTTP status and `{"error": {"code": "...", "message": "..."}}`. Codes:
  `unauthorized` (401), `not_found` (404), `invalid_request` (400), `invalid_email`, `invalid_price`,
  `invalid_status`, `invalid_value` (400), `code_taken`, `has_variants`, `unlimited_stock` (409),
  `save_failed` (500). On WordPress, a request the REST API itself refuses answers WordPress's own
  shape, `{"code": "...", "message": "..."}`.

## Endpoints

| Method | Route | What it does |
|---|---|---|
| GET | `/me` | The connection test: site name and URL, CMS, HikaShop version and edition, plugin version, main currency, the events. |
| GET | `/events` | The webhook events, with their descriptions. |
| GET | `/webhooks` | The subscriptions. |
| POST | `/webhooks` | Subscribe a URL to an event. |
| GET | `/webhooks/{id}` | One subscription. |
| DELETE | `/webhooks/{id}` | Unsubscribe (also `POST /webhooks/{id}/delete`). |
| GET | `/samples/{event}` | Up to 3 recent records in the exact shape of the event's `data` (`limit` up to 10). |
| GET | `/orders` | Orders. Filters: `status` (comma-separated), `number`, `email`, `search` (number or email). |
| GET | `/orders/{id}` | One order. |
| POST | `/orders/{id}/status` | Change the status of an order. |
| GET | `/order-statuses` | The order statuses of the shop. |
| GET | `/customers` | Customers. Filters: `email`, `search` (email or name). |
| GET | `/customers/{id}` | One customer. |
| POST | `/customers` | Find a customer by email or create one, and fill in their address. |
| GET | `/products` | Products and variants. Filters: `code`, `search` (name or code), `category_id`, `low_stock=1`. |
| GET | `/products/{id}` | One product. |
| POST | `/products` | Create a product. |
| POST | `/products/stock` | Set, add to or subtract from the stock of a product or variant. |
| POST | `/products/price` | Change the base price of a product. |
| GET | `/categories` | The product categories. |
| GET | `/coupons` | Coupons. Filter: `code`. |
| POST | `/coupons` | Create a coupon. |

### POST /webhooks

```json
{"event": "order.status_changed", "url": "https://hooks.example.com/abc", "filters": {"status": "shipped"}}
```

`url` may also be sent as `target_url`, and the status filter as `status`. Answers 201 with the
subscription and its signing `secret` (only shown here):

```json
{"id": 12, "event": "order.status_changed", "url": "https://hooks.example.com/abc", "filters": {"status": "shipped"},
 "active": true, "created_at": "2026-11-27T10:15:00Z", "last_call": null, "last_status": 0, "failures": 0,
 "secret": "..."}
```

The URL must be public HTTPS or HTTP; private and local addresses are refused unless "Allow local
webhook URLs" is on in the settings.

### POST /orders/{id}/status

```json
{"status": "shipped", "notify": true, "comment": "Sent with tracking 1Z999"}
```

`status` is one of `/order-statuses`. `notify` sends the customer the usual HikaShop status email
(default false). `comment` is added to the order history. Goes through HikaShop's order class, so
stock, invoice numbers and the other plugins react as to a change made in the backend. Answers the order.

### POST /customers

```json
{"email": "ada@example.com", "first_name": "Ada", "last_name": "Lovelace", "company": "",
 "street": "1 Main Street", "street2": "", "post_code": "75001", "city": "Paris",
 "state": "", "country": "FR", "phone": "", "vat_number": ""}
```

Only `email` is required. A field that is not sent leaves the current value alone. `country` and
`state` take an ISO code or a name. Answers the customer with `"created": true|false` (201 when created).

### POST /products

```json
{"name": "Linen shirt", "code": "SHIRT-LIN-M", "price": 49.9, "stock": 12, "description": "<p>...</p>",
 "published": true, "category_ids": [4, 7], "weight": 0.3}
```

Only `name` is required. Without `code`, one is made from the name; a code already in use answers 409.
Without `stock`, the stock is unlimited. `price` is in the main currency, without tax. Answers 201 with the product.

### POST /products/stock

```json
{"code": "SHIRT-LIN-M", "stock": 5, "mode": "add"}
```

The product by `product_id` or `code`. `mode` is `set` (default), `add` or `subtract`; `add` and
`subtract` never take the stock below 0, and `set` with -1 makes it unlimited. A product with variants answers 409 (update each variant by its own code); a product
with unlimited stock answers 409 for `add` and `subtract`. Answers the product.

### POST /products/price

```json
{"product_id": 42, "price": 39.9}
```

The base price (main currency, quantity 1, all customers), created when missing. Prices in other
currencies, for quantities or for user groups are kept. Answers the product.

### POST /coupons

```json
{"code": "WELCOME10", "kind": "percent", "value": 10, "starts_at": "2026-12-01", "ends_at": "2026-12-31",
 "quota": 1, "minimum_order": 30, "published": true}
```

`value` is required (more than 0, at most 100 for a percentage); `kind` is `percent` (default) or
`flat` (in the main currency). Without `code`, a 10-character code is made. Dates take ISO 8601 or
anything PHP's strtotime reads. `quota` is the number of uses, 0 for unlimited. Answers 201 with the coupon.

## Records

**Order**: `id`, `number`, `status`, `status_name`, `created_at`, `modified_at`, `currency`, `total`,
`subtotal` (products with tax), `discount`, `coupon_code`, `shipping`, `payment_fee`, `payment_method`,
`shipping_method`, `invoice_number`, `customer` (`id`, `email`, `name`), `billing_address`,
`shipping_address`, `items` (`product_id`, `code`, `name`, `quantity`, `unit_price`, `unit_tax`, `total`),
`item_count`, `admin_url`.

**Address**: `first_name`, `last_name`, `company`, `street`, `street2`, `post_code`, `city`, `state`,
`state_code`, `country`, `country_code`, `phone`, `vat_number`.

**Customer**: `id`, `email`, `first_name`, `last_name`, `name`, `registered` (has a site account),
`created_at`, `order_count`, `total_spent`, `address`, `admin_url`.

**Product**: `id`, `code`, `name`, `description` (plain text), `price` (main currency, without tax,
`null` when none), `currency`, `stock` (`null` when unlimited), `unlimited`, `published`, `parent_id`
(of a variant), `weight`, `categories` (names), `image_url`, `created_at`, `modified_at`, `admin_url`.

**Coupon**: `id`, `code`, `type`, `kind` (`percent` or `flat`), `value`, `currency` (flat only),
`starts_at`, `ends_at`, `quota`, `used`, `minimum_order`, `published`, `admin_url`.

## Webhooks

| Event | When | `data` |
|---|---|---|
| `order.created` | An order is placed, whatever its payment status. | Order |
| `order.paid` | An order reaches a paid status (HikaShop's "Invoice order statuses", confirmed and shipped by default), once. | Order |
| `order.status_changed` | The status of an order changes. Filter: `status`. | Order, plus `previous_status` |
| `customer.created` | A customer is created (registration, guest checkout, backend, API). | Customer |
| `product.created` | A product is created. | Product |
| `product.low_stock` | The stock falls to the threshold of the settings or below; once per crossing. | Product, plus `threshold` |
| `coupon.created` | A coupon is created. | Coupon |

A delivery is a POST of JSON:

```json
{"id": "7ada5bd87ce2ef11049375c13df070d6", "event": "order.paid", "created_at": "2026-11-27T10:15:00Z", "data": {...}}
```

with the headers

```
Content-Type: application/json
User-Agent: HikaShop Automation/<plugin version>
X-HikaShop-Event: order.paid
X-HikaShop-Delivery: <the id of the body, the same on each retry>
X-HikaShop-Webhook-Id: 12
X-HikaShop-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<body>" with the subscription's secret>
```

- Deliveries are sent at the end of the request that caused the event, after its page is sent.
- Any 2xx answer is a success. 410 deletes the subscription. Anything else, or no answer within 10
  seconds, is retried 5 times: after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours, by the
  site's cron (HikaShop's cron task on Joomla, WP-Cron on WordPress).
- After 20 failures in a row, the subscription is disabled (`"active": false`).
- The body is built when the event is first delivered and kept for the retries, so a retry sends the
  same data.

To check a signature: split the header on `,`, take `t` and `v1`, compute
`hex(hmac_sha256(secret, t + "." + raw_body))`, compare in constant time, and refuse a `t` older than
a few minutes.
