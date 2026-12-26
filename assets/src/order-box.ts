interface AdsefidOrderBoxConfig {
	ajaxUrl: string;
	nonce: string;
	error: string;
}

interface OrderSendResponse {
	success: boolean;
	data?: {
		message?: string;
	};
}

declare global {
	interface Window {
		adsefidOrderBox?: AdsefidOrderBoxConfig;
	}
}

const initOrderBox = (): void => {
	const box = document.getElementById('adsefid-order-box');
	const cfg = window.adsefidOrderBox;
	if (!box || !cfg) {
		return;
	}

	const button = document.getElementById('adsefid-order-send') as HTMLButtonElement | null;
	const status = document.getElementById('adsefid-order-status');
	const message = document.getElementById('adsefid-order-message') as HTMLTextAreaElement | null;
	const channel = document.getElementById('adsefid-order-channel') as HTMLSelectElement | null;

	if (!button || !status || !message || !channel) {
		return;
	}

	button.addEventListener('click', async () => {
		const data = new URLSearchParams({
			action: 'adsefid_order_send',
			nonce: cfg.nonce,
			order: box.dataset.order ?? '',
			channel: channel.value,
			message: message.value,
		});
		button.disabled = true;
		try {
			const res = await fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data });
			const json = (await res.json()) as OrderSendResponse;
			if (json.success) {
				window.location.reload();
			} else {
				status.textContent = json.data?.message ? json.data.message : cfg.error;
				button.disabled = false;
			}
		} catch {
			status.textContent = cfg.error;
			button.disabled = false;
		}
	});
};

initOrderBox();

export {};
