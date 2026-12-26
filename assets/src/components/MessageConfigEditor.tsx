import {
	Button,
	Notice,
	__experimentalToggleGroupControlOption as Option,
	SelectControl,
	TextareaControl,
	TextControl,
	ToggleControl,
	__experimentalToggleGroupControl as ToggleGroupControl,
} from '@wordpress/components';
import { useMemo } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { Account, MessageConfig } from '../lib/types';

export const emptyConfig = (patch: Partial<MessageConfig> = {}): MessageConfig => ({
	enabled: false,
	channel: 'sms',
	sender: '',
	template_id: '',
	param_map: {},
	body: '',
	fallback_to_sms: false,
	...patch,
});

interface Props {
	value: MessageConfig;
	onChange: (next: MessageConfig) => void;
	account: Account | null;
	/** Placeholder names the caller can fill, e.g. ['order_number']. */
	placeholders: string[];
	/** Hides the message body and mode switch: used by the compose screen when only templates are wanted. */
	showFallback?: boolean;
	defaultSmsSender?: string;
}

/**
 * One editor for every notification: channel, sender, free text or template, SMS fallback.
 * @param root0
 * @param root0.value
 * @param root0.onChange
 * @param root0.account
 * @param root0.placeholders
 * @param root0.showFallback
 * @param root0.defaultSmsSender
 */
export function MessageConfigEditor({
	value,
	onChange,
	account,
	placeholders,
	showFallback = true,
	defaultSmsSender,
}: Props) {
	const set = (patch: Partial<MessageConfig>) => onChange({ ...value, ...patch });

	const senders = useMemo(() => {
		if (!account) {
			return [];
		}
		return value.channel === 'sms'
			? account.lines
					.filter((l) => l.enabled)
					.map((l) => ({
						value: `${l.number}:${l.selector}`,
						label: `${l.number} · ${l.name}`,
					}))
			: account.profiles.map((p) => ({
					value: p.id,
					label: `${p.name} (${p.messenger})`,
				}));
	}, [account, value.channel]);

	const approvedTemplates = useMemo(
		() => (account?.templates ?? []).filter((t) => t.state.toLowerCase() === 'approved'),
		[account],
	);
	const template = account?.templates.find((t) => t.id === value.template_id);
	const isTemplate = value.template_id !== '';

	const changeChannel = (channel: string) =>
		set({
			channel: channel as MessageConfig['channel'],
			sender: '',
			fallback_to_sms: false,
		});

	const insert = (name: string) => set({ body: `${value.body}{${name}}` });

	return (
		<div className="adsefid-editor">
			<ToggleGroupControl
				__nextHasNoMarginBottom
				isBlock
				label={__('Channel', 'adsefid')}
				value={value.channel}
				onChange={(v) => changeChannel(String(v))}
			>
				<Option value="sms" label={__('SMS', 'adsefid')} />
				<Option value="messenger" label={__('Messengers', 'adsefid')} />
			</ToggleGroupControl>

			<SelectControl
				__nextHasNoMarginBottom
				label={value.channel === 'sms' ? __('Sending line', 'adsefid') : __('Sender profile', 'adsefid')}
				value={value.sender}
				options={[{ value: '', label: __('Choose…', 'adsefid') }, ...senders]}
				onChange={(sender) => set({ sender })}
			/>

			<ToggleGroupControl
				__nextHasNoMarginBottom
				isBlock
				label={__('Content', 'adsefid')}
				value={isTemplate ? 'template' : 'freeform'}
				onChange={(v) =>
					set(v === 'template' ? { template_id: approvedTemplates[0]?.id ?? '' } : { template_id: '', param_map: {} })
				}
			>
				<Option value="freeform" label={__('Free text', 'adsefid')} />
				<Option value="template" label={__('Template', 'adsefid')} />
			</ToggleGroupControl>

			{isTemplate ? (
				<>
					<SelectControl
						__nextHasNoMarginBottom
						label={__('Template', 'adsefid')}
						value={value.template_id}
						options={(account?.templates ?? []).map((t) => {
							const approved = t.state.toLowerCase() === 'approved';
							return {
								value: t.id,
								disabled: !approved && t.id !== value.template_id,
								label: approved
									? `${t.id} · ${t.content.slice(0, 48)}`
									: `${t.id} (${t.state}) · ${t.content.slice(0, 40)}`,
							};
						})}
						onChange={(template_id) => set({ template_id, param_map: {} })}
						help={template?.content}
					/>
					{template && template.state.toLowerCase() !== 'approved' && (
						<Notice status="warning" isDismissible={false}>
							{__('This template hasn’t been approved yet. The message may not go through.', 'adsefid')}
						</Notice>
					)}
					{template &&
						Object.keys(template.params).map((name) => (
							<TextControl
								__nextHasNoMarginBottom
								key={name}
								label={sprintf(/* translators: %s: template parameter name */ __('Value for “%s”', 'adsefid'), name)}
								value={value.param_map[name] ?? ''}
								onChange={(text) =>
									set({
										param_map: {
											...value.param_map,
											[name]: text,
										},
									})
								}
								help={
									placeholders.length
										? sprintf(
												/* translators: %s: list of placeholders */ __('Available placeholders: %s', 'adsefid'),
												placeholders.map((p) => `{${p}}`).join(' '),
											)
										: undefined
								}
							/>
						))}
				</>
			) : (
				<>
					<TextareaControl
						__nextHasNoMarginBottom
						label={__('Message', 'adsefid')}
						value={value.body}
						rows={4}
						onChange={(body) => set({ body })}
						help={sprintf(
							/* translators: %d: number of characters */ __(
								'Character count: %d. Persian text uses Unicode.',
								'adsefid',
							),
							value.body.length,
						)}
					/>
					{placeholders.length > 0 && (
						<fieldset className="adsefid-chips">
							<legend className="screen-reader-text">{__('Insert placeholder', 'adsefid')}</legend>
							{placeholders.map((name) => (
								<Button key={name} size="small" variant="secondary" onClick={() => insert(name)}>
									{`{${name}}`}
								</Button>
							))}
						</fieldset>
					)}
				</>
			)}

			{showFallback && value.channel === 'messenger' && (
				<ToggleControl
					__nextHasNoMarginBottom
					label={__('Send by SMS if delivery via Messenger fails', 'adsefid')}
					checked={value.fallback_to_sms}
					onChange={(fallback_to_sms) => set({ fallback_to_sms })}
				/>
			)}

			{showFallback && value.channel === 'messenger' && value.fallback_to_sms && isTemplate && (
				<TextareaControl
					__nextHasNoMarginBottom
					label={__('SMS fallback text', 'adsefid')}
					value={value.body}
					rows={3}
					onChange={(body) => set({ body })}
				/>
			)}
			{showFallback && value.channel === 'messenger' && value.fallback_to_sms && defaultSmsSender === '' && (
				<Notice status="warning" isDismissible={false}>
					{__('Choose a default SMS line in General settings to use SMS fallback.', 'adsefid')}
				</Notice>
			)}
			{showFallback && value.channel === 'messenger' && value.fallback_to_sms && value.body.trim() === '' && (
				<Notice status="warning" isDismissible={false}>
					{__('Enter the text to send by SMS if Messenger fails.', 'adsefid')}
				</Notice>
			)}
		</div>
	);
}
