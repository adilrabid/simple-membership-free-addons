/**
 * A small client for the add-on's swpm/v1 REST API.
 *
 * Every call resolves to { ok, status, body, headers } and never throws, so the tools can turn any
 * failure into a message the model can act on. 'ok' is only true for a 2xx reply in the API's own
 * { data: ... } format. Failures that are not an API error also carry:
 *
 *   problem      'network' (no complete reply), 'redirect' or 'invalid' (a reply not from the API).
 *   detail       What happened, in words.
 *   maybeApplied True when a create, update or delete may have gone through despite the failure.
 */
export class SwpmApiClient {
	/**
	 * @param {object} config From readConfig().
	 * @param {typeof fetch} [fetchImpl] Replaceable in tests.
	 */
	constructor(config, fetchImpl = globalThis.fetch) {
		this.config = config;
		this.fetch = fetchImpl;
	}

	/**
	 * Builds the URL for a path such as /members/12, with query parameters.
	 *
	 * Supports both the /wp-json/swpm/v1 form and the ?rest_route=/swpm/v1 form, for sites
	 * without pretty permalinks.
	 */
	buildUrl(path, query = {}) {
		const base = this.config.apiUrl;
		let url;

		if (base.includes('rest_route=')) {
			url = new URL(base);
			url.searchParams.set('rest_route', url.searchParams.get('rest_route').replace(/\/+$/, '') + path);
		} else {
			url = new URL(base + path);
		}

		for (const [key, value] of Object.entries(query)) {
			if (value !== undefined && value !== null && value !== '') {
				url.searchParams.set(key, String(value));
			}
		}

		return url.toString();
	}

	headers(hasBody) {
		const headers = {
			Accept: 'application/json',
			'User-Agent': 'swpm-mcp-server/1.0',
		};

		if (this.config.apiKey) {
			headers['X-SWPM-API-Key'] = this.config.apiKey;
		} else {
			const pair = `${this.config.wpUsername}:${this.config.wpAppPassword}`;
			headers.Authorization = `Basic ${Buffer.from(pair).toString('base64')}`;
		}

		if (hasBody) {
			headers['Content-Type'] = 'application/json';
		}

		return headers;
	}

	/**
	 * @param {string} method
	 * @param {string} path
	 * @param {{query?: object, body?: object}} [options]
	 */
	async request(method, path, { query, body } = {}) {
		const hasBody = body !== undefined;
		const isWrite = method !== 'GET';
		let response;
		let text;

		//Reading the body is inside the try too: a timeout or dropped connection can happen there.
		try {
			response = await this.fetch(this.buildUrl(path, query), {
				method,
				headers: this.headers(hasBody),
				body: hasBody ? JSON.stringify(body) : undefined,
				//Following a redirect can turn a POST into a GET, which would look like a successful
				//write, and would send the API key on to the other address.
				redirect: 'manual',
				signal: AbortSignal.timeout(this.config.timeoutMs),
			});
			text = await response.text();
		} catch (error) {
			return {
				ok: false,
				status: response ? response.status : 0,
				body: null,
				headers: {},
				problem: 'network',
				detail: error && error.name === 'TimeoutError' ? 'The site did not respond in time.' : String((error && error.message) || error),
				maybeApplied: isWrite,
			};
		}

		const result = {
			ok: response.ok,
			status: response.status,
			body: null,
			headers: Object.fromEntries(response.headers.entries()),
		};

		if (response.status >= 300 && response.status < 400) {
			return {
				...result,
				problem: 'redirect',
				detail: response.headers.get('location') || 'an unknown address',
				maybeApplied: false,
			};
		}

		try {
			result.body = JSON.parse(text);
		} catch {
			result.body = null;
		}

		const isObject = result.body !== null && typeof result.body === 'object';
		const isApiReply = isObject && (response.ok ? 'data' in result.body : 'code' in result.body);

		if (!isApiReply) {
			return {
				...result,
				ok: false,
				body: null,
				problem: 'invalid',
				detail: text.trim().slice(0, 300),
				//A 4xx was refused before the API ran. Anything else may have run and then failed to reply.
				maybeApplied: isWrite && (response.ok || response.status >= 500),
			};
		}

		return result;
	}
}
