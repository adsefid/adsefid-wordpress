import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Notice,
	PanelBody,
	SelectControl,
	TabPanel,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { emptyConfig, MessageConfigEditor } from '../components/MessageConfigEditor';
import { PageHeader } from '../components/PageHeader';
import { api, errorMessage } from '../lib/api';
import { useAccount } from '../lib/hooks';
import type { Account, MessageConfig, SettingsPatch, Settings as SettingsType, SiteStatus } from '../lib/types';

interface Props {
	settings: SettingsType;
	status: SiteStatus;
	onSaved: (settings: SettingsType) => void;
}

const ORDER_PLACEHOLDERS = [
	'order_number',
	'order_total',
	'order_status',
	'order_date',
	'customer_name',
	'first_name',
	'payment_method',
	'site_name',
];

export function Settings({ settings, status, onSaved }: Props) {
	const [draft, setDraft] = useState<SettingsType>(settings);
	const [apiKey, setApiKey] = useState('');
	const [webhookSecret, setWebhookSecret] = useState('');
	const [clearApiKey, setClearApiKey] = useState(false);
	const [clearWebhookSecret, setClearWebhookSecret] = useState(false);
	const [retentionInput, setRetentionInput] = useState(String(settings.retention_days));
	const [busy, setBusy] = useState(false);
	const [notice, setNotice] = useState<{
		ok: boolean;
		text: string;
	} | null>(null);
	const account = useAccount();

	const update = (patch: Partial<SettingsType>) => setDraft((d) => ({ ...d, ...patch }));

	const save = async () => {
		setBusy(true);
		setNotice(null);
		const parsedRetention = Number.parseInt(retentionInput, 10);
		const patch: SettingsPatch = {
			...draft,
			retention_days: Number.isFinite(parsedRetention) ? parsedRetention : draft.retention_days,
		};
		delete (patch as Partial<SettingsType>).has_api_key;
		delete (patch as Partial<SettingsType>).has_webhook_secret;
		if (clearApiKey) {
			patch.clear_api_key = true;
		} else if (apiKey) {
			patch.api_key = apiKey;
		}
		if (clearWebhookSecret) {
			patch.clear_webhook_secret = true;
		} else if (webhookSecret) {
			patch.webhook_secret = webhookSecret;
		}
		try {
			const saved = await api.saveSettings(patch);
			setApiKey('');
			setWebhookSecret('');
			setClearApiKey(false);
			setClearWebhookSecret(false);
			setDraft(saved);
			setRetentionInput(String(saved.retention_days));
			onSaved(saved);
			account.reload();
			setNotice({ ok: true, text: __('Settings saved.', 'adsefid') });
		} catch (e) {
			setNotice({ ok: false, text: errorMessage(e) });
		} finally {
			setBusy(false);
		}
	};

	const tabs = [
		{ name: 'general', title: __('General', 'adsefid') },
		{ name: 'woocommerce', title: __('WooCommerce', 'adsefid') },
		{ name: 'otp', title: __('Login & OTP', 'adsefid') },
		{ name: 'forms', title: __('Forms', 'adsefid') },
	];

	return (
		<>
			<PageHeader title={__('Settings', 'adsefid')}>
				<Button variant="primary" isBusy={busy} disabled={busy} onClick={save}>
					{__('Save changes', 'adsefid')}
				</Button>
			</PageHeader>
			{notice && (
				<Notice status={notice.ok ? 'success' : 'error'} onRemove={() => setNotice(null)}>
					{notice.text}
				</Notice>
			)}
			<TabPanel tabs={tabs}>
				{(tab) => (
					<div className="adsefid-form">
						{tab.name === 'general' && (
							<General
								draft={draft}
								update={update}
								status={status}
								account={account.data}
								accountError={account.error}
								apiKey={apiKey}
								setApiKey={(v) => {
									setApiKey(v);
									if (v) {
										setClearApiKey(false);
									}
								}}
								clearApiKey={clearApiKey}
								setClearApiKey={setClearApiKey}
								webhookSecret={webhookSecret}
								setWebhookSecret={(v) => {
									setWebhookSecret(v);
									if (v) {
										setClearWebhookSecret(false);
									}
								}}
								clearWebhookSecret={clearWebhookSecret}
								setClearWebhookSecret={setClearWebhookSecret}
								retentionInput={retentionInput}
								setRetentionInput={setRetentionInput}
							/>
						)}
						{tab.name === 'woocommerce' && (
							<WooCommerce draft={draft} update={update} status={status} account={account.data} />
						)}
						{tab.name === 'otp' && <Otp draft={draft} update={update} status={status} account={account.data} />}
						{tab.name === 'forms' && <Forms draft={draft} update={update} status={status} />}
					</div>
				)}
			</TabPanel>
		</>
	);
}

