import type { Field, View } from '@wordpress/dataviews';
import { DataViews } from '@wordpress/dataviews';
import { useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ErrorNotice } from '../components/Loading';
import { PageHeader } from '../components/PageHeader';
import { channelLabel, moduleLabel, StatusBadge } from '../components/StatusBadge';
import { api } from '../lib/api';
import { formatDate, formatNumber } from '../lib/format';
import { useResource } from '../lib/hooks';
import type { MessageRow, Paged } from '../lib/types';

const filterValue = (view: View, field: string): string | undefined => {
	const found = view.filters?.find((f) => f.field === field);
	return typeof found?.value === 'string' ? found.value : undefined;
};

export function Messages() {
	const [view, setView] = useState<View>({
		type: 'table',
		page: 1,
		perPage: 20,
		search: '',
		filters: [],
		fields: ['recipient', 'channel', 'preview', 'status', 'module', 'cost', 'created_at'],
		layout: {
			styles: {
				recipient: { minWidth: 130 },
				channel: { minWidth: 110 },
				preview: { maxWidth: 320 },
				status: { minWidth: 100 },
				module: { minWidth: 120 },
				cost: { align: 'end', minWidth: 70 },
				created_at: { minWidth: 160 },
			},
		},
	});

	const result = useResource<Paged<MessageRow>>(
		(signal) =>
			api.messages(
				{
					page: view.page,
					per_page: view.perPage,
					search: view.search,
					channel: filterValue(view, 'channel'),
					status: filterValue(view, 'status'),
					module: filterValue(view, 'module'),
				},
				signal,
			),
		[view.page, view.perPage, view.search, JSON.stringify(view.filters)],
	);

	const fields = useMemo<Field<MessageRow>[]>(
		() => [
			{
				id: 'recipient',
				label: __('To', 'adsefid'),
				enableSorting: false,
				enableGlobalSearch: true,
				render: ({ item }) => (
					<span dir="ltr" className="adsefid-nowrap">
						{item.recipient}
					</span>
				),
			},
			{
				id: 'channel',
				label: __('Channel', 'adsefid'),
				enableSorting: false,
				elements: [
					{ value: 'sms', label: __('SMS', 'adsefid') },
					{ value: 'messenger', label: __('Messengers', 'adsefid') },
				],
				filterBy: { operators: ['is'] },
				render: ({ item }) => (
					<>
						{channelLabel(item.channel)}
						{item.is_fallback ? ` (${__('fallback', 'adsefid')})` : ''}
					</>
				),
			},
			{
				id: 'preview',
				label: __('Message', 'adsefid'),
				enableSorting: false,
				render: ({ item }) => <span className="adsefid-ellipsis">{item.preview}</span>,
			},
			{
				id: 'status',
				label: __('Status', 'adsefid'),
				enableSorting: false,
				getValue: ({ item }) => item.status_group,
				elements: [
					{ value: 'queued', label: __('Queued', 'adsefid') },
					{ value: 'sent', label: __('Sent', 'adsefid') },
					{ value: 'delivered', label: __('Delivered', 'adsefid') },
					{ value: 'failed', label: __('Failed', 'adsefid') },
				],
				filterBy: { operators: ['is'] },
				render: ({ item }) => <StatusBadge status={item.status_group} detail={item.error} />,
			},
			{
				id: 'module',
				label: __('Source', 'adsefid'),
				enableSorting: false,
				elements: ['woocommerce', 'otp', 'forms', 'compose', 'ability'].map((m) => ({
					value: m,
					label: moduleLabel(m),
				})),
				filterBy: { operators: ['is'] },
				render: ({ item }) => <>{moduleLabel(item.module)}</>,
			},
			{
				id: 'cost',
				label: __('Cost', 'adsefid'),
				enableSorting: false,
				render: ({ item }) => (
					<>
						{formatNumber(item.cost, {
							maximumFractionDigits: 2,
						})}
					</>
				),
			},
			{
				id: 'created_at',
				label: __('Date', 'adsefid'),
				enableSorting: false,
				render: ({ item }) => <span className="adsefid-nowrap">{formatDate(item.created_at)}</span>,
			},
		],
		[],
	);

	const total = result.data?.total ?? 0;

	return (
		<>
			<PageHeader title={__('Messages', 'adsefid')} />
			{result.error && <ErrorNotice message={result.error} onRetry={result.reload} />}
			<DataViews<MessageRow>
				data={result.data?.items ?? []}
				fields={fields}
				view={view}
				onChangeView={setView}
				isLoading={result.loading}
				getItemId={(item) => String(item.id)}
				search
				searchLabel={__('Search by mobile number or message text', 'adsefid')}
				defaultLayouts={{ table: {} }}
				paginationInfo={{
					totalItems: total,
					totalPages: Math.max(1, Math.ceil(total / (view.perPage ?? 20))),
				}}
			/>
		</>
	);
}
