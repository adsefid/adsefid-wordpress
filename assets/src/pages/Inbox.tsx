import { Button, Card, CardBody } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ErrorNotice, Loading } from '../components/Loading';
import { PageHeader } from '../components/PageHeader';
import { api, errorMessage } from '../lib/api';
import { formatDate } from '../lib/format';
import { useResource } from '../lib/hooks';

export function Inbox() {
	const [page, setPage] = useState(1);
	const [marking, setMarking] = useState(false);
	const [actionError, setActionError] = useState<string | null>(null);
	const inbox = useResource((signal) => api.inbox(page, signal), [page]);

	const markRead = async () => {
		setMarking(true);
		setActionError(null);
		try {
			await api.markInboxRead();
			inbox.reload();
		} catch (e) {
			setActionError(errorMessage(e));
		} finally {
			setMarking(false);
		}
	};
	const pages = inbox.data ? Math.max(1, Math.ceil(inbox.data.total / 20)) : 1;

	return (
		<>
			<PageHeader title={__('Inbox', 'adsefid')}>
				{inbox.data && inbox.data.unread > 0 && (
					<Button variant="secondary" isBusy={marking} disabled={marking} onClick={markRead}>
						{sprintf(/* translators: %d: unread count */ __('Mark as read (%d)', 'adsefid'), inbox.data.unread)}
					</Button>
				)}
			</PageHeader>
			{(inbox.error || actionError) && (
				<ErrorNotice message={inbox.error ?? actionError ?? ''} onRetry={inbox.reload} />
			)}
			{inbox.loading && !inbox.data && <Loading />}
			{inbox.data && inbox.data.items.length === 0 && (
				<Card className="adsefid-card">
					<CardBody>
						<p>{__('No replies yet. Replies to your line will appear here.', 'adsefid')}</p>
					</CardBody>
				</Card>
			)}
			{inbox.data?.items.map((m) => (
				<Card key={m.id} className={`adsefid-card adsefid-inbox${m.unread ? ' is-unread' : ''}`}>
					<CardBody>
						<p className="adsefid-inbox__meta">
							<strong dir="ltr">{m.sender}</strong> · <span>{formatDate(m.received_at)}</span> ·{' '}
							<span dir="ltr">{m.line}</span>
						</p>
						<p>{m.body}</p>
					</CardBody>
				</Card>
			))}
			{pages > 1 && (
				<p className="adsefid-pager">
					<Button variant="secondary" disabled={page <= 1} onClick={() => setPage(page - 1)}>
						{__('Newer', 'adsefid')}
					</Button>{' '}
					<Button variant="secondary" disabled={page >= pages} onClick={() => setPage(page + 1)}>
						{__('Older', 'adsefid')}
					</Button>
				</p>
			)}
		</>
	);
}
