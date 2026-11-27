'use strict';

const authentication = require('./authentication');
const { addApiKey, handleErrors } = require('./lib/middleware');
const triggers = require('./triggers');
const creates = require('./creates');
const searches = require('./searches');

module.exports = {
  version: require('./package.json').version,
  platformVersion: require('zapier-platform-core').version,
  flags: { cleanInputData: false },
  authentication,
  beforeRequest: [addApiKey],
  afterResponse: [handleErrors],
  triggers,
  creates,
  searches,
  searchOrCreates: {
    find_customer: {
      key: 'find_customer',
      display: { label: 'Find or Create Customer', description: 'Finds a customer by email, or creates one.' },
      search: 'find_customer',
      create: 'upsert_customer',
    },
    find_product: {
      key: 'find_product',
      display: { label: 'Find or Create Product', description: 'Finds a product by its code, or creates it.' },
      search: 'find_product',
      create: 'create_product',
    },
  },
};
