import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer as createHttpServer } from 'node:http';
import { SwpmApiClient } from '../src/api-client.js';
import { readConfig } from '../src/config.js';
import { toToolResult } from '../src/tools.js';

function fakeFetch(status, body, calls) {
	return async (url, init) => {
		calls.push({ url, init });
		return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
	};
}

const baseConfig = readConfig({ SWPM_SITE_URL: 'https://example.com/', SWPM_API_KEY: 'k3y' });

test('config builds the API URL and needs credentials', () => {
	assert.equal(baseConfig.apiUrl, 'https://example.com/wp-json/swpm/v1');
	assert.deepEqual(baseConfig.errors, []);

	assert.equal(readConfig({}).errors.length, 2);
	assert.equal(readConfig({ SWPM_SITE_URL: 'example.com', SWPM_API_KEY: 'x' }).errors.length, 1);
	assert.equal(readConfig({ SWPM_SITE_URL: 'https://a.test', SWPM_WP_USERNAME: 'u', SWPM_WP_APP_PASSWORD: 'p' }).errors.length, 0);
	assert.equal(readConfig({ SWPM_SITE_URL: 'https://a.test', SWPM_API_KEY: 'x', SWPM_READ_ONLY: 'true' }).readOnly, true);
});

test('GET sends the key header and only the set query parameters', async () => {
	const calls = [];
	const client = new SwpmApiClient(baseConfig, fakeFetch(200, { data: [] }, calls));

	const response = await client.request('GET', '/members', { query: { page: 2, search: '', account_state: undefined } });

	assert.equal(response.ok, true);
	assert.equal(calls[0].url, 'https://example.com/wp-json/swpm/v1/members?page=2');
	assert.equal(calls[0].init.method, 'GET');
	assert.equal(calls[0].init.headers['X-SWPM-API-Key'], 'k3y');
	assert.equal(calls[0].init.body, undefined);
});

test('POST sends a JSON body', async () => {
	const calls = [];
	const client = new SwpmApiClient(baseConfig, fakeFetch(201, { data: { member_id: 5 } }, calls));

	await client.request('POST', '/members', { body: { user_name: 'jane', membership_level: 2 } });

	assert.equal(calls[0].init.headers['Content-Type'], 'application/json');
	assert.deepEqual(JSON.parse(calls[0].init.body), { user_name: 'jane', membership_level: 2 });
});

test('rest_route style base URL', async () => {
	const calls = [];
	const config = readConfig({ SWPM_API_URL: 'https://example.com/?rest_route=/swpm/v1', SWPM_API_KEY: 'k' });
	const client = new SwpmApiClient(config, fakeFetch(200, {}, calls));

	await client.request('GET', '/levels/3', { query: { force: true } });

	const url = new URL(calls[0].url);
	assert.equal(url.searchParams.get('rest_route'), '/swpm/v1/levels/3');
	assert.equal(url.searchParams.get('force'), 'true');
});

test('application password uses basic auth', async () => {
	const calls = [];
	const config = readConfig({ SWPM_SITE_URL: 'https://a.test', SWPM_WP_USERNAME: 'admin', SWPM_WP_APP_PASSWORD: 'abcd efgh' });
	const client = new SwpmApiClient(config, fakeFetch(200, {}, calls));

	await client.request('GET', '/levels');

	assert.equal(calls[0].init.headers.Authorization, `Basic ${Buffer.from('admin:abcd efgh').toString('base64')}`);
	assert.equal(calls[0].init.headers['X-SWPM-API-Key'], undefined);
});

test('network failures do not throw', async () => {
	const client = new SwpmApiClient(baseConfig, async () => {
		throw new TypeError('fetch failed');
	});

	const result = toToolResult(await client.request('GET', '/levels'));

	assert.equal(result.isError, true);
	assert.match(result.content[0].text, /Could not get a complete reply/);
	assert.doesNotMatch(result.content[0].text, /may or may not have been made/);
});

