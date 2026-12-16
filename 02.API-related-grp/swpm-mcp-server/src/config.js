/**
 * Reads the server's settings from environment variables.
 *
 *   SWPM_SITE_URL         The WordPress site address, e.g. https://example.com (required,
 *                         unless SWPM_API_URL is set).
 *   SWPM_API_URL          The full API base, for a site where /wp-json/ does not work, e.g.
 *                         https://example.com/?rest_route=/swpm/v1. Overrides SWPM_SITE_URL.
 *   SWPM_API_KEY          The key from the add-on's settings.
 *   SWPM_WP_USERNAME      A WordPress username, with SWPM_WP_APP_PASSWORD, as an alternative to
 *   SWPM_WP_APP_PASSWORD  the API key. The user needs membership management permission.
 *   SWPM_READ_ONLY        Set to 1 to offer only the read tools, whatever the site allows.
 *   SWPM_ALLOW_HTTP       Set to 1 to allow a plain http:// address. Local development addresses
 *                         (localhost, .test, .local) are allowed without it.
 *   SWPM_TIMEOUT_SECONDS  How long to wait for the site (default 30).
 */

const isOn = (value) => ['1', 'true', 'yes'].includes(String(value || '').trim().toLowerCase());

/**
 * Checks the API address, returning the problem, or an empty string when it is fine.
 */
function getUrlError(apiUrl, allowHttp) {
	let url;
	try {
		url = new URL(apiUrl);
	} catch {
		url = null;
	}

	//new URL() accepts a missing slash and takes the first path part as the host, so check that too.
	if (!url || !/^https?:\/\/[^/]/i.test(apiUrl)) {
		return `The site address must be a full address starting with https:// (got "${apiUrl}").`;
	}

	const isLocal = /^(localhost|127(\.\d+){3}|\[::1\])$|\.(localhost|test|local)$/.test(url.hostname);

	if (url.protocol === 'http:' && !isLocal && !allowHttp) {
		return 'The site address uses http://, which would send your API key and member data unencrypted. Use https://, or set SWPM_ALLOW_HTTP=1 if this is only a test site.';
	}

	return '';
}

export function readConfig(env = process.env) {
	const errors = [];

	const siteUrl = (env.SWPM_SITE_URL || '').trim().replace(/\/+$/, '');
	let apiUrl = (env.SWPM_API_URL || '').trim().replace(/\/+$/, '');

	if (!apiUrl && siteUrl) {
		apiUrl = `${siteUrl}/wp-json/swpm/v1`;
	}
	if (!apiUrl) {
		errors.push('Set SWPM_SITE_URL to your WordPress site address, for example https://example.com.');
	} else {
		const urlError = getUrlError(apiUrl, isOn(env.SWPM_ALLOW_HTTP));
		if (urlError) {
			errors.push(urlError);
		}
	}

	const apiKey = (env.SWPM_API_KEY || '').trim();
	const wpUsername = (env.SWPM_WP_USERNAME || '').trim();
	const wpAppPassword = (env.SWPM_WP_APP_PASSWORD || '').trim();

	if (!apiKey && !(wpUsername && wpAppPassword)) {
		errors.push('Set SWPM_API_KEY to the key from WP Membership > Settings > Addon Settings (or set SWPM_WP_USERNAME and SWPM_WP_APP_PASSWORD).');
	}

	const timeoutSeconds = Number(env.SWPM_TIMEOUT_SECONDS || 30);

	return {
		errors,
		apiUrl,
		apiKey,
		wpUsername,
		wpAppPassword,
		readOnly: isOn(env.SWPM_READ_ONLY),
		timeoutMs: Number.isFinite(timeoutSeconds) && timeoutSeconds > 0 ? timeoutSeconds * 1000 : 30000,
	};
}
