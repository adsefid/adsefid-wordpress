import { __ } from '@wordpress/i18n';
import type { StatusGroup } from '../lib/types';

const labels = (): Record<StatusGroup, string> => ({
	queued: __('Queued', 'adsefid'),
	sent: __('Sent', 'adsefid'),
	delivered: __('Delivered', 'adsefid'),
	failed: __('Failed', 'adsefid'),
});

export function StatusBadge({ status, detail }: { status: StatusGroup; detail?: string | null }) {
	return (
		<span className={`adsefid-badge adsefid-badge--${status}`} title={detail ?? undefined}>
			{labels()[status]}
			{detail ? <span className="screen-reader-text">: {detail}</span> : null}
		</span>
	);
}

export const channelLabel = (channel: string) =>
	channel === 'sms' ? __('SMS', 'adsefid') : __('Messengers', 'adsefid');

export const moduleLabel = (module: string): string => {
	const known: Record<string, string> = {
		woocommerce: __('WooCommerce', 'adsefid'),
		otp: __('Login & OTP', 'adsefid'),
		forms: __('Forms', 'adsefid'),
		compose: __('Manual send', 'adsefid'),
		ability: __('AI agent', 'adsefid'),
	};
	return known[module] ?? (module || __('Other', 'adsefid'));
};
