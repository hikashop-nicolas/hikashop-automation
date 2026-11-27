'use strict';

const samples = require('../lib/samples');
const { get } = require('../lib/api');

const searches = [
  {
    key: 'find_order',
    noun: 'Order',
    display: { label: 'Find Order', description: 'Finds an order by its number or the email of its customer (the newest first).' },
    operation: {
      inputFields: [{ key: 'search', label: 'Order Number or Customer Email', required: true }],
      perform: async (z, bundle) => get(z, bundle, 'orders', { search: bundle.inputData.search, limit: 1 }),
      sample: samples.order,
    },
  },
  {
    key: 'find_product',
    noun: 'Product',
    display: { label: 'Find Product', description: 'Finds a product or variant by its code (SKU).' },
    operation: {
      inputFields: [{ key: 'code', label: 'Product Code (SKU)', required: true }],
      perform: async (z, bundle) => get(z, bundle, 'products', { code: bundle.inputData.code, limit: 1 }),
      sample: samples.product,
    },
  },
  {
    key: 'find_customer',
    noun: 'Customer',
    display: { label: 'Find Customer', description: 'Finds a customer by email.' },
    operation: {
      inputFields: [{ key: 'email', label: 'Email', required: true }],
      perform: async (z, bundle) => get(z, bundle, 'customers', { email: bundle.inputData.email, limit: 1 }),
      sample: samples.customer,
    },
  },
  {
    key: 'find_coupon',
    noun: 'Coupon',
    display: { label: 'Find Coupon', description: 'Finds a coupon by its code.' },
    operation: {
      inputFields: [{ key: 'code', label: 'Code', required: true }],
      perform: async (z, bundle) => get(z, bundle, 'coupons', { code: bundle.inputData.code, limit: 1 }),
      sample: samples.coupon,
    },
  },
];

module.exports = Object.fromEntries(searches.map((s) => [s.key, s]));
