'use strict';

const samples = require('../lib/samples');
const { post, compact } = require('../lib/api');

const productRef = [
  { key: 'code', label: 'Product Code (SKU)', required: false, helpText: 'The product code. Use it, or the Product ID.' },
  { key: 'product_id', label: 'Product', dynamic: 'product_list.id.name', required: false, helpText: 'Pick a product, or map its ID. Use it, or the Product Code.' },
];

const creates = [
  {
    key: 'create_product',
    noun: 'Product',
    display: { label: 'Create Product', description: 'Creates a product.' },
    operation: {
      inputFields: [
        { key: 'name', label: 'Name', required: true },
        { key: 'code', label: 'Product Code (SKU)', required: false, helpText: 'Must be unique. Made from the name when empty.' },
        { key: 'price', label: 'Price', type: 'number', required: false, helpText: 'Without tax, in the main currency of the shop.' },
        { key: 'stock', label: 'Stock', type: 'integer', required: false, helpText: 'Leave empty for unlimited stock.' },
        { key: 'description', label: 'Description', type: 'text', required: false, helpText: 'HTML is allowed.' },
        { key: 'category_ids', label: 'Categories', dynamic: 'category_list.id.name', list: true, required: false },
        { key: 'weight', label: 'Weight', type: 'number', required: false },
        { key: 'published', label: 'Published', type: 'boolean', default: 'yes', required: false },
      ],
      perform: async (z, bundle) => post(z, bundle, 'products', compact(bundle.inputData)),
      sample: samples.product,
    },
  },
  {
    key: 'update_stock',
    noun: 'Stock',
    display: { label: 'Update Product Stock', description: 'Sets, adds to or subtracts from the stock of a product or variant.' },
    operation: {
      inputFields: [
        ...productRef,
        { key: 'stock', label: 'Quantity', type: 'integer', required: true },
        {
          key: 'mode',
          label: 'Mode',
          choices: { set: 'Set the stock to this quantity', add: 'Add this quantity', subtract: 'Subtract this quantity' },
          default: 'set',
          required: true,
        },
      ],
      perform: async (z, bundle) => post(z, bundle, 'products/stock', compact(bundle.inputData)),
      sample: samples.product,
    },
  },
  {
    key: 'update_price',
    noun: 'Price',
    display: { label: 'Update Product Price', description: 'Changes the base price of a product (main currency, without tax). Other prices are kept.' },
    operation: {
      inputFields: [...productRef, { key: 'price', label: 'Price', type: 'number', required: true }],
      perform: async (z, bundle) => post(z, bundle, 'products/price', compact(bundle.inputData)),
      sample: samples.product,
    },
  },
  {
    key: 'change_order_status',
    noun: 'Order',
    display: { label: 'Change Order Status', description: 'Changes the status of an order, with or without the email to the customer.' },
    operation: {
      inputFields: [
        { key: 'order_id', label: 'Order', dynamic: 'order_list.id.label', required: true, helpText: 'Pick an order, or map the ID field of an order (not its number).' },
        { key: 'status', label: 'Status', dynamic: 'order_status_list.id.name', required: true },
        { key: 'notify', label: 'Email the Customer', type: 'boolean', default: 'no', required: false },
        { key: 'comment', label: 'Comment', type: 'text', required: false, helpText: 'Kept in the order history, and in the email when one is sent.' },
      ],
      perform: async (z, bundle) => {
        const { order_id, ...body } = bundle.inputData;
        return post(z, bundle, `orders/${parseInt(order_id, 10)}/status`, compact(body));
      },
      sample: samples.order,
    },
  },
  {
    key: 'upsert_customer',
    noun: 'Customer',
    display: { label: 'Create or Update Customer', description: 'Finds a customer by email, or creates one, and fills in their address.' },
    operation: {
      inputFields: [
        { key: 'email', label: 'Email', required: true },
        { key: 'first_name', label: 'First Name', required: false },
        { key: 'last_name', label: 'Last Name', required: false },
        { key: 'company', label: 'Company', required: false },
        { key: 'street', label: 'Street', required: false },
        { key: 'street2', label: 'Street (line 2)', required: false },
        { key: 'post_code', label: 'Post Code', required: false },
        { key: 'city', label: 'City', required: false },
        { key: 'state', label: 'State', required: false, helpText: 'Name or code. Needs the country.' },
        { key: 'country', label: 'Country', required: false, helpText: 'ISO code (FR, US...) or English name.' },
        { key: 'phone', label: 'Phone', required: false },
        { key: 'vat_number', label: 'VAT Number', required: false },
      ],
      perform: async (z, bundle) => post(z, bundle, 'customers', compact(bundle.inputData)),
      sample: { ...samples.customer, created: true },
    },
  },
  {
    key: 'create_coupon',
    noun: 'Coupon',
    display: { label: 'Create Coupon', description: 'Creates a coupon code, for example to send a discount to a new subscriber.' },
    operation: {
      inputFields: [
        { key: 'code', label: 'Code', required: false, helpText: 'Leave empty to get a random code.' },
        { key: 'kind', label: 'Type', choices: { percent: 'Percentage', flat: 'Fixed amount' }, default: 'percent', required: true },
        { key: 'value', label: 'Value', type: 'number', required: true, helpText: 'A percentage (10 for 10 %) or an amount in the main currency.' },
        { key: 'ends_at', label: 'Valid Until', type: 'datetime', required: false },
        { key: 'starts_at', label: 'Valid From', type: 'datetime', required: false },
        { key: 'quota', label: 'Number of Uses', type: 'integer', required: false, helpText: 'Leave empty for unlimited.' },
        { key: 'minimum_order', label: 'Minimum Order Amount', type: 'number', required: false },
      ],
      perform: async (z, bundle) => post(z, bundle, 'coupons', compact(bundle.inputData)),
      sample: samples.coupon,
    },
  },
];

module.exports = Object.fromEntries(creates.map((c) => [c.key, c]));
