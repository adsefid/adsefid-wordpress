import { Notice, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

export const Loading = () => (
	<p className="adsefid-loading">
		<Spinner /> {__('Loading…', 'adsefid')}
	</p>
);

export const ErrorNotice = ({ message, onRetry }: { message: string; onRetry?: () => void }) => (
	<Notice
		status="error"
		isDismissible={false}
		actions={onRetry ? [{ label: __('Try again', 'adsefid'), onClick: onRetry }] : []}
	>
		{message}
	</Notice>
);
