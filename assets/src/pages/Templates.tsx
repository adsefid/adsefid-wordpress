import { Button, Card, CardBody, CardHeader } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ErrorNotice, Loading } from '../components/Loading';
import { PageHeader } from '../components/PageHeader';
import { useAccount } from '../lib/hooks';

function CopyId({ id }: { id: string }) {
	const [copied, setCopied] = useState(false);
	useEffect(() => {
		if (!copied) {
			return;
		}
		const t = window.setTimeout(() => setCopied(false), 2000);
		return () => window.clearTimeout(t);
	}, [copied]);
	const ref = useCopyToClipboard(id, () => setCopied(true));
	return (
		<Button ref={ref} variant="link">
			{copied ? __('Copied', 'adsefid') : __('Copy ID', 'adsefid')}
		</Button>
	);
}

export function Templates() {
	const account = useAccount();

	return (
		<>
			<PageHeader title={__('Templates', 'adsefid')}>
				<Button variant="secondary" onClick={account.reload}>
					{__('Refresh', 'adsefid')}
				</Button>
			</PageHeader>
			<p className="description">
				{__(
					'Use approved templates for more reliable delivery of login codes and order updates. Create templates in the Adsefid panel.',
					'adsefid',
				)}
			</p>
			{account.error && <ErrorNotice message={account.error} onRetry={account.reload} />}
			{account.loading && !account.data && <Loading />}
			{account.data?.templates.length === 0 && <p>{__('No templates yet.', 'adsefid')}</p>}
			{account.data?.templates.map((t) => (
				<Card key={t.id} className="adsefid-card">
					<CardHeader>
						<code dir="ltr">{t.id}</code>
						<CopyId id={t.id} />
					</CardHeader>
					<CardBody>
						<p className="adsefid-template">{t.content}</p>
						{Object.keys(t.params).length > 0 && (
							<p className="description">
								{__('Parameters', 'adsefid')}:{' '}
								{Object.entries(t.params).map(([name, type]) => (
									<code key={name} dir="ltr">
										{`${name} (${type})`}{' '}
									</code>
								))}
							</p>
						)}
					</CardBody>
				</Card>
			))}
		</>
	);
}
