import { Button, Card, CardBody, Notice, SelectControl, TextareaControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ErrorNotice, Loading } from '../components/Loading';
import { emptyConfig, MessageConfigEditor } from '../components/MessageConfigEditor';
import { PageHeader } from '../components/PageHeader';
import { api, errorMessage } from '../lib/api';
import { useAccount } from '../lib/hooks';
import type { MessageConfig, Settings, SiteStatus } from '../lib/types';

export function Send({ settings, status }: { settings: Settings; status: SiteStatus }) {
	const account = useAccount();
	const [numbers, setNumbers] = useState('');
	const [role, setRole] = useState('');
	const [config, setConfig] = useState<MessageConfig>(() => emptyConfig({ sender: settings.default_sms_sender }));
	const [busy, setBusy] = useState(false);
	const [result, setResult] = useState<{
		ok: boolean;
		text: string;
	} | null>(null);

	const submit = async () => {
		setBusy(true);
		setResult(null);
		try {
			const preview = await api.previewSend({ numbers, role });
			if (preview.count === 0) {
				setResult({ ok: false, text: __('No valid mobile numbers found.', 'adsefid') });
				return;
			}
			if (role || preview.count > 10) {
				const msg = preview.truncated
					? sprintf(
							/* translators: 1: queued count, 2: total found */ __(
								'Found %2$d recipients. Send this message to the first %1$d only?',
								'adsefid',
							),
							preview.count,
							preview.total_found,
						)
					: sprintf(
							/* translators: %d: recipient count */ __('Send this message? Recipients: %d', 'adsefid'),
							preview.count,
						);
				if (!window.confirm(msg)) {
					return;
				}
			}
			const { queued, truncated } = await api.send({ numbers, role, config });
			setResult({
				ok: true,
				text: truncated
					? sprintf(
							/* translators: %d: number of messages */ __(
								'Recipient limit reached. Messages queued: %d. Track delivery in Messages.',
								'adsefid',
							),
							queued,
						)
					: sprintf(
							/* translators: %d: number of messages */ __(
								'Messages queued: %d. Track delivery in Messages.',
								'adsefid',
							),
							queued,
						),
			});
		} catch (e) {
			setResult({ ok: false, text: errorMessage(e) });
		} finally {
			setBusy(false);
		}
	};

	return (
		<>
			<PageHeader title={__('Send', 'adsefid')} />
			{account.error && <ErrorNotice message={account.error} onRetry={account.reload} />}
			{account.loading && !account.data && <Loading />}
			<div className="adsefid-form">
				<Card className="adsefid-card">
					<CardBody>
						<TextareaControl
							__nextHasNoMarginBottom
							label={__('Mobile numbers', 'adsefid')}
							help={__(
								'Separate numbers with commas, spaces or line breaks. You can use 0912… or +98912… and enter Persian digits.',
								'adsefid',
							)}
							value={numbers}
							rows={4}
							onChange={setNumbers}
						/>
						<SelectControl
							__nextHasNoMarginBottom
							label={__('Also send to all users with this role', 'adsefid')}
							value={role}
							options={[
								{ value: '', label: __('None', 'adsefid') },
								...status.roles.map((r) => ({
									value: r.slug,
									label: r.name,
								})),
							]}
							onChange={setRole}
							help={__('Each user receives the message at the number in their profile.', 'adsefid')}
						/>
					</CardBody>
				</Card>
				<Card className="adsefid-card">
					<CardBody>
						<MessageConfigEditor
							value={config}
							onChange={setConfig}
							account={account.data}
							placeholders={[]}
							defaultSmsSender={settings.default_sms_sender}
						/>
					</CardBody>
				</Card>
				{result && (
					<Notice status={result.ok ? 'success' : 'error'} isDismissible={false}>
						{result.text}
					</Notice>
				)}
				<p>
					<Button variant="primary" isBusy={busy} disabled={busy || (!numbers.trim() && !role)} onClick={submit}>
						{__('Send message', 'adsefid')}
					</Button>
				</p>
			</div>
		</>
	);
}
