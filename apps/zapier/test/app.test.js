'use strict';
/* Runs every operation against a real shop with the HikaShop for Zapier plugin:
 * API_URL and API_KEY in .env (a test shop: it writes products, a customer, a coupon
 * and changes an order status back and forth). */
const zapier = require('zapier-platform-core');
const App = require('../index');

const appTester = zapier.createAppTester(App);
zapier.tools.env.inject();

const authData = { api_url: process.env.API_URL, api_key: process.env.API_KEY };
const run = Date.now().toString().slice(-6);
const call = (op, inputData = {}, extra = {}) => appTester(op, { authData, inputData, meta: { page: 0 }, ...extra });

describe('authentication', () => {
  it('accepts the key and labels the connection', async () => {
    const me = await call(App.authentication.test);
    expect(me.site_name).toBeDefined();
    expect(me.events).toContain('order.paid');
  });
  it('refuses a wrong key', async () => {
    await expect(appTester(App.authentication.test, { authData: { ...authData, api_key: 'hka_wrong_key_0000000000000' } })).rejects.toThrow(/API key/);
  });
  it('refuses a URL that is not the plugin', async () => {
    await expect(appTester(App.authentication.test, { authData: { ...authData, api_url: 'https://example.com/' } })).rejects.toThrow(/hikashop-zapier\/v1/);
  });
});

describe('triggers', () => {
  const hooks = ['new_order', 'order_paid', 'order_status_changed', 'new_customer', 'new_product', 'product_low_stock', 'new_coupon'];
  it.each(hooks)('%s subscribes, lists samples and unsubscribes', async (key) => {
    const op = App.triggers[key].operation;
    const sub = await call(op.performSubscribe, key === 'order_status_changed' ? { status: 'shipped' } : {}, { targetUrl: 'https://hooks.zapier.com/hooks/standard/0/test' });
    expect(sub.id).toBeGreaterThan(0);
    if (key === 'order_status_changed') expect(sub.filters.status).toBe('shipped');
    const list = await call(op.performList);
    expect(Array.isArray(list)).toBe(true);
    const gone = await call(op.performUnsubscribe, {}, { subscribeData: sub });
    expect(gone.deleted).toBe(true);
  });
  it('perform returns the delivery data', async () => {
    const rows = await call(App.triggers.new_order.operation.perform, {}, { cleanedRequest: { id: 'x', event: 'order.created', data: { id: 5 } } });
    expect(rows).toEqual([{ id: 5 }]);
  });
  it.each(['order_status_list', 'category_list', 'product_list', 'order_list'])('%s dropdown', async (key) => {
    const rows = await call(App.triggers[key].operation.perform);
    expect(Array.isArray(rows)).toBe(true);
    expect(rows.length).toBeGreaterThan(0);
  });
});

const searches = require('../searches');

describe('creates and searches', () => {
  const code = `ZAP-${run}`;
  let product;
  it('create_product', async () => {
    product = await call(App.creates.create_product.operation.perform, { name: `Zapier test ${run}`, code, price: 9.5, stock: 8, published: true });
    expect(product.code).toBe(code);
    expect(product.price).toBe(9.5);
  });
  it('find_product', async () => {
    const rows = await call(searches.find_product.operation.perform, { code });
    expect(rows[0].id).toBe(product.id);
  });
  it('update_stock by code and by id', async () => {
    let p = await call(App.creates.update_stock.operation.perform, { code, stock: 3, mode: 'set' });
    expect(p.stock).toBe(3);
    p = await call(App.creates.update_stock.operation.perform, { product_id: String(product.id), stock: 2, mode: 'add' });
    expect(p.stock).toBe(5);
  });
  it('update_price', async () => {
    const p = await call(App.creates.update_price.operation.perform, { code, price: 11 });
    expect(p.price).toBe(11);
  });
  it('a missing product shows the shop message', async () => {
    await expect(call(App.creates.update_stock.operation.perform, { code: `NOPE-${run}`, stock: 1, mode: 'set' })).rejects.toThrow(/Product not found/);
  });
  const email = `zap${run}@example.com`;
  it('upsert_customer then find_customer', async () => {
    const c = await call(App.creates.upsert_customer.operation.perform, { email, first_name: 'Zap', last_name: 'Test', country: 'FR' });
    expect(c.created).toBe(true);
    const rows = await call(searches.find_customer.operation.perform, { email });
    expect(rows[0].id).toBe(c.id);
  });
  it('create_coupon then find_coupon', async () => {
    const cp = await call(App.creates.create_coupon.operation.perform, { code: `ZAP${run}`, kind: 'percent', value: 15, ends_at: '2027-01-31T00:00:00Z' });
    expect(cp.value).toBe(15);
    const rows = await call(searches.find_coupon.operation.perform, { code: `ZAP${run}` });
    expect(rows[0].id).toBe(cp.id);
  });
  it('change_order_status and find_order', async () => {
    const [order] = await call(App.triggers.order_list.operation.perform);
    const target = order.status === 'shipped' ? 'confirmed' : 'shipped';
    const after = await call(App.creates.change_order_status.operation.perform, { order_id: String(order.id), status: target, notify: false, comment: 'Zapier test' });
    expect(after.status).toBe(target);
    await call(App.creates.change_order_status.operation.perform, { order_id: String(order.id), status: order.status });
    const rows = await call(searches.find_order.operation.perform, { search: order.number });
    expect(rows[0].id).toBe(order.id);
  });
});
