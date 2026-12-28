import { createExecutionContext, createScheduledController, waitOnExecutionContext } from 'cloudflare:test';
import { env as testEnv } from 'cloudflare:workers';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import addresses from '../../../tests/Fixtures/inbound/addresses.json';
import worker, { type Env, normalizeAddress } from '../src/index';

const env = testEnv as unknown as Env;
const RAW = 'From: a@contoh.test\r\nTo: info@uns.test\r\nSubject: Halo\r\n\r\nIsi email\r\n';
const MINUTE = 60_000;
const DAY = 24 * 60 * MINUTE;

interface Call {
	method: string;
	path: string;
	headers: Headers;
	body: string;
}

let calls: Call[];
/** What mailroute answers. Throw to play dead. */
let mailroute: { mailboxes: () => Response; email: (call: Call) => Response };

beforeEach(async () => {
	const { objects } = await env.INBOUND.list();
	await Promise.all(objects.map((o) => env.INBOUND.delete(o.key)));

	calls = [];
	mailroute = {
		mailboxes: () => Response.json({ mailboxes: ['info@uns.test'] }),
		email: () => new Response(null, { status: 202 }),
	};
	vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
		const request = new Request(input as RequestInfo, init as RequestInit);
		const call = { method: request.method, path: new URL(request.url).pathname, headers: request.headers, body: new TextDecoder().decode(await request.arrayBuffer()) };
		calls.push(call);
		return call.path === '/inbound/mailboxes' ? mailroute.mailboxes() : mailroute.email(call);
	});
	for (const level of ['error', 'warn'] as const) {
		vi.spyOn(console, level).mockImplementation(() => {});
	}
});

afterEach(() => vi.restoreAllMocks());

function dead(): Response {
	throw new Error('connection refused');
}

function message(to = 'info@uns.test', raw = RAW) {
	const bytes = new TextEncoder().encode(raw);
	return {
		from: 'a@contoh.test',
		to,
		headers: new Headers(),
		raw: new Response(bytes).body!,
		rawSize: bytes.length,
		canBeForwarded: true,
		setReject: vi.fn(),
		forward: vi.fn(),
		reply: vi.fn(),
	};
}

async function receive(m = message(), e: Env = env) {
	const ctx = createExecutionContext();
	await worker.email(m as unknown as ForwardableEmailMessage, e, ctx);
	await waitOnExecutionContext(ctx);
	return m;
}

const runCron = () => worker.scheduled(createScheduledController(), env);

async function keys(prefix: string): Promise<string[]> {
	return (await env.INBOUND.list({ prefix })).objects.map((o) => o.key);
}

/** An email stored `age` ms ago that mailroute has not taken yet. */
async function stored(age: number, prefix = 'pending/'): Promise<string> {
	const key = `${prefix}${new Date(Date.now() - age).toISOString()}-${crypto.randomUUID()}.eml`;
	await env.INBOUND.put(key, RAW, { customMetadata: { envelope: btoa(JSON.stringify({ from: 'a@contoh.test', to: 'info@uns.test' })) } });
	return key;
}

function envelopeOf(call: Call) {
	return JSON.parse(atob(call.headers.get('X-Mailroute-Envelope')!.replace(/-/g, '+').replace(/_/g, '/')));
}

