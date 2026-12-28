/**
 * Receives mail from Cloudflare Email Routing and hands it to mailroute.
 *
 * Every email is written to R2 before it is accepted, so it survives mailroute being down.
 * The Worker does not parse mail and knows no domains: mailroute's mailboxes are the only source.
 *
 *   pending/  waiting for delivery, retried by the cron
 *   failed/   mailroute will not take it; kept for a person to look at
 *   config/   cached mailbox list, and the `requeue` marker
 */

export interface Env {
	INBOUND: R2Bucket;
	MAILROUTE_URL: string;
	INBOUND_SECRET: string;
	/** From Inbound Workers in mailroute. Without it, INBOUND_SECRET is MAILROUTE_INBOUND_SECRET. */
	WORKER_ID?: string;
}

interface StoredEnvelope {
	from: string;
	to: string;
}

/** Shown on Inbox health in mailroute. oldest_age is in seconds, 0 when nothing is waiting. */
interface Report {
	pending: number;
	oldest_age: number;
	failed: number;
}

/** What to do with a stored email after a delivery attempt. */
type Outcome = 'delivered' | 'rejected' | 'retry' | 'unreachable';

const PENDING = 'pending/';
const FAILED = 'failed/';
const MAILBOXES_KEY = 'config/mailboxes.json';
const REQUEUE_KEY = 'config/requeue';

const LOOKUP_TIMEOUT_MS = 5_000;
const DELIVERY_TIMEOUT_MS = 60_000;
/** The direct delivery may still be running for younger objects. */
const MIN_AGE_MS = 2 * 60_000;
const MAX_AGE_MS = 7 * 24 * 60 * 60_000;
const OLDEST_PER_RUN = 10;
const NEWEST_PER_RUN = 5;
const REQUEUE_PER_RUN = 100;

export default {
	async email(message, env, ctx): Promise<void> {
		if ((await mailboxExists(env, normalizeAddress(message.to))) === false) {
			message.setReject('Unknown recipient');
			return;
		}

		// If this throws, Cloudflare answers with a temporary SMTP error and the sender tries again.
		// Do not catch it and do not use setReject here: that would be a permanent refusal.
		const key = await store(env, message);

		ctx.waitUntil(
			deliver(env, key).catch((error) => console.error('Direct delivery failed, the cron will retry', { key, error: String(error) })),
		);
	},

	async scheduled(_event, env): Promise<void> {
		const report = await countStored(env).catch((error) => {
			console.error('Could not count the stored emails', { error: String(error) });
			return null;
		});
		await refreshMailboxes(env, report).catch((error) => console.error('Could not refresh the mailbox list', { error: String(error) }));
		await requeueFailed(env);
		await retryPending(env);
	},
} satisfies ExportedHandler<Env>;

/**
 * Lowercase and without "+tag". '' when it is not an address. Same rules as Address::mailbox() in
 * mailroute; both are tested with tests/Fixtures/inbound/addresses.json.
 */
export function normalizeAddress(address: string): string {
	const value = address.replace(/^[ \t\r\n<>]+|[ \t\r\n<>]+$/g, '').replace(/[A-Z]/g, (c) => c.toLowerCase());
	const at = value.lastIndexOf('@');
	if (at <= 0 || at === value.length - 1) {
		return '';
	}

	const local = value.slice(0, at);
	const plus = local.indexOf('+');

	return (plus > 0 ? local.slice(0, plus) : local) + value.slice(at);
}

/** true / false when certain, null when mailroute could not say. Only a certain false may refuse mail. */
async function mailboxExists(env: Env, address: string): Promise<boolean | null> {
	if (address === '') {
		return false;
	}

	try {
		const cached = await env.INBOUND.get(MAILBOXES_KEY);
		if (cached && (await cached.json<string[]>()).includes(address)) {
			return true;
		}
	} catch (error) {
		console.error('Could not read the cached mailbox list', { error: String(error) });
	}

	// Not in the cache: it may have been created a moment ago.
	try {
		return (await fetchMailboxes(env)).includes(address);
	} catch (error) {
		console.warn('Mailbox lookup failed, accepting the email', { error: String(error) });
		return null;
	}
}

