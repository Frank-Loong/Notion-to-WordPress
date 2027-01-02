#!/usr/bin/env node
/**
 * In-memory stand-in for the parts of the Notion API this plugin uses.
 *
 * It enforces the behaviours that have caused real data loss: 100-item pages,
 * minute-precision `last_edited_time`, 404 for revoked pages, 429 with
 * Retry-After, the multi-data-source error on old API versions, and filters
 * nested too deeply. IDs of pages are refused where a database is expected.
 *
 * Test control (never part of the Notion API):
 *   POST /__reset              forget everything
 *   POST /__put                { databases, pages, blocks, views, sources, files } merged in;
 *                              rateLimit: requests per second, latency: milliseconds per answer,
 *                              queryLimit: rows after which Notion ends a query as incomplete
 *   POST /__fault              { match, status, times, retryAfter, message }
 *   POST /__stats              { requests: {...}, total, connections } and reset counters
 */
'use strict';

const http = require('http');

const port = Number(process.env.FOLDSHIP_MOCK_PORT || 9100);
let db;
let faults;
let stats;
let rateWindow = [];
let rateLimit = 0;
let latency = 0;
let queryLimit = 0;

function reset() {
  db = {
    databases: {},
    pages: {},
    blocks: {},
    views: {},
    sources: {},
    files: {},
  };
  faults = [];
  stats = {};
  rateWindow = [];
  rateLimit = 0;
  latency = 0;
  queryLimit = 0;
}
reset();

const key = id => String(id).replace(/-/g, '').toLowerCase();
const toMinute = iso => `${new Date(iso).toISOString().slice(0, 16)}:00.000Z`;

function error(status, code, message, extra = {}) {
  return { status, body: { object: 'error', status, code, message, ...extra } };
}

function paginate(items, size, cursor) {
  const pageSize = size === undefined ? 100 : Number(size);
  if (!(pageSize >= 1 && pageSize <= 100)) {
    return error(400, 'validation_error', 'page_size should be ≤ 100');
  }
  const start = cursor ? Number(Buffer.from(cursor, 'base64').toString()) : 0;
  const results = items.slice(start, start + pageSize);
  const next = start + pageSize;
  const hasMore = next < items.length;
  return {
    status: 200,
    body: {
      object: 'list',
      results,
      has_more: hasMore,
      next_cursor: hasMore
        ? Buffer.from(String(next)).toString('base64')
        : null,
    },
  };
}

function matches(page, filter) {
  if (!filter) return true;
  if (filter.and) return filter.and.every(item => matches(page, item));
  if (filter.timestamp === 'last_edited_time') {
    const edited = Date.parse(page.last_edited_time);
    const rule = filter.last_edited_time;
    if (rule.after) return edited > Date.parse(rule.after);
    if (rule.on_or_after) return edited >= Date.parse(rule.on_or_after);
  }
  return true;
}

/** Levels of "and" and "or" in a filter. */
const depth = filter => {
  const parts = filter && (filter.and || filter.or);
  return parts ? 1 + Math.max(0, ...parts.map(depth)) : 0;
};

/** Notion only returns the named properties. Their IDs are already encoded. */
function narrow(answer, ids) {
  if (!ids.length || !answer.body.results) return answer;
  for (const page of answer.body.results) {
    const wanted = Object.entries(page.properties).filter(([, value]) =>
      ids.includes(decodeURIComponent(value.id))
    );
    page.properties = Object.fromEntries(wanted);
  }
  return answer;
}

