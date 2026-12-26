import { __, sprintf } from '@wordpress/i18n';
import { formatDay, formatNumber } from '../lib/format';
import type { DailyPoint } from '../lib/types';

const WIDTH = 640;
const HEIGHT = 200;
const PAD = { top: 8, right: 8, bottom: 22, left: 8 };

/**
 * Stacked daily bars: delivered, pending, failed. Native SVG, no chart library.
 * @param root0
 * @param root0.data
 */
export function Chart({ data }: { data: DailyPoint[] }) {
	const max = Math.max(1, ...data.map((d) => d.delivered + d.pending + d.failed));
	const plotH = HEIGHT - PAD.top - PAD.bottom;
	const slot = (WIDTH - PAD.left - PAD.right) / data.length;
	const barW = Math.max(2, slot * 0.64);
	const labelEvery = Math.ceil(data.length / 7);

	return (
		<figure className="adsefid-chart">
			<svg
				viewBox={`0 0 ${WIDTH} ${HEIGHT}`}
				role="img"
				aria-label={__('Daily message counts by delivery status', 'adsefid')}
			>
				<line
					x1={PAD.left}
					x2={WIDTH - PAD.right}
					y1={HEIGHT - PAD.bottom}
					y2={HEIGHT - PAD.bottom}
					className="adsefid-chart__axis"
				/>
				{data.map((d, i) => {
					const x = PAD.left + i * slot + (slot - barW) / 2;
					let y = HEIGHT - PAD.bottom;
					const segments = (
						[
							['delivered', d.delivered],
							['pending', d.pending],
							['failed', d.failed],
						] as const
					).map(([key, value]) => {
						const h = (value / max) * plotH;
						y -= h;
						return h > 0 ? (
							<rect
								key={key}
								x={x}
								y={y}
								width={barW}
								height={h}
								className={`adsefid-chart__bar adsefid-chart__bar--${key}`}
							/>
						) : null;
					});
					return (
						<g key={d.day}>
							<title>
								{sprintf(
									/* translators: 1: date, 2: delivered count, 3: pending count, 4: failed count */
									__('%1$s: %2$s delivered, %3$s pending, %4$s failed', 'adsefid'),
									formatDay(d.day),
									formatNumber(d.delivered),
									formatNumber(d.pending),
									formatNumber(d.failed),
								)}
							</title>
							{segments}
							{i % labelEvery === 0 && (
								<text x={x + barW / 2} y={HEIGHT - 6} textAnchor="middle" className="adsefid-chart__label">
									{formatDay(d.day)}
								</text>
							)}
						</g>
					);
				})}
			</svg>
			<figcaption className="adsefid-legend">
				<span className="adsefid-legend__item adsefid-legend__item--delivered">{__('Delivered', 'adsefid')}</span>
				<span className="adsefid-legend__item adsefid-legend__item--pending">{__('Pending', 'adsefid')}</span>
				<span className="adsefid-legend__item adsefid-legend__item--failed">{__('Failed', 'adsefid')}</span>
			</figcaption>
			<table className="screen-reader-text">
				<caption>{__('Daily message count', 'adsefid')}</caption>
				<thead>
					<tr>
						<th scope="col">{__('Date', 'adsefid')}</th>
						<th scope="col">{__('Delivered', 'adsefid')}</th>
						<th scope="col">{__('Pending', 'adsefid')}</th>
						<th scope="col">{__('Failed', 'adsefid')}</th>
					</tr>
				</thead>
				<tbody>
					{data.map((d) => (
						<tr key={d.day}>
							<td>{formatDay(d.day)}</td>
							<td>{formatNumber(d.delivered)}</td>
							<td>{formatNumber(d.pending)}</td>
							<td>{formatNumber(d.failed)}</td>
						</tr>
					))}
				</tbody>
			</table>
		</figure>
	);
}
