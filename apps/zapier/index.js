'use strict';

const authentication = require('./authentication');
const { addApiKey, handleErrors } = require('./lib/middleware');
const triggers = require('./triggers');
const creates = require('./creates');

module.exports = {
  version: require('./package.json').version,
  platformVersion: require('zapier-platform-core').version,
  flags: { cleanInputData: false },
  authentication,
  beforeRequest: [addApiKey],
  afterResponse: [handleErrors],
  triggers,
  creates,
  // searches/ is kept for a later version: Zapier lists a search only once it has live Zaps.
};