function query(sourceKey, body, field) {
  if (depth(body.filter) > 2) {
    return error(
      400,
      'validation_error',
      'Compound filters can only be nested up to two levels deep.'
    );
  }
  const pages = Object.values(db.pages).filter(
    page =>
      !page.in_trash &&
      !page.archived &&
      !page.__hidden &&
      key(page.parent?.[field] || '') === sourceKey &&
      matches(page, body.filter)
  );
  const sort = body.sorts?.[0];
  if (sort?.property) {
    const number = page =>
      Object.values(page.properties).find(({ id }) => id === sort.property)
        ?.number ?? 0;
    const order = sort.direction === 'descending' ? -1 : 1;
    pages.sort((a, b) => order * (number(a) - number(b)));
  }
  if (sort?.timestamp === 'last_edited_time') {
    pages.sort((a, b) => a.last_edited_time.localeCompare(b.last_edited_time));
  }
  if (queryLimit === 0 || pages.length <= queryLimit) {
    return paginate(pages.map(strip), body.page_size, body.start_cursor);
  }
  const answer = paginate(
    pages.slice(0, queryLimit).map(strip),
    body.page_size,
    body.start_cursor
  );
  if (!answer.body.has_more) {
    answer.body.request_status = {
      type: 'incomplete',
      incomplete_reason: 'query_result_limit_reached',
    };
  }
  return answer;
}

function strip(page) {
  const visible = { ...page };
  delete visible.__hidden;
  return visible;
}

/** What Notion answers when the ID belongs to a page or to nothing. */
const noDatabase = id =>
  db.pages[id] && !db.pages[id].__hidden
    ? error(
        400,
        'validation_error',
        `Provided ID ${db.pages[id].id} is a page, not a database. Use the retrieve page API instead`
      )
    : error(404, 'object_not_found', 'Could not find database');

