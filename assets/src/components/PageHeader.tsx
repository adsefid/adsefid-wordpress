import type { ReactNode } from 'react';

export function PageHeader({ title, children }: { title: string; children?: ReactNode }) {
	return (
		<div className="adsefid-header">
			<h1 className="wp-heading-inline">{title}</h1>
			{children ? <div className="adsefid-header__actions">{children}</div> : null}
		</div>
	);
}