async function hmac(text: string): Promise<string> {
	const encoder = new TextEncoder();
	const key = await crypto.subtle.importKey('raw', encoder.encode('test-secret'), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
	const bytes = new Uint8Array(await crypto.subtle.sign('HMAC', key, encoder.encode(text)));
	return [...bytes].map((b) => b.toString(16).padStart(2, '0')).join('');
}

const deliveries = () => calls.filter((c) => c.path === '/inbound/email');

describe('receiving', () => {
	it('stores, delivers and then deletes the email', async () => {
		await receive();

		const [call] = deliveries();
		expect(call.body).toBe(RAW);
		expect(envelopeOf(call)).toMatchObject({ from: 'a@contoh.test', to: 'info@uns.test', size: RAW.length });
		expect(envelopeOf(call).md5).toMatch(/^[0-9a-f]{32}$/);
		expect(envelopeOf(call).delivery_id).toMatch(/^[0-9a-f-]{36}$/);
		expect(Date.parse(envelopeOf(call).received_at)).toBeGreaterThan(Date.now() - MINUTE);
		expect(await keys('')).toEqual([]);
	});

	it('signs method, path, time and envelope', async () => {
		await receive();

		const { headers } = deliveries()[0];
		const signed = ['POST', '/inbound/email', headers.get('X-Mailroute-Timestamp'), headers.get('X-Mailroute-Envelope')].join('\n');
		expect(headers.get('X-Mailroute-Signature')).toBe(await hmac(signed));
	});

	it('lets a storage failure escape so the sender tries again', async () => {
		const broken = { ...env, INBOUND: { get: env.INBOUND.get.bind(env.INBOUND), put: () => Promise.reject(new Error('R2 down')) } } as unknown as Env;
		const m = message();

		await expect(receive(m, broken)).rejects.toThrow();
		expect(m.setReject).not.toHaveBeenCalled();
	});

	it('refuses unknown recipients only when mailroute says so', async () => {
		expect((await receive(message('tidakada@uns.test'))).setReject).toHaveBeenCalledWith('Unknown recipient');
		expect(await keys('pending/')).toEqual([]);

		mailroute.mailboxes = dead;
		mailroute.email = dead;
		expect((await receive(message('mungkin@uns.test'))).setReject).not.toHaveBeenCalled();
		expect(await keys('pending/')).toHaveLength(1);
	});

	it('uses the cached list, and asks again for a mailbox that is not in it', async () => {
		await env.INBOUND.put('config/mailboxes.json', '["info@uns.test"]');
		await receive(message('INFO+tag@uns.test'));
		expect(calls.some((c) => c.path === '/inbound/mailboxes')).toBe(false);

		mailroute.mailboxes = () => Response.json({ mailboxes: ['info@uns.test', 'baru@uns.test'] });
		expect((await receive(message('baru@uns.test'))).setReject).not.toHaveBeenCalled();
	});

	it('keeps the email when mailroute is down', async () => {
		mailroute.email = dead;
		await receive();
		expect(await keys('pending/')).toHaveLength(1);
	});
});

describe('answers from mailroute', () => {
	it.each([
		[200, 0, 0],
		[202, 0, 0],
		[302, 1, 0],
		[401, 1, 0],
		[403, 1, 0],
		[404, 0, 1],
		[413, 0, 1],
		[422, 0, 1],
		[429, 1, 0],
		[500, 1, 0],
		[503, 1, 0],
	])('%i leaves %i pending and %i failed', async (status, pending, failed) => {
		mailroute.email = () => new Response(null, { status });
		await receive();
		expect([(await keys('pending/')).length, (await keys('failed/')).length]).toEqual([pending, failed]);
	});
});

describe('cron', () => {
	it('delivers what is waiting, with the original time and id', async () => {
		const key = await stored(10 * MINUTE);
		await runCron();

		const envelope = envelopeOf(deliveries()[0]);
		expect(key).toBe(`pending/${envelope.received_at}-${envelope.delivery_id}.eml`);
		expect(await keys('pending/')).toEqual([]);
		expect(await (await env.INBOUND.get('config/mailboxes.json'))!.json()).toEqual(['info@uns.test']);
	});

	it('leaves young emails to the direct delivery', async () => {
		await stored(MINUTE);
		await runCron();
		expect(deliveries()).toHaveLength(0);
	});

	it('takes the 10 oldest and the 5 newest', async () => {
		mailroute.email = () => new Response(null, { status: 500 });
		const all = [];
		for (let i = 20; i > 0; i--) {
			all.push(await stored((i + 5) * MINUTE));
		}
		await runCron();

		const tried = deliveries().map((c) => envelopeOf(c).delivery_id);
		expect(tried).toEqual([...all.slice(0, 10), ...all.slice(-5)].map((k) => k.slice(-40, -4)));
	});

	it('stops the round when mailroute is unreachable', async () => {
		mailroute.email = () => new Response(null, { status: 502 });
		await stored(10 * MINUTE);
		await stored(9 * MINUTE);
		await runCron();
		expect(deliveries()).toHaveLength(1);
		expect(await keys('pending/')).toHaveLength(2);
	});

	it('sets emails aside after 7 days, but only when they still fail', async () => {
		await stored(8 * DAY);
		await runCron();
		expect(await keys('failed/')).toEqual([]);

		mailroute.email = () => new Response(null, { status: 500 });
		await stored(8 * DAY);
		await runCron();
		expect(await keys('failed/')).toHaveLength(1);
		expect(await keys('pending/')).toEqual([]);
	});

	it('reports what is stored, over more than one page of the list', async () => {
		mailroute.email = () => new Response(null, { status: 500 });
		await stored(MINUTE);
		await stored(10 * MINUTE);
		await stored(20 * MINUTE);
		await stored(DAY, 'failed/');
		const list = env.INBOUND.list.bind(env.INBOUND);
		const paged = { ...env, INBOUND: new Proxy(env.INBOUND, {
			get(bucket, name) {
				if (name === 'list') {
					return (options: R2ListOptions) => list({ ...options, limit: 1 });
				}
				const value = Reflect.get(bucket, name);
				return typeof value === 'function' ? value.bind(bucket) : value;
			},
		}) } as Env;
		await worker.scheduled(createScheduledController(), paged);

		const [call] = calls.filter((c) => c.path === '/inbound/mailboxes');
		const report = envelopeOf(call);
		expect(report).toMatchObject({ pending: 2, failed: 1 });
		expect(report.oldest_age).toBeGreaterThanOrEqual(20 * 60);
		expect(report.oldest_age).toBeLessThan(20 * 60 + 30);

		const { headers } = call;
		const signed = ['GET', '/inbound/mailboxes', headers.get('X-Mailroute-Timestamp'), headers.get('X-Mailroute-Envelope')].join('\n');
		expect(headers.get('X-Mailroute-Signature')).toBe(await hmac(signed));
	});

	it('sends its ID with every request when it has one', async () => {
		const own = { ...env, WORKER_ID: 'wk_abcdefghijklmnop' } as Env;
		await receive(message(), own);
		await worker.scheduled(createScheduledController(), own);
		expect(new Set(calls.map((c) => c.path))).toEqual(new Set(['/inbound/mailboxes', '/inbound/email']));
		expect(calls.every((c) => c.headers.get('X-Mailroute-Worker') === 'wk_abcdefghijklmnop')).toBe(true);
	});

	it('sends no ID header without one, or with an empty one', async () => {
		await receive();
		await receive(message(), { ...env, WORKER_ID: '' } as Env);
		expect(deliveries()).toHaveLength(2);
		expect(calls.some((c) => c.headers.has('X-Mailroute-Worker'))).toBe(false);
	});

	it('reports zeros when nothing is stored', async () => {
		await runCron();
		expect(envelopeOf(calls[0])).toEqual({ pending: 0, oldest_age: 0, failed: 0 });
	});

	it('still refreshes and retries when counting fails', async () => {
		await stored(10 * MINUTE);
		const list = env.INBOUND.list.bind(env.INBOUND);
		let first = true;
		const flaky = { ...env, INBOUND: new Proxy(env.INBOUND, {
			get(bucket, name) {
				if (name === 'list' && first) {
					first = false;
					return () => Promise.reject(new Error('R2 down'));
				}
				const value = name === 'list' ? list : Reflect.get(bucket, name);
				return typeof value === 'function' ? value.bind(bucket) : value;
			},
		}) } as Env;
		await worker.scheduled(createScheduledController(), flaky);

		expect(calls.find((c) => c.path === '/inbound/mailboxes')!.headers.get('X-Mailroute-Envelope')).toBe('');
		expect(await env.INBOUND.head('config/mailboxes.json')).not.toBeNull();
		expect(deliveries()).toHaveLength(1);
	});

	it('sends no report with a lookup for an arriving email', async () => {
		await stored(DAY, 'failed/');
		await receive(message('tidakada@uns.test'));
		expect(calls.map((c) => [c.path, c.headers.get('X-Mailroute-Envelope')])).toEqual([['/inbound/mailboxes', '']]);
	});

	it('sends failed emails around again when asked', async () => {
		await stored(DAY, 'failed/');
		await runCron();
		expect(await keys('failed/')).toHaveLength(1);

		await env.INBOUND.put('config/requeue', '');
		await runCron();
		expect(await keys('failed/')).toEqual([]);
		expect(deliveries()).toHaveLength(1);
		expect(await env.INBOUND.head('config/requeue')).toBeNull();
	});
});

it.each(addresses as [string, string][])('normalises %j like mailroute', (input, expected) => {
	expect(normalizeAddress(input)).toBe(expected);
});