test('plain http is refused except for local addresses or when allowed', () => {
	const errorsFor = (url, extra = {}) => readConfig({ SWPM_SITE_URL: url, SWPM_API_KEY: 'k', ...extra }).errors;

	assert.match(errorsFor('http://example.com')[0], /unencrypted/);
	assert.match(errorsFor('http://localhost.example.com')[0], /unencrypted/);
	assert.match(errorsFor('http://127.0.0.1.example.com')[0], /unencrypted/);
	assert.match(errorsFor('https://')[0], /full address/);
	assert.match(errorsFor('ftp://example.com')[0], /full address/);

	for (const url of ['https://example.com', 'http://localhost:8080', 'http://127.0.0.1', 'http://[::1]:8080', 'http://mysite.test', 'http://mysite.local']) {
		assert.deepEqual(errorsFor(url), [], url);
	}
	assert.deepEqual(errorsFor('http://example.com', { SWPM_ALLOW_HTTP: '1' }), []);

	const apiUrlErrors = readConfig({ SWPM_API_URL: 'http://example.com/?rest_route=/swpm/v1', SWPM_API_KEY: 'k' }).errors;
	assert.match(apiUrlErrors[0], /unencrypted/);
});

const replyWith = (text, status = 200) => new SwpmApiClient(baseConfig, async () => new Response(text, { status }));

test('a 200 that is not an API reply is an error', async () => {
	for (const text of ['<html>Please log in</html>', '{"data": {"id": 3', '', 'null', '[]', '{"status":"ok"}']) {
		const result = toToolResult(await replyWith(text).request('GET', '/levels'));

		assert.equal(result.isError, true, text);
		assert.match(result.content[0].text, /not a reply from the membership API/, text);
	}
});

test('a write with an unusable reply warns that it may have been applied', async () => {
	const warning = /may or may not have been made/;
	const textFor = async (client) => toToolResult(await client.request('PATCH', '/members/5', { body: {} })).content[0].text;

	assert.match(await textFor(replyWith('PHP Warning: something {"data":{}}')), warning);
	assert.match(await textFor(replyWith('<h1>Critical error</h1>', 500)), warning);
	assert.doesNotMatch(await textFor(replyWith('<h1>Blocked by firewall</h1>', 403)), warning);
});

test('a failure while reading the reply does not throw', async () => {
	const client = new SwpmApiClient(
		baseConfig,
		async () =>
			new Response(
				new ReadableStream({
					start(controller) {
						controller.enqueue(new TextEncoder().encode('{"data":'));
						controller.error(new TypeError('terminated'));
					},
				}),
				{ status: 200 }
			)
	);

	const result = toToolResult(await client.request('DELETE', '/members/5'));

	assert.equal(result.isError, true);
	assert.match(result.content[0].text, /terminated/);
	assert.match(result.content[0].text, /may or may not have been made/);
});

test('a redirect is reported, not followed', async () => {
	let hits = [];
	const server = createHttpServer((req, res) => {
		hits.push(`${req.method} ${req.url}`);
		if (req.url.startsWith('/moved')) {
			res.writeHead(200, { 'Content-Type': 'application/json' }).end('{"data":[]}');
		} else {
			res.writeHead(301, { Location: '/moved' }).end();
		}
	});
	await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));

	try {
		const config = readConfig({ SWPM_SITE_URL: `http://127.0.0.1:${server.address().port}`, SWPM_API_KEY: 'k' });
		const result = toToolResult(await new SwpmApiClient(config).request('POST', '/members', { body: {} }));

		assert.equal(result.isError, true);
		assert.match(result.content[0].text, /redirected the request to \/moved/);
		assert.deepEqual(hits, ['POST /wp-json/swpm/v1/members']);
	} finally {
		server.closeAllConnections();
		server.close();
	}
});

test('errors carry field problems and a recovery hint', async () => {
	const client = new SwpmApiClient(
		baseConfig,
		fakeFetch(
			400,
			{ code: 'swpm_rest_invalid_member_data', message: 'Rejected', data: { status: 400, errors: { email: 'Email is already used.' } } },
			[]
		)
	);
	const result = toToolResult(await client.request('POST', '/members', { body: {} }));

	assert.equal(result.isError, true);
	assert.match(result.content[0].text, /HTTP 400/);
	assert.match(result.content[0].text, /- email: Email is already used\./);

	const blocked = toToolResult(
		await new SwpmApiClient(baseConfig, fakeFetch(403, { code: 'swpm_rest_api_write_disabled', message: 'No' }, [])).request('POST', '/levels', { body: {} })
	);
	assert.match(blocked.content[0].text, /Allow write access/);
});

test('success returns the response body as text', async () => {
	const client = new SwpmApiClient(baseConfig, fakeFetch(200, { data: { id: 3 } }, []));

	const result = toToolResult(await client.request('GET', '/levels/3'));

	assert.equal(result.isError, undefined);
	assert.deepEqual(JSON.parse(result.content[0].text), { data: { id: 3 } });
});
