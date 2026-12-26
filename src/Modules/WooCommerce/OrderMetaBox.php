<?php
declare(strict_types=1);

namespace Adsefid\WP\Modules\WooCommerce;

use Adsefid\WP\Core\Insights\ErrorLabel;
use Adsefid\WP\Core\Messaging\Channel;
use Adsefid\WP\Core\Messaging\Dispatcher;
use Adsefid\WP\Core\Messaging\Message;
use Adsefid\WP\Core\Messaging\MessageRepository;
use Adsefid\WP\Core\Messaging\Origin;
use Adsefid\WP\Core\Messaging\Placeholders;
use Adsefid\WP\Core\Messaging\StatusGroup;
use Adsefid\WP\Core\Settings\Settings;
use Adsefid\WP\Core\Support\Phone;

/**
 * "Adsefid" box on the order screen: message history and a manual send form.
 */
final class OrderMetaBox {

	public function __construct(
		private readonly Settings $settings,
		private readonly Dispatcher $dispatcher,
		private readonly MessageRepository $messages,
	) {}

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ) );
		add_action( 'wp_ajax_adsefid_order_send', array( $this, 'send' ) );
	}

	public function add(): void {
		add_meta_box( 'adsefid-order', __( 'Adsefid messages', 'adsefid' ), array( $this, 'render' ), wc_get_page_screen_id( 'shop-order' ), 'side' );
	}

	/**
	 * @param \WP_Post|\WC_Order $subject HPOS passes the order, legacy storage a post.
	 */
	public function render( $subject ): void {
		$order = wc_get_order( $subject instanceof \WP_Post ? $subject->ID : $subject );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$assetFile = ADSEFID_DIR . '/build/order-box.asset.php';
		$asset     = is_readable( $assetFile ) ? require $assetFile : array(
			'dependencies' => array(),
			'version'      => ADSEFID_VERSION,
		);
		wp_enqueue_script( 'adsefid-order-box', plugins_url( 'build/order-box.js', ADSEFID_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_localize_script(
			'adsefid-order-box',
			'adsefidOrderBox',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'adsefid_order_send' ),
				'error'   => __( 'We couldn’t send the message.', 'adsefid' ),
			)
		);

		$rows = $this->messages->forContext( 'order', $order->get_id() );
		?>
		<div id="adsefid-order-box" data-order="<?php echo esc_attr( (string) $order->get_id() ); ?>">
			<?php if ( array() === $rows ) : ?>
				<p class="description"><?php esc_html_e( 'No messages sent for this order yet.', 'adsefid' ); ?></p>
			<?php else : ?>
				<ul style="margin:0 0 12px">
					<?php foreach ( $rows as $row ) : ?>
						<li>
							<strong><?php echo esc_html( 'sms' === $row->channel ? __( 'SMS', 'adsefid' ) : __( 'Messengers', 'adsefid' ) ); ?></strong>
							<?php echo esc_html( Phone::display( $row->recipient ) ); ?><br>
							<?php echo esc_html( $row->preview ); ?><br>
							<em>
							<?php
							if ( 'failed' === $row->status_group ) {
								echo esc_html( ErrorLabel::for( (int) ( $row->error_code ?: $row->status_code ) ) );
							} else {
								$group = StatusGroup::tryFrom( $row->status_group );
								echo esc_html( null !== $group ? $group->label() : $row->status_group );
							}
							?>
							</em>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p>
				<label for="adsefid-order-channel" class="screen-reader-text"><?php esc_html_e( 'Channel', 'adsefid' ); ?></label>
				<select id="adsefid-order-channel">
					<option value="sms"><?php esc_html_e( 'SMS', 'adsefid' ); ?></option>
					<option value="messenger"><?php esc_html_e( 'Messengers', 'adsefid' ); ?></option>
				</select>
			</p>
			<p>
				<label for="adsefid-order-message" class="screen-reader-text"><?php esc_html_e( 'Message', 'adsefid' ); ?></label>
				<textarea id="adsefid-order-message" rows="3" class="widefat" placeholder="<?php esc_attr_e( 'Write a message to the customer. You can include {order_number} and {first_name}.', 'adsefid' ); ?>"></textarea>
			</p>
			<p><button type="button" class="button" id="adsefid-order-send"><?php esc_html_e( 'Send message', 'adsefid' ); ?></button> <span id="adsefid-order-status" role="status"></span></p>
		</div>
		<?php
	}

	public function send(): void {
		check_ajax_referer( 'adsefid_order_send', 'nonce' );
		$order = wc_get_order( isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0 );
		if ( ! $order instanceof \WC_Order || ! current_user_can( 'edit_shop_order', $order->get_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'adsefid' ) ), 403 );
		}

		$phone = StatusNotifications::customerPhone( $order );
		$text  = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$type  = isset( $_POST['channel'] ) && 'messenger' === $_POST['channel'] ? Channel::Messenger : Channel::Sms;
		$all   = $this->settings->all();
		$from  = Channel::Sms === $type ? (string) $all['default_sms_sender'] : (string) $all['default_messenger_profile'];

		if ( null === $phone ) {
			wp_send_json_error( array( 'message' => __( 'This order has no valid mobile number.', 'adsefid' ) ), 400 );
		}
		if ( '' === $text || '' === $from ) {
			wp_send_json_error( array( 'message' => __( 'Write a message and set a default sender in Adsefid settings.', 'adsefid' ) ), 400 );
		}

		$this->dispatcher->dispatch(
			Message::freeform( $type, $phone, $from, Placeholders::render( $text, OrderPlaceholders::for( $order ) ) ),
			new Origin( 'woocommerce', 'order', $order->get_id() )
		);
		wp_send_json_success();
	}
}
