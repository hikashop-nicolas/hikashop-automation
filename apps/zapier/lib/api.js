'use strict';

// The plugin's API URL from the connection, without a trailing slash.
const base = (bundle) => String(bundle.authData.api_url || '').trim().replace(/\/+$/, '');

// The URL of one route; works with ?rest_route= URLs (WordPress without pretty permalinks).
const url = (bundle, path, query) => {
  const root = base(bundle);
  const [p, q] = String(path).split('?');
  const params = new URLSearchParams(q || '');
  for (const [k, v] of Object.entries(query || {})) {
    if (v !== undefined && v !== null && v !== '') params.set(k, v);
  }
  const qs = params.toString();
  if (root.includes('rest_route=')) return `${root}/${p}${qs ? '&' + qs : ''}`;
  return `${root}/${p}${qs ? '?' + qs : ''}`;
};

const get = async (z, bundle, path, query) => (await z.request({ url: url(bundle, path, query) })).data;

const post = async (z, bundle, path, body) =>
  (await z.request({ url: url(bundle, path), method: 'POST', body })).data;

const del = async (z, bundle, path) =>
  (await z.request({ url: url(bundle, path), method: 'DELETE' })).data;

// Only the fields the user filled in.
const compact = (obj) => {
  const out = {};
  for (const [k, v] of Object.entries(obj || {})) {
    if (v !== undefined && v !== null && v !== '') out[k] = v;
  }
  return out;
};

module.exports = { base, url, get, post, del, compact };
