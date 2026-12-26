import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { api, errorMessage } from './api';
import type { Account } from './types';

interface Resource<T> {
	data: T | null;
	error: string | null;
	loading: boolean;
	reload: () => void;
}

/**
 * Loads once on mount and whenever `deps` change; ignores results of superseded requests.
 * @param load
 * @param deps
 */
export function useResource<T>(load: (signal: AbortSignal) => Promise<T>, deps: unknown[]): Resource<T> {
	const [data, setData] = useState<T | null>(null);
	const [error, setError] = useState<string | null>(null);
	const [loading, setLoading] = useState(true);
	const [tick, setTick] = useState(0);

	useEffect(() => {
		const controller = new AbortController();
		setLoading(true);
		load(controller.signal)
			.then((result) => {
				if (!controller.signal.aborted) {
					setData(result);
					setError(null);
				}
			})
			.catch((e: unknown) => {
				if (!controller.signal.aborted) {
					setError(errorMessage(e));
				}
			})
			.finally(() => !controller.signal.aborted && setLoading(false));
		return () => controller.abort();
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [...deps, tick]);

	return {
		data,
		error,
		loading,
		reload: useCallback(() => setTick((n) => n + 1), []),
	};
}

export function useAccount(): Resource<Account> {
	const forceRefresh = useRef(false);
	const resource = useResource<Account>((signal) => {
		const refresh = forceRefresh.current;
		forceRefresh.current = false;
		return api.account(refresh, signal);
	}, []);
	const reload = useCallback(() => {
		forceRefresh.current = true;
		resource.reload();
	}, [resource.reload]);
	return { ...resource, reload };
}