/** The report travels in the envelope header, because that is part of the signature. */
async function fetchMailboxes(env: Env, report: Report | null = null): Promise<string[]> {
	const path = '/inbound/mailboxes';
	const response = await fetch(url(env, path), {
		headers: await signedHeaders(env, 'GET', path, report ? base64url(JSON.stringify(report)) : ''),
		redirect: 'manual',
		signal: AbortSignal.timeout(LOOKUP_TIMEOUT_MS),
	});
	if (response.status !== 200) {
		throw new Error(`mailroute answered ${response.status}`);
	}

	const body = await response.json<{ mailboxes?: unknown }>();
	if (!Array.isArray(body.mailboxes)) {
		throw new Error('mailroute sent no mailbox list');
	}

	return body.mailboxes.filter((m): m is string => typeof m === 'string');
}

async function refreshMailboxes(env: Env, report: Report | null): Promise<void> {
	await env.INBOUND.put(MAILBOXES_KEY, JSON.stringify(await fetchMailboxes(env, report)));
}

/** Counts what is left from earlier rounds; younger emails may still be on their way. */
async function countStored(env: Env): Promise<Report> {
	const now = Date.now();
	const waiting = (await listKeys(env, PENDING)).map((key) => now - ageOf(key)).filter((age) => age >= MIN_AGE_MS);
	const failed = await listKeys(env, FAILED);

	return {
		pending: waiting.length,
		oldest_age: Math.floor(waiting.reduce((oldest, age) => Math.max(oldest, age), 0) / 1000),
		failed: failed.length,
	};
}

/** Streams the message to R2 without holding it in memory. */
async function store(env: Env, message: ForwardableEmailMessage): Promise<string> {
	const key = `${PENDING}${new Date().toISOString()}-${crypto.randomUUID()}.eml`;
	const envelope: StoredEnvelope = { from: message.from ?? '', to: message.to };

	const { readable, writable } = new FixedLengthStream(message.rawSize);
	await Promise.all([
		message.raw.pipeTo(writable),
		env.INBOUND.put(key, readable, { customMetadata: { envelope: base64url(JSON.stringify(envelope)) } }),
	]);

	return key;
}

/** Sends one stored email to mailroute and moves or deletes the object to match the answer. */
async function deliver(env: Env, key: string): Promise<Outcome> {
	const object = await env.INBOUND.get(key);
	if (!object) {
		return 'delivered'; // another run was faster
	}

	const { receivedAt, deliveryId } = parseKey(key);
	const stored = decodeEnvelope(object.customMetadata?.envelope);
	if (!stored || !object.checksums.md5) {
		console.error('Stored email has no usable metadata', { key });
		await object.body.cancel();
		await moveToFailed(env, key);
		return 'rejected';
	}

	const path = '/inbound/email';
	const envelope = base64url(
		JSON.stringify({
			delivery_id: deliveryId,
			from: stored.from,
			to: stored.to,
			size: object.size,
			md5: hex(object.checksums.md5),
			received_at: receivedAt,
		}),
	);

	let status: number;
	try {
		const response = await fetch(url(env, path), {
			method: 'POST',
			headers: { ...(await signedHeaders(env, 'POST', path, envelope)), 'Content-Type': 'message/rfc822' },
			body: object.body,
			redirect: 'manual',
			signal: AbortSignal.timeout(DELIVERY_TIMEOUT_MS),
		});
		status = response.status;
		await response.body?.cancel();
	} catch (error) {
		console.warn('mailroute could not be reached', { key, error: String(error) });
		return 'unreachable';
	}

	if (status === 200 || status === 202) {
		await env.INBOUND.delete(key);
		return 'delivered';
	}
	if (status === 404 || status === 413 || status === 422) {
		console.error('mailroute refused an email, moved to failed/', { key, status });
		await moveToFailed(env, key);
		return 'rejected';
	}
	if ((status >= 502 && status <= 504) || (status >= 520 && status <= 530)) {
		console.warn('mailroute is down', { key, status });
		return 'unreachable';
	}

	// 401 is a wrong secret or clock, 403 usually a firewall rule. The email itself is fine, so it stays.
	const log = status >= 300 && status < 500 && status !== 429 ? console.error : console.warn;
	log('mailroute did not take an email yet', { key, status });
	return 'retry';
}

