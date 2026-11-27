'use strict';

const address = {
  first_name: 'Ada',
  last_name: 'Lovelace',
  company: 'Analytical Engines Ltd',
  street: '12 Example Street',
  street2: '',
  post_code: '69001',
  city: 'Lyon',
  state: 'Rhône',
  state_code: '69',
  country: 'France',
  country_code: 'FR',
  phone: '+33 4 00 00 00 00',
  vat_number: '',
};

const order = {
  id: 1042,
  number: 'B3J1',
  status: 'confirmed',
  status_name: 'Confirmed',
  created_at: '2026-11-27T09:26:32Z',
  modified_at: '2026-11-27T09:30:50Z',
  currency: 'EUR',
  total: 54.9,
  subtotal: 49.9,
  discount: 0,
  coupon_code: '',
  shipping: 5,
  payment_fee: 0,
  payment_method: 'banktransfer',
  shipping_method: 'manual',
  invoice_number: 'INV-0042',
  customer: { id: 77, email: 'ada@example.com', name: 'Ada Lovelace' },
  billing_address: address,
  shipping_address: address,
  items: [
    { product_id: 12, code: 'MUG-BLUE', name: 'Blue mug', quantity: 2, unit_price: 20.79, unit_tax: 4.16, total: 49.9 },
  ],
  item_count: 1,
  admin_url: 'https://example.com/administrator/index.php?option=com_hikashop&ctrl=order&task=edit&cid[]=1042',
};

const customer = {
  id: 77,
  email: 'ada@example.com',
  first_name: 'Ada',
  last_name: 'Lovelace',
  name: 'Ada Lovelace',
  registered: true,
  created_at: '2026-11-20T14:02:11Z',
  order_count: 3,
  total_spent: 164.7,
  address,
  admin_url: 'https://example.com/administrator/index.php?option=com_hikashop&ctrl=user&task=edit&cid[]=77',
};

const product = {
  id: 12,
  code: 'MUG-BLUE',
  name: 'Blue mug',
  description: 'A 33 cl stoneware mug.',
  price: 20.79,
  currency: 'EUR',
  stock: 4,
  unlimited: false,
  published: true,
  parent_id: 0,
  weight: 0.4,
  categories: ['Kitchen'],
  image_url: 'https://example.com/images/com_hikashop/upload/mug-blue.jpg',
  created_at: '2026-10-02T08:15:00Z',
  modified_at: '2026-11-27T09:30:50Z',
  admin_url: 'https://example.com/administrator/index.php?option=com_hikashop&ctrl=product&task=edit&cid[]=12',
};

const coupon = {
  id: 9,
  code: 'WELCOME10',
  type: 'coupon',
  kind: 'percent',
  value: 10,
  currency: '',
  starts_at: null,
  ends_at: '2026-12-31T23:00:00Z',
  quota: 0,
  used: 0,
  minimum_order: 0,
  published: true,
  admin_url: 'https://example.com/administrator/index.php?option=com_hikashop&ctrl=discount&task=edit&cid[]=9',
};

module.exports = { order, customer, product, coupon };
