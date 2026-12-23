<?php
/**
 * Booking / inquiry form that adapts to the flat's live availability.
 *
 * @package RentNestCore
 * @var array    $attributes
 * @var WP_Block $block
 */

defined( 'ABSPATH' ) || exit;

$rentnest_core_id    = rentnest_core_block_flat_id( $block );
$rentnest_core_view  = $rentnest_core_id ? rentnest_core_flat_view( $rentnest_core_id ) : rentnest_core_flat_view( 0 );
$rentnest_core_nonce = wp_create_nonce( 'rentnest_core_inquiry_' . $rentnest_core_id );

// Read-only result of the redirect after a submission: it picks a notice and highlights fields, and saves nothing.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
$rentnest_core_result = isset( $_GET['fr_inquiry'] ) ? sanitize_key( wp_unslash( $_GET['fr_inquiry'] ) ) : '';
$rentnest_core_bad    = isset( $_GET['fr_fields'] ) ? array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_GET['fr_fields'] ) ) ) ) : [];
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$rentnest_core_titles = [
	'book'     => __( 'Request to book', 'rentnest-core' ),
	'inquire'  => __( 'Request a future booking', 'rentnest-core' ),
	'interest' => __( 'Join the waiting list', 'rentnest-core' ),
];
$rentnest_core_button = $rentnest_core_titles[ $rentnest_core_view['action'] ] ?? $rentnest_core_titles['book'];

$rentnest_core_notices = [
	'conflict' => __( 'This flat’s availability changed before your request was sent, so it was not submitted. The details below are up to date.', 'rentnest-core' ),
	'invalid'  => __( 'Please check the highlighted fields and try again.', 'rentnest-core' ),
	'expired'  => __( 'Your session expired. Please submit the form again.', 'rentnest-core' ),
	'busy'     => __( 'You have sent several requests in a short time. Please wait a few minutes and try again, or call the owner.', 'rentnest-core' ),
	'error'    => __( 'Something went wrong while sending. Please try again or call the owner.', 'rentnest-core' ),
];