interface TabProps {
	draft: SettingsType;
	update: (patch: Partial<SettingsType>) => void;
	status: SiteStatus;
	account?: Account | null;
}

function Copyable({ text, label }: { text: string; label: string }) {
	const [copied, setCopied] = useState(false);
	useEffect(() => {
		if (!copied) {
			return;
		}
		const t = window.setTimeout(() => setCopied(false), 2000);
		return () => window.clearTimeout(t);
	}, [copied]);
	const ref = useCopyToClipboard(text, () => setCopied(true));
	return (
		<Button ref={ref} variant="secondary" size="compact">
			{copied ? __('Copied', 'adsefid') : label}
		</Button>
	);
}

function General({
	draft,
	update,
	status,
	account,
	accountError,
	apiKey,
	setApiKey,
	clearApiKey,
	setClearApiKey,
	webhookSecret,
	setWebhookSecret,
	clearWebhookSecret,
	setClearWebhookSecret,
	retentionInput,
	setRetentionInput,
}: TabProps & {
	accountError: string | null;
	apiKey: string;
	setApiKey: (v: string) => void;
	clearApiKey: boolean;
	setClearApiKey: (v: boolean) => void;
	webhookSecret: string;
	setWebhookSecret: (v: string) => void;
	clearWebhookSecret: boolean;
	setClearWebhookSecret: (v: boolean) => void;
	retentionInput: string;
	setRetentionInput: (v: string) => void;
}) {
	const lines = (account?.lines ?? [])
		.filter((l) => l.enabled)
		.map((l) => ({
			value: `${l.number}:${l.selector}`,
			label: `${l.number} · ${l.name}`,
		}));
	const profiles = (account?.profiles ?? []).map((p) => ({
		value: p.id,
		label: `${p.name} (${p.messenger})`,
	}));

	return (
		<>
			<Card className="adsefid-card">
				<CardHeader>{__('Account', 'adsefid')}</CardHeader>
				<CardBody>
					<TextControl
						__nextHasNoMarginBottom
						type="password"
						autoComplete="off"
						dir="ltr"
						label={__('API key', 'adsefid')}
						value={apiKey}
						placeholder={draft.has_api_key ? '••••••••••••' : ''}
						onChange={setApiKey}
						help={
							clearApiKey ? (
								__('Saving changes will remove the API key.', 'adsefid')
							) : draft.has_api_key ? (
								<>
									{__('Leave this field blank to keep your saved key.', 'adsefid')}{' '}
									<Button variant="link" isDestructive onClick={() => setClearApiKey(true)}>
										{__('Clear key', 'adsefid')}
									</Button>
								</>
							) : (
								<ExternalLink href="https://adsefid.com">
									{__('Get your key from the Adsefid panel', 'adsefid')}
								</ExternalLink>
							)
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						type="url"
						dir="ltr"
						label={__('API address', 'adsefid')}
						value={status.api_base_url.locked ? status.api_base_url.current : draft.api_base_url}
						placeholder={status.api_base_url.default}
						disabled={status.api_base_url.locked}
						onChange={(v) => update({ api_base_url: v })}
						help={
							status.api_base_url.locked
								? __('ADSEFID_API_BASE_URL in wp-config.php sets this address.', 'adsefid')
								: __('Leave blank to use the default address. Only change it to test a staging service.', 'adsefid')
						}
					/>
					{accountError && draft.has_api_key && (
						<Notice status="error" isDismissible={false}>
							{accountError}
						</Notice>
					)}
					{account && (
						<Notice status="success" isDismissible={false}>
							{sprintf(/* translators: %s: account name */ __('Connected account: %s', 'adsefid'), account.name)}
						</Notice>
					)}
				</CardBody>
			</Card>

			<Card className="adsefid-card">
				<CardHeader>{__('Default senders', 'adsefid')}</CardHeader>
				<CardBody>
					<SelectControl
						__nextHasNoMarginBottom
						label={__('SMS line', 'adsefid')}
						value={draft.default_sms_sender}
						options={[{ value: '', label: __('Choose…', 'adsefid') }, ...lines]}
						onChange={(v) => update({ default_sms_sender: v })}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={__('Messenger profile', 'adsefid')}
						value={draft.default_messenger_profile}
						options={[{ value: '', label: __('Choose…', 'adsefid') }, ...profiles]}
						onChange={(v) => update({ default_messenger_profile: v })}
						help={__(
							'Manual sends and AI agents use these defaults. Choose a sender separately for each notification.',
							'adsefid',
						)}
					/>
				</CardBody>
			</Card>

			<Card className="adsefid-card">
				<CardHeader>{__('Delivery tracking', 'adsefid')}</CardHeader>
				<CardBody>
					<SelectControl
						__nextHasNoMarginBottom
						label={__('How should Adsefid track delivery?', 'adsefid')}
						value={draft.delivery_mode}
						options={[
							{
								value: 'polling',
								label: __('Check every 5 minutes', 'adsefid'),
							},
							{
								value: 'webhook',
								label: __('Webhook (instant updates, requires a publicly accessible site)', 'adsefid'),
							},
						]}
						onChange={(v) =>
							update({
								delivery_mode: v as SettingsType['delivery_mode'],
							})
						}
					/>
					{draft.delivery_mode === 'webhook' && (
						<>
							<TextControl
								__nextHasNoMarginBottom
								readOnly
								onChange={() => undefined}
								dir="ltr"
								label={__('Webhook URL', 'adsefid')}
								value={status.webhook_url}
								help={__(
									'Paste this URL into the Adsefid panel. Then copy the signing secret from the panel into the field below.',
									'adsefid',
								)}
							/>
							<Copyable text={status.webhook_url} label={__('Copy URL', 'adsefid')} />
							<TextControl
								__nextHasNoMarginBottom
								type="password"
								autoComplete="off"
								dir="ltr"
								label={__('Webhook signing secret', 'adsefid')}
								value={webhookSecret}
								placeholder={draft.has_webhook_secret && !clearWebhookSecret ? '••••••••••••' : ''}
								onChange={setWebhookSecret}
								help={
									clearWebhookSecret ? (
										__('Saving changes will remove the webhook signing secret.', 'adsefid')
									) : draft.has_webhook_secret ? (
										<Button variant="link" isDestructive onClick={() => setClearWebhookSecret(true)}>
											{__('Clear secret', 'adsefid')}
										</Button>
									) : undefined
								}
							/>
						</>
					)}
				</CardBody>
			</Card>

			<Card className="adsefid-card">
				<CardHeader>{__('Modules', 'adsefid')}</CardHeader>
				<CardBody>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('WooCommerce order messages', 'adsefid')}
						help={
							status.integrations.woocommerce
								? undefined
								: __('Install and activate WooCommerce to send order messages.', 'adsefid')
						}
						checked={draft.modules.woocommerce}
						onChange={(v) =>
							update({
								modules: { ...draft.modules, woocommerce: v },
							})
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Mobile login, OTP and 2FA', 'adsefid')}
						checked={draft.modules.otp}
						onChange={(v) => update({ modules: { ...draft.modules, otp: v } })}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Form alerts', 'adsefid')}
						checked={draft.modules.forms}
						onChange={(v) =>
							update({
								modules: { ...draft.modules, forms: v },
							})
						}
					/>
				</CardBody>
			</Card>

			<Card className="adsefid-card">
				<CardHeader>{__('Data', 'adsefid')}</CardHeader>
				<CardBody>
					<TextControl
						__nextHasNoMarginBottom
						type="number"
						min={7}
						max={730}
						label={__('Days to keep the message log', 'adsefid')}
						value={retentionInput}
						onChange={setRetentionInput}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Delete all plugin data when I uninstall Adsefid', 'adsefid')}
						checked={draft.delete_on_uninstall}
						onChange={(v) => update({ delete_on_uninstall: v })}
					/>
				</CardBody>
			</Card>
		</>
	);
}

function WooCommerce({ draft, update, status, account }: TabProps) {
	if (!status.integrations.woocommerce) {
		return (
			<Notice status="info" isDismissible={false}>
				{__('WooCommerce is not active. Install and activate it to send order messages.', 'adsefid')}
			</Notice>
		);
	}
	const setConfig = (audience: 'customer' | 'admin', statusKey: string, config: MessageConfig) =>
		update({
			woocommerce: {
				...draft.woocommerce,
				[audience]: {
					...draft.woocommerce[audience],
					[statusKey]: config,
				},
			},
		});

	return (
		<>
			<Card className="adsefid-card">
				<CardBody>
					<TextControl
						__nextHasNoMarginBottom
						dir="ltr"
						label={__('Shop admin mobile numbers', 'adsefid')}
						help={__('Separate numbers with commas. These numbers receive shop admin notifications.', 'adsefid')}
						value={draft.woocommerce.admin_phones}
						onChange={(v) =>
							update({
								woocommerce: {
									...draft.woocommerce,
									admin_phones: v,
								},
							})
						}
					/>
				</CardBody>
			</Card>
			<p className="description">
				{__(
					'Choose which order statuses trigger a message. Customer messages go to the billing phone number.',
					'adsefid',
				)}
			</p>
			{Object.entries(status.order_statuses).map(([key, label]) => (
				<PanelBody key={key} title={label} initialOpen={false} className="adsefid-panel">
					{(['customer', 'admin'] as const).map((audience) => {
						const config = draft.woocommerce[audience][key] ?? emptyConfig();
						return (
							<div key={audience} className="adsefid-audience">
								<ToggleControl
									__nextHasNoMarginBottom
									label={
										audience === 'customer'
											? __('Message the customer', 'adsefid')
											: __('Message the shop admin', 'adsefid')
									}
									checked={config.enabled}
									onChange={(enabled) =>
										setConfig(audience, key, {
											...config,
											enabled,
										})
									}
								/>
								{config.enabled && (
									<MessageConfigEditor
										value={config}
										onChange={(c) => setConfig(audience, key, c)}
										account={account ?? null}
										placeholders={ORDER_PLACEHOLDERS}
										defaultSmsSender={draft.default_sms_sender}
									/>
								)}
							</div>
						);
					})}
				</PanelBody>
			))}
		</>
	);
}

function Otp({ draft, update, status, account }: TabProps) {
	const otp = draft.otp;
	const set = (patch: Partial<SettingsType['otp']>) => update({ otp: { ...otp, ...patch } });

	return (
		<>
			<Card className="adsefid-card">
				<CardHeader>{__('Login options', 'adsefid')}</CardHeader>
				<CardBody>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Log in with a verification code', 'adsefid')}
						help={__(
							'Adds “Log in with your mobile number” to the WordPress login page and WooCommerce My Account. On other pages, use the [adsefid_login] shortcode or the Mobile login block.',
							'adsefid',
						)}
						checked={otp.login}
						onChange={(login) => set({ login })}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Create accounts for new mobile numbers', 'adsefid')}
						help={__(
							'If the number isn’t linked to an account, Adsefid creates one after the visitor verifies the code.',
							'adsefid',
						)}
						checked={otp.register}
						onChange={(register) => set({ register })}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Two-factor authentication with a code after the password', 'adsefid')}
						help={
							status.integrations.two_factor
								? __('Adds mobile verification codes to the Two Factor plugin.', 'adsefid')
								: __('Only users with a verified mobile number need a code.', 'adsefid')
						}
						checked={otp.two_factor}
						onChange={(two_factor) => set({ two_factor })}
					/>
				</CardBody>
			</Card>
			<Card className="adsefid-card">
				<CardHeader>{__('Verification message', 'adsefid')}</CardHeader>
				<CardBody>
					<ToggleControl
						__nextHasNoMarginBottom
						label={__('Send verification codes', 'adsefid')}
						checked={otp.config.enabled}
						onChange={(enabled) => set({ config: { ...otp.config, enabled } })}
					/>
					<Notice status="info" isDismissible={false}>
						{__(
							'Choose a template with a “code” parameter. Set its value to {code}. Mobile operators often block codes sent as free text.',
							'adsefid',
						)}
					</Notice>
					<MessageConfigEditor
						value={otp.config}
						onChange={(config) => set({ config })}
						account={account ?? null}
						placeholders={['code', 'site_name']}
						defaultSmsSender={draft.default_sms_sender}
					/>
					{!otp.config.template_id && otp.config.enabled && (
						<Notice status="warning" isDismissible={false}>
							{__('Codes sent as free text may not arrive. Choose a template.', 'adsefid')}
						</Notice>
					)}
				</CardBody>
			</Card>
		</>
	);
}

function Forms({ status }: Pick<TabProps, 'draft' | 'update' | 'status'>) {
	const rows: [keyof SiteStatus['integrations'], string, string][] = [
		['cf7', 'Contact Form 7', __('Open the form and select the Adsefid tab.', 'adsefid')],
		['gravity', 'Gravity Forms', __('In Form Settings, select Adsefid and add a feed.', 'adsefid')],
		['elementor', 'Elementor Pro Forms', __('In the form widget, add “Adsefid” to Actions After Submit.', 'adsefid')],
	];
	return (
		<Card className="adsefid-card">
			<CardHeader>{__('Form plugins', 'adsefid')}</CardHeader>
			<CardBody>
				<p className="description">
					{__(
						'To notify the admin and the person who submitted the form, set up alerts in your form plugin.',
						'adsefid',
					)}
				</p>
				<ul className="adsefid-list">
					{rows.map(([key, name, how]) => (
						<li key={key}>
							<span>
								<strong>{name}</strong>
								<br />
								<small>{status.integrations[key] ? how : __('Not installed', 'adsefid')}</small>
							</span>
							<span className={`adsefid-badge adsefid-badge--${status.integrations[key] ? 'delivered' : 'queued'}`}>
								{status.integrations[key] ? __('Ready', 'adsefid') : __('Inactive', 'adsefid')}
							</span>
						</li>
					))}
				</ul>
			</CardBody>
		</Card>
	);
}