function route(method, url, body, version) {
  const path = url.pathname.replace(/^\/v1\//, '');
  let m;

  if (path === 'search' && method === 'POST') {
    const type = body.filter?.value;
    const items = [
      ...(type === 'page'
        ? []
        : Object.values(db.databases).filter(one => !one.__linked)),
      ...(type === 'database'
        ? []
        : Object.values(db.pages)
            .filter(page => !page.__hidden)
            .map(strip)),
    ];
    return paginate(items, body.page_size, body.start_cursor);
  }
  if (path === 'users/me')
    return { status: 200, body: { object: 'user', type: 'bot', name: 'mock' } };

  if ((m = path.match(/^databases\/([^/]+)\/query$/)) && method === 'POST') {
    const database = db.databases[key(m[1])];
    if (!database) return noDatabase(key(m[1]));
    const sources = database.data_sources || [];
    if (sources.length > 1) {
      return error(
        400,
        'validation_error',
        'Databases with multiple data sources are not supported in this API version.',
        {
          additional_data: {
            error_type: 'multiple_data_sources_for_database',
            database_id: database.id,
            child_data_source_ids: sources.map(source => source.id),
            minimum_api_version: '2025-09-03',
          },
        }
      );
    }
    return narrow(
      query(key(m[1]), body, 'database_id'),
      url.searchParams.getAll('filter_properties')
    );
  }
  if ((m = path.match(/^databases\/([^/]+)$/)) && method === 'GET') {
    const database = db.databases[key(m[1])];
    if (database?.__linked && version < '2025-09-03')
      return error(
        400,
        'validation_error',
        `Database with ID ${database.id} is a linked database. Database retrievals do not support linked databases.`
      );
    return database ? { status: 200, body: database } : noDatabase(key(m[1]));
  }
  if ((m = path.match(/^data_sources\/([^/]+)\/query$/)) && method === 'POST') {
    if (version < '2025-09-03')
      return error(400, 'invalid_request_url', 'Invalid request URL.');
    return narrow(
      query(key(m[1]), body, 'data_source_id'),
      url.searchParams.getAll('filter_properties')
    );
  }
  if ((m = path.match(/^data_sources\/([^/]+)$/)) && method === 'GET') {
    const source = db.sources[key(m[1])];
    return source
      ? { status: 200, body: source }
      : error(404, 'object_not_found', 'Could not find data source');
  }
  if (path === 'views' && method === 'GET') {
    const id = key(url.searchParams.get('database_id') || '');
    const views = Object.values(db.views).filter(
      view => key(view.parent.database_id) === id && !view.dashboard_view_id
    );
    return views.length
      ? {
          status: 200,
          body: {
            object: 'list',
            results: views.map(view => ({ object: 'view', id: view.id })),
            has_more: false,
          },
        }
      : error(400, 'invalid_request_url', 'Invalid request URL.');
  }
  if ((m = path.match(/^views\/([^/]+)$/)) && method === 'GET') {
    const view = db.views[key(m[1])];
    // Notion lists the views of some kinds, but does not give them out.
    if (view?.type === 'feed')
      return error(400, 'validation_error', 'Unsupported view type: feed');
    return view
      ? { status: 200, body: view }
      : error(404, 'object_not_found', 'Could not find view');
  }
  if ((m = path.match(/^pages\/([^/]+)$/)) && method === 'GET') {
    const page = db.pages[key(m[1])];
    if (!page && db.databases[key(m[1])])
      return error(
        400,
        'validation_error',
        'Provided ID is a database, not a page.'
      );
    return page && !page.__hidden
      ? { status: 200, body: strip(page) }
      : error(404, 'object_not_found', 'Could not find page');
  }
  if ((m = path.match(/^pages\/([^/]+)$/)) && method === 'PATCH') {
    const page = db.pages[key(m[1])];
    if (!page || page.__hidden)
      return error(404, 'object_not_found', 'Could not find page');
    if (page.in_trash)
      return error(
        400,
        'validation_error',
        "Can't edit block that is archived. You must unarchive the block before editing."
      );
    for (const [name, value] of Object.entries(body.properties || {})) {
      if (!page.properties[name])
        return error(
          400,
          'validation_error',
          `${name} is not a property that exists.`
        );
      page.properties[name] = { type: page.properties[name].type, ...value };
    }
    page.last_edited_time = toMinute(new Date());
    return { status: 200, body: strip(page) };
  }
  if ((m = path.match(/^blocks\/([^/]+)\/children$/)) && method === 'GET') {
    const id = key(m[1]);
    const page = db.pages[id];
    if (page && page.__hidden)
      return error(404, 'object_not_found', 'Could not find block');
    const children = db.blocks[id];
    if (!children)
      return page
        ? paginate([], 100, null)
        : error(404, 'object_not_found', 'Could not find block');
    return paginate(
      // Notion only tells that there are children.
      children.map(child => ({ ...child, children: undefined })),
      url.searchParams.get('page_size') || undefined,
      url.searchParams.get('start_cursor')
    );
  }
  return error(400, 'invalid_request_url', 'Invalid request URL.');
}

/** Register nested children so they are only reachable through their own request. */
function indexBlocks(parentId, blocks) {
  db.blocks[key(parentId)] = blocks.map(block => {
    if (Array.isArray(block.children)) {
      indexBlocks(block.id, block.children);
      return { ...block, has_children: block.children.length > 0 };
    }
    return block;
  });
}

function put(data) {
  if (data.rateLimit !== undefined) rateLimit = data.rateLimit;
  if (data.latency !== undefined) latency = data.latency;
  if (data.queryLimit !== undefined) queryLimit = data.queryLimit;
  for (const item of data.databases || []) db.databases[key(item.id)] = item;
  for (const item of data.views || []) db.views[key(item.id)] = item;
  for (const item of data.sources || []) db.sources[key(item.id)] = item;
  for (const [name, file] of Object.entries(data.files || {}))
    db.files[name] = file;
  for (const item of data.pages || []) {
    const previous = db.pages[key(item.id)] || {};
    const merged = { object: 'page', ...previous, ...item };
    merged.last_edited_time = toMinute(merged.last_edited_time || new Date());
    for (const [name, value] of Object.entries(merged.properties || {}))
      value.id ||= encodeURIComponent(name);
    db.pages[key(item.id)] = merged;
  }
  for (const [parent, blocks] of Object.entries(data.blocks || {}))
    indexBlocks(parent, blocks);
}

let connections = 0;
const server = http.createServer((req, res) => {
  const chunks = [];
  req.on('data', chunk => chunks.push(chunk));
  req.on('end', () => {
    const url = new URL(req.url, `http://127.0.0.1:${port}`);
    const raw = Buffer.concat(chunks).toString();
    const body = raw && !req.url.startsWith('/store/') ? JSON.parse(raw) : {};
    const send = (status, payload, headers = {}) => {
      res.writeHead(status, { 'Content-Type': 'application/json', ...headers });
      res.end(JSON.stringify(payload));
    };

    if (url.pathname === '/__reset') {
      reset();
      return send(200, {});
    }
    if (url.pathname === '/__put') {
      put(body);
      return send(200, {});
    }
    if (url.pathname === '/__fault') {
      faults.push({ times: 1, ...body });
      return send(200, {});
    }
    if (url.pathname === '/__stats') {
      const answer = {
        requests: stats,
        total: Object.values(stats).reduce((a, b) => a + b, 0),
        connections,
      };
      stats = {};
      connections = 0;
      return send(200, answer);
    }
    if (url.pathname.startsWith('/site/')) {
      // A website that somebody links to. The query adds response headers.
      res.writeHead(200, {
        'Content-Type': 'text/html; charset=utf-8',
        ...Object.fromEntries(url.searchParams),
      });
      return res.end(
        '<title>Site</title><meta property="og:title" content="网页卡片标题"><meta property="og:description" content="链接会显示网站的标题、简介和封面，离开本站前就能看到内容概要。">'
      );
    }
    // What foldship-edge does with files.
    if (url.pathname.startsWith('/store/files/')) {
      const name = url.pathname.slice(13);
      if (req.method === 'DELETE') {
        delete db.files[name];
        return send(200, {});
      }
      if (name.startsWith('refused')) return send(507, {});
      const path = `00000000-0000-4000-8000-${String(Object.keys(db.files).length).padStart(12, '0')}/${name}`;
      db.files[path] = {
        type: req.headers['content-type'],
        base64: Buffer.concat(chunks).toString('base64'),
      };
      return send(200, { url: `http://127.0.0.1:${port}/files/${path}` });
    }
    if (url.pathname.startsWith('/files/')) {
      const file = db.files[url.pathname.slice(7)];
      if (!file) return send(404, {});
      res.writeHead(200, { 'Content-Type': file.type });
      return res.end(
        Buffer.concat([
          Buffer.from(file.base64, 'base64'),
          Buffer.alloc(file.padding || 0),
        ])
      );
    }

    const name = `${req.method} ${url.pathname
      .replace(/^\/v1\//, '')
      .replace(
        /[0-9a-f]{8}-?[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{4}-?[0-9a-f]{12}/gi,
        ':id'
      )}`;
    stats[name] = (stats[name] || 0) + 1;

    const fault = faults.find(
      item => item.times > 0 && `${req.method} ${req.url}`.includes(item.match)
    );
    if (fault) {
      fault.times -= 1;
      const headers =
        fault.retryAfter === undefined
          ? {}
          : { 'Retry-After': String(fault.retryAfter) };
      return send(
        fault.status,
        {
          object: 'error',
          status: fault.status,
          code: 'mock_fault',
          message: fault.message || `mock fault ${fault.status}`,
        },
        headers
      );
    }
    if (rateLimit > 0) {
      const now = Date.now();
      rateWindow = rateWindow.filter(time => now - time < 1000);
      if (rateWindow.length >= rateLimit) {
        stats['429'] = (stats['429'] || 0) + 1;
        return send(
          429,
          {
            object: 'error',
            status: 429,
            code: 'rate_limited',
            message: 'You have been rate limited.',
          },
          { 'Retry-After': '1' }
        );
      }
      rateWindow.push(now);
    }
    const result = route(
      req.method,
      url,
      body,
      req.headers['notion-version'] || ''
    );
    return setTimeout(() => send(result.status, result.body), latency);
  });
});
server.on('connection', () => (connections += 1));
server.listen(port, '127.0.0.1', () =>
  console.log(`mock Notion API on ${port}`)
);