$rentnest_core_field = static function ( $key, $label, $type, $extra = '', $help = '' ) use ( $rentnest_core_bad ) {
	$rentnest_core_id        = 'fr-' . $key;
	$rentnest_core_bad_field = in_array( $key, $rentnest_core_bad, true );
	$rentnest_core_describe  = [];
	if ( $rentnest_core_bad_field ) {
		$rentnest_core_describe[] = $rentnest_core_id . '-err';
	}
	if ( $help ) {
		$rentnest_core_describe[] = $rentnest_core_id . '-help';
	}
	?>
	<div class="fr-form__field<?php echo $rentnest_core_bad_field ? ' has-error' : ''; ?>">
		<label for="<?php echo esc_attr( $rentnest_core_id ); ?>"><?php echo esc_html( $label ); ?></label>
		<input id="<?php echo esc_attr( $rentnest_core_id ); ?>" name="fr_<?php echo esc_attr( $key ); ?>" type="<?php echo esc_attr( $type ); ?>"
			<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php echo $rentnest_core_describe ? 'aria-describedby="' . esc_attr( implode( ' ', $rentnest_core_describe ) ) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
		<?php if ( $help ) : ?>
			<p class="fr-form__help" id="<?php echo esc_attr( $rentnest_core_id ); ?>-help"><?php echo esc_html( $help ); ?></p>
		<?php endif; ?>
		<?php if ( $rentnest_core_bad_field ) : ?>
			<span class="fr-form__error" id="<?php echo esc_attr( $rentnest_core_id ); ?>-err"><?php esc_html_e( 'Please check this field.', 'rentnest-core' ); ?></span>
		<?php endif; ?>
	</div>
	<?php
};
?>
<div <?php echo get_block_wrapper_attributes( [ 'class' => 'fr-form fr-form--' . $rentnest_core_view['status'] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> id="inquiry">
	<?php if ( 'sent' === $rentnest_core_result ) : ?>
		<div class="fr-form__success">
			<?php echo rentnest_core_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<h2><?php esc_html_e( 'Request received', 'rentnest-core' ); ?></h2>
			<p><?php esc_html_e( 'Thank you. The owner will review it and contact you by phone or email. This is a request, not a confirmed tenancy.', 'rentnest-core' ); ?></p>
		</div>
		<?php return; ?>
	<?php endif; ?>

	<?php if ( ! $rentnest_core_view['enabled'] ) : ?>
		<div class="fr-form__closed">
			<h2><?php echo esc_html( $rentnest_core_view['button'] ); ?></h2>
			<p><?php echo esc_html( $rentnest_core_view['hint'] ); ?></p>
		</div>
		<?php return; ?>
	<?php endif; ?>

	<?php if ( isset( $rentnest_core_notices[ $rentnest_core_result ] ) ) : ?>
		<div class="fr-form__notice">
			<p><?php echo esc_html( $rentnest_core_notices[ $rentnest_core_result ] ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( 'soon' === $rentnest_core_view['status'] ) : ?>
		<div class="fr-form__notice">
			<?php echo rentnest_core_icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<p>
				<strong><?php esc_html_e( 'Not vacant yet.', 'rentnest-core' ); ?></strong>
				<?php
				printf(
					/* translators: %s: date */
					esc_html__( 'Inquire now for a move-in on or after %s.', 'rentnest-core' ),
					esc_html( date_i18n( get_option( 'date_format' ), strtotime( $rentnest_core_view['min_date'] ) ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<form class="fr-form__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="rentnest_core_inquiry">
		<input type="hidden" name="flat_id" value="<?php echo esc_attr( (string) $rentnest_core_id ); ?>">
		<input type="hidden" name="rentnest_core_inquiry_nonce" value="<?php echo esc_attr( $rentnest_core_nonce ); ?>">
		<div class="fr-form__hp" aria-hidden="true">
			<label for="fr-website"><?php esc_html_e( 'Leave this field empty', 'rentnest-core' ); ?></label>
			<input id="fr-website" name="website" type="text" tabindex="-1" autocomplete="off">
		</div>

		<h2 class="fr-form__title"><?php echo esc_html( $rentnest_core_button ); ?></h2>

		<div class="fr-form__row">
			<?php
			$rentnest_core_field( 'name', __( 'Full name', 'rentnest-core' ), 'text', 'required autocomplete="name"' );
			$rentnest_core_field( 'phone', __( 'Phone', 'rentnest-core' ), 'tel', 'required autocomplete="tel"' );
			?>
		</div>

		<div class="fr-form__row">
			<?php
			$rentnest_core_field( 'occupants', __( 'Occupants', 'rentnest-core' ), 'number', 'required min="1" step="1"' );
			$rentnest_core_field( 'email', __( 'Email', 'rentnest-core' ), 'email', 'required autocomplete="email"' );
			?>
		</div>

		<?php
		$rentnest_core_field(
			'move_in',
			__( 'Preferred move-in date', 'rentnest-core' ),
			'date',
			'required min="' . esc_attr( $rentnest_core_view['min_date'] ) . '"',
			sprintf(
				/* translators: %s: date */
				__( 'Earliest move-in: %s', 'rentnest-core' ),
				date_i18n( get_option( 'date_format' ), strtotime( $rentnest_core_view['min_date'] ) )
			)
		);
		$rentnest_core_field( 'employment', __( 'Employment / other details (optional)', 'rentnest-core' ), 'text', 'autocomplete="off"' );
		?>

		<div class="fr-form__field">
			<label for="fr-message"><?php esc_html_e( 'Message', 'rentnest-core' ); ?></label>
			<textarea id="fr-message" name="fr_message" rows="4"></textarea>
		</div>

		<button type="submit" class="fr-btn fr-btn--primary"><?php echo esc_html( $rentnest_core_button ); ?></button>
		<p class="fr-form__fine"><?php esc_html_e( 'This is a request, not a confirmed tenancy. The owner reviews every inquiry.', 'rentnest-core' ); ?></p>
	</form>
</div>
