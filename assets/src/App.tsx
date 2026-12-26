import { SlotFillProvider } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { ErrorNotice, Loading } from './components/Loading';
import { api } from './lib/api';
import { useResource } from './lib/hooks';
import type { Page, Settings as SettingsType } from './lib/types';
import { Dashboard } from './pages/Dashboard';
import { Inbox } from './pages/Inbox';
import { Messages } from './pages/Messages';
import { Send } from './pages/Send';
import { Settings } from './pages/Settings';
import { Templates } from './pages/Templates';

const currentPage = (): Page => (new URLSearchParams(window.location.search).get('page') ?? 'adsefid') as Page;

export function App() {
	const settings = useResource<SettingsType>((signal) => api.settings(signal), []);
	const status = useResource((signal) => api.status(signal), []);
	const [override, setOverride] = useState<SettingsType | null>(null);
	const page = currentPage();

	const current = override ?? settings.data;
	if (settings.error || status.error) {
		return (
			<ErrorNotice
				message={settings.error ?? status.error ?? ''}
				onRetry={() => {
					settings.reload();
					status.reload();
				}}
			/>
		);
	}
	if (!current || !status.data) {
		return <Loading />;
	}

	const goTo = (target: string) => {
		window.location.search = `?page=${target}`;
	};

	return (
		<SlotFillProvider>
			{page === 'adsefid-messages' && <Messages />}
			{page === 'adsefid-send' && <Send settings={current} status={status.data} />}
			{page === 'adsefid-inbox' && <Inbox />}
			{page === 'adsefid-templates' && <Templates />}
			{page === 'adsefid-settings' && <Settings settings={current} status={status.data} onSaved={setOverride} />}
			{page === 'adsefid' && <Dashboard settings={current} status={status.data} goTo={goTo} />}
		</SlotFillProvider>
	);
}
