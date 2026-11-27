'use strict';

const { get, post, del } = require('../lib/api');

// A REST hook trigger on one plugin event: subscribe when the Zap turns on,
// unsubscribe when it turns off, samples from the shop's latest records.
module.exports = ({ key, event, noun, label, description, sample, inputFields = [], filters = () => ({}) }) => ({
  key,
  noun,
  display: { label, description },
  operation: {
    type: 'hook',
    inputFields,
    performSubscribe: async (z, bundle) =>
      post(z, bundle, 'webhooks', { event, url: bundle.targetUrl, filters: filters(bundle) }),
    performUnsubscribe: async (z, bundle) => del(z, bundle, `webhooks/${bundle.subscribeData.id}`),
    perform: async (z, bundle) => {
      const body = bundle.cleanedRequest || {};
      return body.data ? [body.data] : [];
    },
    performList: async (z, bundle) => get(z, bundle, `samples/${event}`),
    sample,
  },
});
