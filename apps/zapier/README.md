# HikaShop on Zapier

The Zapier integration "HikaShop" (Platform CLI, `zapier-platform-core` 19). It talks to
the free **HikaShop for Zapier** plugin (Joomla and WordPress), built from the
same repository (`core/`, `joomla/`, `wordpress/` at its root).

- **Connection:** API URL + API key, both copied from the plugin settings. The test calls `GET me`, and the connection label is the site name.
- **Triggers** (REST hooks, instant): New Order, Order Paid, Order Status Changed (optional status), New Customer, New Product, Product Low Stock, New Coupon. Hidden dropdown triggers: order statuses, categories, products, orders.
- **Actions:** Create Product, Update Product Stock, Update Product Price, Change Order Status, Create or Update Customer, Create Coupon.
- **Searches:** Find Order, Find Product, Find Customer, Find Coupon. Find or Create is available for customers and products.

## Develop

```bash
cd apps/zapier
npm install -g zapier-platform-cli     # the command is zapier-platform
npm install
zapier-platform validate
# .env: API_URL and API_KEY of a TEST shop with the plugin (the tests write to it)
npm test
zapier-platform push                   # uploads the version in package.json, private
```

`.zapierapprc` links this folder to the integration on Zapier, so it is committed. The deploy
key lives in `~/.zapierrc` of whoever runs `zapier-platform login`, never here.
