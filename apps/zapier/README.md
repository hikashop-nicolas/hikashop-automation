# HikaShop on Zapier

The Zapier integration "HikaShop" (Platform CLI, `zapier-platform-core` 19). It talks to
the free **HikaShop for Zapier** plugin (Joomla and WordPress), built from the
same repository (`core/`, `joomla/`, `wordpress/` at its root).

- **Connection:** API URL + API key, both copied from the plugin settings. The test calls `GET me`, and the connection label is the site name.
- **Triggers** (REST hooks, instant): New Order, Order Paid, Order Status Changed (optional status), New Customer, New Product, Product Low Stock, New Coupon. Hidden dropdown triggers: order statuses, categories, products, orders.
- **Actions:** Create Product, Update Product Stock, Update Product Price, Change Order Status, Create or Update Customer, Create Coupon.
- **Searches** (`searches/`, tested but not registered in 1.0): Find Order, Find Product, Find Customer, Find Coupon, with Find or Create for customers and products. Zapier only accepts a search once it has live Zaps, which need a three-step Zap (a paid Zapier plan); register them again in `index.js` once users run such Zaps.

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
