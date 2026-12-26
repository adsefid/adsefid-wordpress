<?php
declare(strict_types=1);

namespace Adsefid\WP\Core\Insights;

use Adsefid\WP\Core\Messaging\MessageRepository;

/**
 * Aggregates the message log into dashboard numbers.
 */
final class StatsService {

	public function __construct( private readonly MessageRepository $messages ) {}

	/**
	 * @return array<string, mixed>
	 */
	public function overview( int $days ): array {
		$days       = max( 1, min( 365, $days ) );
		$tz         = wp_timezone();
		$utc        = new \DateTimeZone( 'UTC' );
		$todayLocal = new \DateTimeImmutable( 'today', $tz );
		$startLocal = $todayLocal->modify( '-' . ( $days - 1 ) . ' days' );
		$endLocal   = $todayLocal->modify( '+1 day' );
		$startUtc   = $startLocal->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$endUtc     = $endLocal->setTimezone( $utc )->format( 'Y-m-d H:i:s' );

		$totals  = array(
			'total'     => 0,
			'delivered' => 0,
			'failed'    => 0,
			'pending'   => 0,
			'cost'      => 0.0,
		);
		$daily   = array();
		$channel = array();
		$module  = array();

		for ( $i = 0; $i < $days; $i++ ) {
			$day           = $startLocal->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
			$daily[ $day ] = array(
				'day'       => $day,
				'delivered' => 0,
				'pending'   => 0,
				'failed'    => 0,
			);
		}

		foreach ( $this->messages->dailyStats( $startUtc, $endUtc ) as $row ) {
			$bucketTime = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $row->bucket . '0:00', $utc );
			if ( false === $bucketTime ) {
				continue;
			}
			$day = $bucketTime->setTimezone( $tz )->format( 'Y-m-d' );
			if ( ! isset( $daily[ $day ] ) ) {
				continue;
			}

			$count  = (int) $row->total;
			$bucket = match ( $row->status_group ) {
				'delivered' => 'delivered',
				'failed'    => 'failed',
				default     => 'pending',
			};

			$totals['total']          += $count;
			$totals[ $bucket ]        += $count;
			$totals['cost']           += (float) $row->cost;
			$daily[ $day ][ $bucket ] += $count;
			$channel[ $row->channel ]  = ( $channel[ $row->channel ] ?? 0 ) + $count;
			$module[ $row->module ]    = ( $module[ $row->module ] ?? 0 ) + $count;
		}

		$settled                 = $totals['delivered'] + $totals['failed'];
		$totals['delivery_rate'] = $settled > 0 ? round( $totals['delivered'] / $settled * 100, 1 ) : null;

		$errors = array_map(
			static fn ( $row ): array => array(
				'code'  => (int) $row->error_code,
				'label' => ErrorLabel::for( (int) $row->error_code ),
				'total' => (int) $row->total,
			),
			$this->messages->topErrors( $startUtc, $endUtc )
		);

		return array(
			'days'       => $days,
			'totals'     => $totals,
			'daily'      => array_values( $daily ),
			'by_channel' => $channel,
			'by_module'  => $module,
			'top_errors' => $errors,
		);
	}
}
