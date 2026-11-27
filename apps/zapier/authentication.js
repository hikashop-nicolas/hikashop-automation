'use strict';

const { url } = require('./lib/api');

const test = async (z, bundle) => {
  const apiUrl = String(bundle.authData.api_url || '').trim();
  if (!/^https?:\/\/[^\s/?#]+[^\s]*hikashop-zapier\/v1\/?$/i.test(apiUrl)) {
    throw new z.errors.Error('This is not the API URL of the HikaShop for Zapier plugin. Copy it from the plugin settings: it ends with hikashop-zapier/v1.', 'InvalidUrl', 400);
  }
  const response = await z.request({ url: url(bundle, 'me') });
  if (!response.data || typeof response.data.site_name === 'undefined') {
    throw new z.errors.Error('This URL does not answer like the HikaShop for Zapier plugin.', 'InvalidUrl', 400);
  }
  return response.data;
};

module.exports = {
  type: 'custom',
  fields: [
    {
      key: 'api_url',
      label: 'API URL',
      required: true,
      type: 'string',
      helpText:
        'In your HikaShop site, install the free [HikaShop for Zapier](https://www.hikashop.com) plugin, then copy the **API URL** shown in its settings (Joomla: System > Plugins > System - HikaShop for Zapier; WordPress: Settings > HikaShop for Zapier). It looks like `https://example.com/hikashop-zapier/v1`.',
    },
    {
      key: 'api_key',
      label: 'API Key',
      required: true,
      type: 'password',
      helpText: 'The **API key** shown in the same settings page. [Where to find it](https://www.hikashop.com/support/documentation/724-hikashop-zapier)',
    },
  ],
  test,
  connectionLabel: '{{bundle.inputData.site_name}}',
};
