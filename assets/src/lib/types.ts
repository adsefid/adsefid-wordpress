export type Channel = 'sms' | 'messenger';
export type StatusGroup = 'queued' | 'sent' | 'delivered' | 'failed';
export type Page =
	'adsefid' | 'adsefid-messages' | 'adsefid-send' | 'adsefid-inbox' | 'adsefid-templates' | 'adsefid-settings';

export interface MessageConfig {
	enabled: boolean;
	channel: Channel;
	sender: string;
	template_id: string;
	param_map: Record<string, string>;
	body: string;
	fallback_to_sms: boolean;
}

export interface Line {
	number: string;
	selector: number;
	name: string;
	enabled: boolean;
}

export interface Profile {
	id: string;
	name: string;
	messenger: string;
}

export interface Template {
	id: string;
	content: string;
	params: Record<string, string>;
	state: string;
}

export interface Account {
	name: string;
	credit: number;
	lines: Line[];
	profiles: Profile[];
	templates: Template[];
}

export interface Settings {
	has_api_key: boolean;
	has_webhook_secret: boolean;
	api_base_url: string;
	delivery_mode: 'polling' | 'webhook';
	default_sms_sender: string;
	default_messenger_profile: string;
	retention_days: number;
	delete_on_uninstall: boolean;
	modules: { woocommerce: boolean; otp: boolean; forms: boolean };
	woocommerce: {
		admin_phones: string;
		customer: Record<string, MessageConfig>;
		admin: Record<string, MessageConfig>;
	};
	otp: {
		config: MessageConfig;
		login: boolean;
		register: boolean;
		two_factor: boolean;
	};
}

/** Settings as sent to the server: secrets are only included when changed. */
export type SettingsPatch = Partial<Omit<Settings, 'has_api_key' | 'has_webhook_secret'>> & {
	api_key?: string;
	webhook_secret?: string;
	clear_api_key?: boolean;
	clear_webhook_secret?: boolean;
};

export interface SiteStatus {
	webhook_url: string;
	webhook_last_received: string | null;
	poll_last_run: string | null;
	polling_active: boolean;
	fake_gateway: boolean;
	api_base_url: { default: string; locked: boolean; current: string };
	inbox_unread: number;
	integrations: Record<'woocommerce' | 'two_factor' | 'cf7' | 'gravity' | 'elementor', boolean>;
	order_statuses: Record<string, string>;
	roles: { slug: string; name: string }[];
}

export interface DailyPoint {
	day: string;
	delivered: number;
	pending: number;
	failed: number;
}

export interface Stats {
	days: number;
	totals: {
		total: number;
		delivered: number;
		failed: number;
		pending: number;
		cost: number;
		delivery_rate: number | null;
	};
	daily: DailyPoint[];
	by_channel: Record<string, number>;
	by_module: Record<string, number>;
	top_errors: { code: number; label: string; total: number }[];
}

export interface MessageRow {
	id: number;
	channel: Channel;
	module: string;
	recipient: string;
	preview: string;
	status_group: StatusGroup;
	status_code: number;
	error: string | null;
	cost: number;
	is_fallback: boolean;
	created_at: string;
}

export interface InboxRow {
	id: number;
	sender: string;
	line: string;
	body: string;
	unread: boolean;
	received_at: string;
}

export interface Paged<T> {
	total: number;
	items: T[];
}
