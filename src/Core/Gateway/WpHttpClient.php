<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Gateway;

use Adsefid\WP\Vendor\Nyholm\Psr7\Response;
use Adsefid\WP\Vendor\Psr\Http\Client\ClientInterface;
use Adsefid\WP\Vendor\Psr\Http\Client\NetworkExceptionInterface;
use Adsefid\WP\Vendor\Psr\Http\Message\RequestInterface;
use Adsefid\WP\Vendor\Psr\Http\Message\ResponseInterface;

/**
 * PSR-18 client over wp_remote_request(), so proxies, SSL settings and HTTP filters keep working.
 */
final class WpHttpClient implements ClientInterface {

	public function __construct( private readonly int $timeout = 20 ) {}

	public function sendRequest( RequestInterface $request ): ResponseInterface {
		$headers = array();
		foreach ( $request->getHeaders() as $name => $values ) {
			$headers[ $name ] = implode( ', ', $values );
		}

		$result = wp_remote_request(
			(string) $request->getUri(),
			array(
				'method'      => $request->getMethod(),
				'headers'     => $headers,
				'body'        => (string) $request->getBody(),
				'timeout'     => $this->timeout,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $result ) ) {
			$exception = new class( $result->get_error_message(), $request ) extends \RuntimeException implements NetworkExceptionInterface {
				public function __construct( string $message, private readonly RequestInterface $request ) {
					parent::__construct( $message );
				}

				public function getRequest(): RequestInterface {
					return $this->request;
				}
			};
			throw $exception;
		}

		$response_headers = array();
		foreach ( wp_remote_retrieve_headers( $result ) as $name => $value ) {
			$response_headers[ $name ] = $value;
		}

		return new Response(
			(int) wp_remote_retrieve_response_code( $result ),
			$response_headers,
			wp_remote_retrieve_body( $result )
		);
	}
}
