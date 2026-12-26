<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

/**
 * Cached view of the remote account (credit, lines, profiles, templates).
 */
final class AccountProvider {

	private const KEY = 'adsefid_account';

	public function __construct( private readonly Gateway $gateway ) {}

	/**
	 * @throws GatewayException
	 */
	public function get( bool $refresh = false ): Account {
		if ( ! $refresh ) {
			$cached = get_transient( self::KEY );
			if ( is_array( $cached ) ) {
				return Account::fromArray( $cached );
			}
		}
		$account = $this->gateway->account();
		set_transient( self::KEY, $account->toArray(), 10 * MINUTE_IN_SECONDS );
		return $account;
	}

	public function forget(): void {
		delete_transient( self::KEY );
	}
}
