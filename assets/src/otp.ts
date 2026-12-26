interface AdsefidOtpConfig {
	root: string;
	nonce: string;
	i18n: {
		sending: string;
		checking: string;
		resend: string;
		wait: string;
		error: string;
	};
}

interface OtpRequestResponse {
	token: string;
	ttl: number;
	resend_in: number;
}

interface OtpVerifyResponse {
	verified?: boolean;
	redirect?: string;
}

interface WpErrorPayload {
	message?: string;
}

declare global {
	interface Window {
		adsefidOtp?: AdsefidOtpConfig;
	}
}

const initOtpForms = (): void => {
	const cfg = window.adsefidOtp;
	if (!cfg) {
		return;
	}

	const post = async <T>(path: string, body: Record<string, string | undefined>): Promise<T> => {
		const res = await fetch(cfg.root + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce },
			body: JSON.stringify(body),
		});
		const data = (await res.json()) as T & WpErrorPayload;
		if (!res.ok) {
			throw new Error(data?.message ? data.message : cfg.i18n.error);
		}
		return data;
	};

	const init = (form: HTMLElement): void => {
		const phoneStep = form.querySelector<HTMLElement>('[data-step="phone"]');
		const codeStep = form.querySelector<HTMLElement>('[data-step="code"]');
		const submit = form.querySelector<HTMLButtonElement>('[data-submit]');
		const resend = form.querySelector<HTMLButtonElement>('[data-resend]');
		const changePhone = form.querySelector<HTMLButtonElement>('[data-change-phone]');
		const phoneInput = form.querySelector<HTMLInputElement>('[name="phone"]');
		const code = form.querySelector<HTMLInputElement>('[name="code"]');
		const error = form.querySelector<HTMLElement>('[data-error]');

		if (!phoneStep || !codeStep || !submit || !resend || !phoneInput || !code || !error) {
			return;
		}

		const purpose = form.dataset.purpose || 'login';
		const verifyLabel = form.dataset.verifyLabel || '✓';
		const sendLabel = submit.textContent ?? '';
		let token = '';
		let timer: number | undefined;

		const fail = (message: string): void => {
			error.textContent = message;
		};

		const countdown = (initialSeconds: number): void => {
			window.clearInterval(timer);
			let seconds = initialSeconds;
			resend.hidden = false;
			resend.disabled = true;
			resend.textContent = cfg.i18n.wait.replace('%d', String(seconds));
			timer = window.setInterval(() => {
				seconds -= 1;
				if (seconds <= 0) {
					window.clearInterval(timer);
					resend.disabled = false;
					resend.textContent = cfg.i18n.resend;
				} else {
					resend.textContent = cfg.i18n.wait.replace('%d', String(seconds));
				}
			}, 1000);
		};

		const resetToPhone = (): void => {
			window.clearInterval(timer);
			token = '';
			code.value = '';
			codeStep.hidden = true;
			phoneStep.hidden = false;
			resend.hidden = true;
			if (changePhone) {
				changePhone.hidden = true;
			}
			submit.dataset.mode = 'request';
			submit.textContent = sendLabel;
			fail('');
			phoneInput.focus();
		};

		const request = async (): Promise<void> => {
			const wasVerify = submit.dataset.mode === 'verify';
			fail('');
			submit.disabled = true;
			submit.textContent = cfg.i18n.sending;
			try {
				const data = await post<OtpRequestResponse>('otp/request', { phone: phoneInput.value, purpose });
				token = data.token;
				phoneStep.hidden = true;
				codeStep.hidden = false;
				if (changePhone) {
					changePhone.hidden = false;
				}
				code.focus();
				submit.dataset.mode = 'verify';
				submit.textContent = verifyLabel;
				countdown(data.resend_in);
			} catch (e) {
				submit.textContent = wasVerify ? verifyLabel : sendLabel;
				fail(e instanceof Error ? e.message : cfg.i18n.error);
			} finally {
				submit.disabled = false;
			}
		};

		const verify = async (): Promise<void> => {
			fail('');
			submit.disabled = true;
			submit.textContent = cfg.i18n.checking;
			try {
				const data = await post<OtpVerifyResponse>('otp/verify', {
					token,
					code: code.value,
					purpose,
					redirect_to: form.dataset.redirect,
				});
				window.location.href = data.redirect || window.location.href;
			} catch (e) {
				submit.disabled = false;
				submit.textContent = verifyLabel;
				fail(e instanceof Error ? e.message : cfg.i18n.error);
			}
		};

		form.addEventListener('submit', (event) => {
			event.preventDefault();
			if (submit.dataset.mode === 'verify') {
				void verify();
			} else {
				void request();
			}
		});
		if (form.tagName !== 'FORM') {
			submit.addEventListener('click', () => {
				void (submit.dataset.mode === 'verify' ? verify() : request());
			});
			code.addEventListener('keydown', (event) => {
				if (event.key === 'Enter') {
					event.preventDefault();
					void verify();
				}
			});
		}
		resend.addEventListener('click', () => {
			void request();
		});
		if (changePhone) {
			changePhone.addEventListener('click', resetToPhone);
		}
	};

	for (const el of document.querySelectorAll<HTMLElement>('[data-adsefid-otp]')) {
		init(el);
	}
};

initOtpForms();

export {};
