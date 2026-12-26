import apiFetch from '@wordpress/api-fetch';
import type {
	Account,
	InboxRow,
	MessageConfig,
	MessageRow,
	Paged,
	Settings,
	SettingsPatch,
	SiteStatus,
	Stats,
} from './types';

const NS = '/adsefid/v1';

const get = <T>(path: string, query: Record<string, string | number | undefined> = {}, signal?: AbortSignal) => {
	const params = new URLSearchParams();
	for (const [key, value] of Object.entries(query)) {
		if (value !== undefined && value !== '') {
			params.set(key, String(value));
		}
	}
	const qs = params.toString();
	return apiFetch<T>({
		path: `${NS}${path}${qs ? `?${qs}` : ''}`,
		signal,
	});
};

const post = <T>(path: string, data: unknown) => apiFetch<T>({ path: `${NS}${path}`, method: 'POST', data });

export const api = {
	settings: (signal?: AbortSignal) => get<Settings>('/settings', {}, signal),
	saveSettings: (patch: SettingsPatch) => post<Settings>('/settings', patch),
	account: (refresh = false, signal?: AbortSignal) =>
		get<Account>('/account', { refresh: refresh ? 1 : undefined }, signal),
	status: (signal?: AbortSignal) => get<SiteStatus>('/status', {}, signal),
	stats: (days: number, signal?: AbortSignal) => get<Stats>('/stats', { days }, signal),
	messages: (query: Record<string, string | number | undefined>, signal?: AbortSignal) =>
		get<Paged<MessageRow>>('/messages', query, signal),
	inbox: (page: number, signal?: AbortSignal) => get<Paged<InboxRow> & { unread: number }>('/inbox', { page }, signal),
	markInboxRead: () => post<{ ok: true }>('/inbox/read', {}),
	previewSend: (payload: { numbers: string; role: string }) =>
		post<{ count: number; total_found: number; truncated: boolean }>('/send', { ...payload, dry_run: true }),
	send: (payload: { numbers: string; role: string; config: MessageConfig }) =>
		post<{ queued: number; truncated?: boolean }>('/send', payload),
};

export const errorMessage = (error: unknown): string =>
	error instanceof Error
		? error.message
		: typeof error === 'object' && error !== null && 'message' in error
			? String((error as { message: unknown }).message)
			: String(error);
