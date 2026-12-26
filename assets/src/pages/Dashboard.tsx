import {
	Button,
	Card,
	CardBody,
	CardHeader,
	__experimentalToggleGroupControlOption as Option,
	__experimentalToggleGroupControl as ToggleGroupControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Chart } from '../components/Chart';
import { ErrorNotice, Loading } from '../components/Loading';
import { PageHeader } from '../components/PageHeader';
import { channelLabel, moduleLabel } from '../components/StatusBadge';
import { api } from '../lib/api';
import { formatNumber, formatPercent, formatRelative } from '../lib/format';
import { useAccount, useResource } from '../lib/hooks';
import type { Settings, SiteStatus, Stats } from '../lib/types';

const LOW_CREDIT = 1000;

interface Props {
	settings: Settings;
	status: SiteStatus;
	goTo: (page: string) => void;
}

export function Dashboard({ settings, status, goTo }: Props) {
	const [days, setDays] = useState(30);
	const stats = useResource<Stats>((signal) => api.stats(days, signal), [days]);
	const account = useAccount();

	const steps = [
		{
			done: settings.has_api_key,
			label: __('Connect your Adsefid account', 'adsefid'),
			page: 'adsefid-settings',
		},
		{
			done: Boolean(settings.default_sms_sender || settings.default_messenger_profile),
			label: __('Choose a default sender', 'adsefid'),
			page: 'adsefid-settings',
		},
		{
			done: settings.delivery_mode === 'polling' || status.webhook_last_received !== null,
			label: __('Choose how to track delivery', 'adsefid'),
			page: 'adsefid-settings',
		},
		{
			done: Object.values(settings.modules).some(Boolean),
			label: __('Turn on a module', 'adsefid'),
			page: 'adsefid-settings',
		},
	];
	const remaining = steps.filter((s) => !s.done);

	return (
		<>
			<PageHeader title={__('Adsefid', 'adsefid')}>
				<ToggleGroupControl
					__nextHasNoMarginBottom
					hideLabelFromVision
					label={__('Date range', 'adsefid')}
					value={String(days)}
					onChange={(v) => setDays(Number(v))}
				>
					{[7, 30, 90].map((n) => (
						<Option
							key={n}
							value={String(n)}
							label={sprintf(/* translators: %s: number of days */ __('%s days', 'adsefid'), formatNumber(n))}
						/>
					))}
				</ToggleGroupControl>
			</PageHeader>

			{status.fake_gateway && (
				<p className="notice notice-warning inline">
					<span>{__('Development mode is on. No messages will be sent.', 'adsefid')}</span>
				</p>
			)}
			{status.api_base_url.current !== status.api_base_url.default && (
				<p className="notice notice-warning inline">
					<span>
						{sprintf(
							/* translators: %s: API URL */ __('Custom API address: %s', 'adsefid'),
							status.api_base_url.current,
						)}
					</span>
				</p>
			)}

			{remaining.length > 0 && (
				<Card className="adsefid-card">
					<CardHeader>{__('Finish setting up', 'adsefid')}</CardHeader>
					<CardBody>
						<ol className="adsefid-checklist">
							{steps.map((step) => (
								<li key={step.label} className={step.done ? 'is-done' : ''}>
									<span aria-hidden="true">{step.done ? '✓' : '○'}</span> {step.label}
									{!step.done && (
										<Button variant="link" onClick={() => goTo(step.page)}>
											{__('Open settings', 'adsefid')}
										</Button>
									)}
								</li>
							))}
						</ol>
					</CardBody>
				</Card>
			)}

			{stats.error && <ErrorNotice message={stats.error} onRetry={stats.reload} />}
			{account.error && settings.has_api_key && <ErrorNotice message={account.error} onRetry={account.reload} />}
			{stats.loading && !stats.data && <Loading />}

			{stats.data && (
				<>
					<dl className="adsefid-metrics">
						<Metric label={__('Messages', 'adsefid')} value={formatNumber(stats.data.totals.total)} />
						<Metric
							label={__('Delivery rate', 'adsefid')}
							value={formatPercent(stats.data.totals.delivery_rate)}
							hint={__('Based on messages with a final status', 'adsefid')}
						/>
						<Metric
							label={__('Failed', 'adsefid')}
							value={formatNumber(stats.data.totals.failed)}
							tone={stats.data.totals.failed > 0 ? 'bad' : undefined}
						/>
						<Metric
							label={__('Total cost', 'adsefid')}
							value={formatNumber(stats.data.totals.cost, {
								maximumFractionDigits: 0,
							})}
							hint={__('credits', 'adsefid')}
						/>
						<Metric
							label={__('Remaining credit', 'adsefid')}
							value={
								account.data
									? formatNumber(account.data.credit, {
											maximumFractionDigits: 0,
										})
									: '–'
							}
							tone={account.data && account.data.credit < LOW_CREDIT ? 'bad' : 'credit'}
							hint={
								account.data && account.data.credit < LOW_CREDIT
									? __('Low credit', 'adsefid')
									: __('credits', 'adsefid')
							}
						/>
					</dl>

					<div className="adsefid-grid">
						<Card className="adsefid-card">
							<CardHeader>{__('Daily message count', 'adsefid')}</CardHeader>
							<CardBody>
								{stats.data.totals.total === 0 ? <EmptyState goTo={goTo} /> : <Chart data={stats.data.daily} />}
							</CardBody>
						</Card>

						<div className="adsefid-side">
							<Card className="adsefid-card">
								<CardHeader>{__('Messages by source', 'adsefid')}</CardHeader>
								<CardBody>
									<Breakdown
										rows={Object.entries(stats.data.by_module).map(([k, v]) => [moduleLabel(k), v])}
										total={stats.data.totals.total}
									/>
									<Breakdown
										rows={Object.entries(stats.data.by_channel).map(([k, v]) => [channelLabel(k), v])}
										total={stats.data.totals.total}
									/>
								</CardBody>
							</Card>
							<Card className="adsefid-card">
								<CardHeader>{__('Reasons for failed deliveries', 'adsefid')}</CardHeader>
								<CardBody>
									{stats.data.top_errors.length === 0 ? (
										<p className="description">{__('No messages failed in this period.', 'adsefid')}</p>
									) : (
										<ul className="adsefid-list">
											{stats.data.top_errors.map((e) => (
												<li key={e.code}>
													<span>{e.label}</span>
													<strong>{formatNumber(e.total)}</strong>
												</li>
											))}
										</ul>
									)}
								</CardBody>
							</Card>
							<Card className="adsefid-card">
								<CardHeader>{__('Delivery tracking', 'adsefid')}</CardHeader>
								<CardBody>
									<p>
										{settings.delivery_mode === 'webhook'
											? !settings.has_webhook_secret
												? __('Enter the webhook signing secret to receive delivery updates.', 'adsefid')
												: status.webhook_last_received
													? sprintf(
															/* translators: %s: relative time such as "2 hours ago" */ __(
																'Last webhook received %s.',
																'adsefid',
															),
															formatRelative(status.webhook_last_received),
														)
													: __('Webhook tracking is on. No updates have arrived yet.', 'adsefid')
											: !status.polling_active
												? __('Connect your account to check delivery status.', 'adsefid')
												: status.poll_last_run
													? sprintf(
															/* translators: %s: relative time such as "2 minutes ago" */ __(
																'Checking delivery status every 5 minutes. Last check: %s.',
																'adsefid',
															),
															formatRelative(status.poll_last_run),
														)
													: __('Checking delivery status every 5 minutes.', 'adsefid')}
									</p>
								</CardBody>
							</Card>
						</div>
					</div>
				</>
			)}
		</>
	);
}

function Metric({
	label,
	value,
	hint,
	tone,
}: {
	label: string;
	value: string;
	hint?: string;
	tone?: 'bad' | 'credit';
}) {
	return (
		<div className={`adsefid-metric${tone ? ` adsefid-metric--${tone}` : ''}`}>
			<dt>{label}</dt>
			<dd>{value}</dd>
			{hint && <small>{hint}</small>}
		</div>
	);
}

function Breakdown({ rows, total }: { rows: [string, number][]; total: number }) {
	return (
		<ul className="adsefid-bars">
			{rows.map(([label, count]) => (
				<li key={label}>
					<span>{label}</span>
					<span className="adsefid-bars__track" aria-hidden="true">
						<span
							style={{
								inlineSize: `${total ? (count / total) * 100 : 0}%`,
							}}
						/>
					</span>
					<strong>{formatNumber(count)}</strong>
				</li>
			))}
		</ul>
	);
}

function EmptyState({ goTo }: { goTo: (page: string) => void }) {
	return (
		<div className="adsefid-empty">
			<p>{__('No messages in this period.', 'adsefid')}</p>
			<Button variant="primary" onClick={() => goTo('adsefid-send')}>
				{__('Send a test message', 'adsefid')}
			</Button>
		</div>
	);
}