async function retryPending(env: Env): Promise<void> {
	const now = Date.now();
	// Keys start with the time, so the list is ordered from old to new.
	const keys = (await listKeys(env, PENDING)).filter((key) => now - ageOf(key) >= MIN_AGE_MS);

	// A few broken emails at the front must not block the rest, so the newest get a turn too.
	const batch = keys.length <= OLDEST_PER_RUN + NEWEST_PER_RUN ? keys : [...keys.slice(0, OLDEST_PER_RUN), ...keys.slice(-NEWEST_PER_RUN)];

	for (const key of batch) {
		const outcome = await deliver(env, key).catch((error): Outcome => {
			console.error('Delivery failed', { key, error: String(error) });
			return 'retry';
		});

		if ((outcome === 'retry' || outcome === 'unreachable') && now - ageOf(key) > MAX_AGE_MS) {
			console.error('Undelivered for 7 days, moved to failed/', { key });
			await moveToFailed(env, key);
		}
		if (outcome === 'unreachable') {
			return;
		}
	}
}

/** Creating config/requeue sends everything in failed/ around again, e.g. after fixing a mailbox. */
async function requeueFailed(env: Env): Promise<void> {
	if (!(await env.INBOUND.head(REQUEUE_KEY))) {
		return;
	}

	const keys = await listKeys(env, FAILED);
	for (const key of keys.slice(0, REQUEUE_PER_RUN)) {
		await move(env, key, PENDING + key.slice(FAILED.length));
	}
	if (keys.length <= REQUEUE_PER_RUN) {
		await env.INBOUND.delete(REQUEUE_KEY);
	}
}

async function listKeys(env: Env, prefix: string): Promise<string[]> {
	const keys: string[] = [];
	let cursor: string | undefined;
	do {
		const page = await env.INBOUND.list({ prefix, cursor });
		keys.push(...page.objects.map((o) => o.key));
		cursor = page.truncated ? page.cursor : undefined;
	} while (cursor);

	return keys;
}

async function moveToFailed(env: Env, key: string): Promise<void> {
	await move(env, key, FAILED + key.slice(PENDING.length));
}

async function move(env: Env, from: string, to: string): Promise<void> {
	const object = await env.INBOUND.get(from);
	if (object) {
		await env.INBOUND.put(to, object.body, { customMetadata: object.customMetadata });
		await env.INBOUND.delete(from);
	}
}

/** pending/2026-12-26T01:02:03.004Z-<uuid>.eml */
function parseKey(key: string): { receivedAt: string; deliveryId: string } {
	const name = key.slice(key.indexOf('/') + 1, -'.eml'.length);
	return { receivedAt: name.slice(0, -37), deliveryId: name.slice(-36) };
}

function ageOf(key: string): number {
	return Date.parse(parseKey(key).receivedAt) || 0;
}

function url(env: Env, path: string): string {
	return env.MAILROUTE_URL.replace(/\/+$/, '') + path;
}

async function signedHeaders(env: Env, method: string, path: string, envelope: string): Promise<Record<string, string>> {
	const timestamp = String(Math.floor(Date.now() / 1000));
	const encoder = new TextEncoder();
	const key = await crypto.subtle.importKey('raw', encoder.encode(env.INBOUND_SECRET), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
	const signature = await crypto.subtle.sign('HMAC', key, encoder.encode([method, path, timestamp, envelope].join('\n')));

	return {
		'X-Mailroute-Timestamp': timestamp,
		'X-Mailroute-Envelope': envelope,
		'X-Mailroute-Signature': hex(signature),
		...(env.WORKER_ID ? { 'X-Mailroute-Worker': env.WORKER_ID } : {}),
		'User-Agent': 'mailroute-inbound',
	};
}

function hex(buffer: ArrayBuffer): string {
	return [...new Uint8Array(buffer)].map((b) => b.toString(16).padStart(2, '0')).join('');
}

function base64url(value: string): string {
	const binary = Array.from(new TextEncoder().encode(value), (b) => String.fromCharCode(b)).join('');
	return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function decodeEnvelope(value: string | undefined): StoredEnvelope | null {
	try {
		const bytes = Uint8Array.from(atob((value ?? '').replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
		const data = JSON.parse(new TextDecoder().decode(bytes)) as Partial<StoredEnvelope>;
		return typeof data.to === 'string' ? { from: data.from ?? '', to: data.to } : null;
	} catch {
		return null;
	}
}
