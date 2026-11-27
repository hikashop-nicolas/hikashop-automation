'use strict';

const hook = require('./hook');
const samples = require('../lib/samples');
const { get } = require('../lib/api');

const statusField = {
  key: 'status',
  label: 'New Status',
  dynamic: 'order_status_list.id.name',
  required: false,
  helpText: 'Only trigger when an order moves to this status. Leave empty for every change.',
};

const triggers = [
  hook({
    key: 'new_order',
    event: 'order.created',
    noun: 'Order',
    label: 'New Order',
    description: 'Triggers when a customer places an order, whatever its payment status.',
    sample: samples.order,
  }),
  hook({
    key: 'order_paid',
    event: 'order.paid',
    noun: 'Order',
    label: 'Order Paid',
    description: 'Triggers when an order reaches a status HikaShop counts as paid (confirmed or shipped by default).',
    sample: samples.order,
  }),
  hook({
    key: 'order_status_changed',
    event: 'order.status_changed',
    noun: 'Order',
    label: 'Order Status Changed',
    description: 'Triggers when the status of an order changes, optionally only to one status.',
    sample: { ...samples.order, previous_status: 'created' },
    inputFields: [statusField],
    filters: (bundle) => (bundle.inputData.status ? { status: bundle.inputData.status } : {}),
  }),
  hook({
    key: 'new_customer',
    event: 'customer.created',
    noun: 'Customer',
    label: 'New Customer',
    description: 'Triggers when a customer account is created (registration, guest checkout or backend).',
    sample: samples.customer,
  }),
  hook({
    key: 'new_product',
    event: 'product.created',
    noun: 'Product',
    label: 'New Product',
    description: 'Triggers when a product is created.',
    sample: samples.product,
  }),
  hook({
    key: 'product_low_stock',
    event: 'product.low_stock',
    noun: 'Product',
    label: 'Product Low Stock',
    description: 'Triggers when the stock of a product falls to the low-stock threshold of the plugin settings or below.',
    sample: { ...samples.product, threshold: 5 },
  }),
  hook({
    key: 'new_coupon',
    event: 'coupon.created',
    noun: 'Coupon',
    label: 'New Coupon',
    description: 'Triggers when a coupon is created.',
    sample: samples.coupon,
  }),
  {
    key: 'order_status_list',
    noun: 'Order Status',
    display: { label: 'Order Statuses', description: 'The order statuses of the shop, for dropdowns.', hidden: true },
    operation: {
      perform: async (z, bundle) => get(z, bundle, 'order-statuses'),
      sample: { id: 'confirmed', name: 'Confirmed' },
    },
  },
  {
    key: 'product_list',
    noun: 'Product',
    display: { label: 'Products', description: 'The newest products of the shop, for dropdowns.', hidden: true },
    operation: {
      perform: async (z, bundle) => {
        const rows = await get(z, bundle, 'products', { limit: 50, offset: 50 * (bundle.meta.page || 0) });
        return rows.map((p) => ({ ...p, name: p.code ? `${p.name} (${p.code})` : p.name }));
      },
      canPaginate: true,
      sample: samples.product,
    },
  },
  {
    key: 'order_list',
    noun: 'Order',
    display: { label: 'Orders', description: 'The newest orders of the shop, for dropdowns.', hidden: true },
    operation: {
      perform: async (z, bundle) => {
        const rows = await get(z, bundle, 'orders', { limit: 25, offset: 25 * (bundle.meta.page || 0) });
        return rows.map((o) => ({ ...o, label: `${o.number} - ${o.customer ? o.customer.email : ''} - ${o.total} ${o.currency}` }));
      },
      canPaginate: true,
      sample: { ...samples.order, label: 'B3J1 - ada@example.com - 54.9 EUR' },
    },
  },
  {
    key: 'category_list',
    noun: 'Category',
    display: { label: 'Product Categories', description: 'The product categories of the shop, for dropdowns.', hidden: true },
    operation: {
      perform: async (z, bundle) => get(z, bundle, 'categories'),
      sample: { id: 2, name: 'Kitchen', parent_id: 1 },
    },
  },
];

module.exports = Object.fromEntries(triggers.map((t) => [t.key, t]));
