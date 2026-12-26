const locale = () => document.documentElement.lang || 'en-US';
const isPersian = () => locale().toLowerCase().startsWith('fa');

/** Persian sites get the Jalali calendar and Persian digits; everyone else their own locale. */
const calendarLocale = () => (isPersian() ? 'fa-IR-u-ca-persian' : locale());

export const formatNumber = (value: number, options?: Intl.NumberFormatOptions) =>
	new Intl.NumberFormat(locale(), options).format(value);

export const formatPercent = (value: number | null) =>
	value === null ? '–' : `${formatNumber(value, { maximumFractionDigits: 1 })}%`;

export const formatDate = (iso: string) =>
	new Intl.DateTimeFormat(calendarLocale(), {
		dateStyle: 'medium',
		timeStyle: 'short',
	}).format(new Date(iso));

export const formatDay = (day: string) =>
	new Intl.DateTimeFormat(calendarLocale(), {
		month: 'short',
		day: 'numeric',
		timeZone: 'UTC',
	}).format(new Date(`${day}T00:00:00Z`));

export const formatRelative = (iso: string) => {
	const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
	const rtf = new Intl.RelativeTimeFormat(locale(), { numeric: 'auto' });
	const steps: [Intl.RelativeTimeFormatUnit, number][] = [
		['day', 86400],
		['hour', 3600],
		['minute', 60],
	];
	for (const [unit, size] of steps) {
		if (Math.abs(seconds) >= size) {
			return rtf.format(Math.round(seconds / size), unit);
		}
	}
	return rtf.format(seconds, 'second');
};
