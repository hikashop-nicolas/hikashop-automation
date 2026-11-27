'use strict';

const addApiKey = (request, z, bundle) => {
  if (bundle.authData && bundle.authData.api_key) {
    request.headers = request.headers || {};
    request.headers['X-Api-Key'] = String(bundle.authData.api_key).trim();
    request.headers.Accept = 'application/json';
  }
  return request;
};

// The plugin answers {error: {code, message}}; show that message in Zapier.
const handleErrors = (response, z) => {
  if (response.status < 400) return response;
  let message = `HikaShop answered HTTP ${response.status}`;
  let code = 'ApiError';
  try {
    const body = response.data || JSON.parse(response.content);
    if (body && body.error && body.error.message) {
      message = body.error.message;
      code = body.error.code || code;
    } else if (body && typeof body.message === 'string') {
      // WordPress answers refused calls itself: {code, message, data}.
      message = body.message;
      code = body.code || code;
    }
  } catch (e) {
    if (response.status === 404) {
      message = 'No HikaShop API at this URL. Copy the API URL from the HikaShop for Zapier plugin settings, and check the plugin is enabled.';
    }
  }
  if (response.status === 401) {
    throw new z.errors.Error(message, 'AuthenticationError', 401);
  }
  throw new z.errors.Error(message, code, response.status);
};

module.exports = { addApiKey, handleErrors };
