<?php
/**
 * "Flat details" meta box: renders every field from rentnest_core_fields(), grouped in tabs, and saves them.
 *
 * @package RentNestCore
 */

defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes_flat', 'rentnest_core_add_meta_boxes' );
add_action( 'save_post_flat', 'rentnest_core_save_meta_box', 10, 2 );
add_action( 'admin_enqueue_scripts', 'rentnest_core_admin_assets' );
add_action( 'admin_notices', 'rentnest_core_admin_save_notices' );

/**
 * Register the meta boxes.
 */
function rentnest_core_add_meta_boxes() {
	add_meta_box( 'frc-flat-details', __( 'Flat details', 'rentnest-core' ), 'rentnest_core_render_meta_box', 'flat', 'normal', 'high' );
	add_meta_box( 'frc-flat-log', __( 'Availability history', 'rentnest-core' ), 'rentnest_core_render_log_box', 'flat', 'side', 'low' );
}

/**
 * Admin CSS/JS for the meta box and list screen.
 *
 * @param string $hook Current admin page.
 */
function rentnest_core_admin_assets( $hook ) {
	$screen = get_current_screen();
	if ( ! $screen || ! in_array( $screen->post_type, [ 'flat', 'flat_inquiry' ], true ) ) {
		return;
	}
	wp_enqueue_style( 'rentnest-core-admin', RENTNEST_CORE_URL . 'assets/build/css/admin.css', [], RENTNEST_CORE_VERSION );

	if ( in_array( $hook, [ 'post.php', 'post-new.php' ], true ) && 'flat' === $screen->post_type ) {
		wp_enqueue_media();
		wp_enqueue_script( 'rentnest-core-admin', RENTNEST_CORE_URL . 'assets/build/js/admin.js', [ 'jquery' ], RENTNEST_CORE_VERSION, true );
		wp_localize_script(
			'rentnest-core-admin',
			'rentnestCoreAdmin',
			[
				'galleryTitle'  => __( 'Choose gallery images', 'rentnest-core' ),
				'galleryButton' => __( 'Use these images', 'rentnest-core' ),
			]
		);
	}
}

/**
 * Render the main meta box.
 *
 * @param WP_Post $post Current flat.
 */
function rentnest_core_render_meta_box( $post ) {
	wp_nonce_field( 'rentnest_core_save_meta', 'rentnest_core_meta_nonce' );

	$fields   = rentnest_core_fields();
	$sections = rentnest_core_sections();
	$status   = (string) rentnest_core_get( $post->ID, 'status' );
	?>
	<div class="frc-box">
		<div class="frc-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Flat detail sections', 'rentnest-core' ); ?>">
			<?php
			$first = true;
			foreach ( $sections as $section_key => $section_label ) :
				?>
				<button type="button" class="frc-tab" role="tab" id="frc-tab-<?php echo esc_attr( $section_key ); ?>"
					aria-controls="frc-panel-<?php echo esc_attr( $section_key ); ?>"
					aria-selected="<?php echo $first ? 'true' : 'false'; ?>"
					tabindex="<?php echo $first ? '0' : '-1'; ?>"><?php echo esc_html( $section_label ); ?></button>
				<?php
				$first = false;
			endforeach;
			?>
		</div>

		<?php
		$first = true;
		foreach ( $sections as $section_key => $section_label ) :
			?>
			<div class="frc-panel" role="tabpanel" id="frc-panel-<?php echo esc_attr( $section_key ); ?>"
				aria-labelledby="frc-tab-<?php echo esc_attr( $section_key ); ?>" <?php echo $first ? '' : 'hidden'; ?>>
				<div class="frc-grid">
					<?php
					foreach ( $fields as $key => $field ) {
						if ( $section_key === $field['section'] && empty( $field['derived'] ) ) {
							rentnest_core_render_field( $post->ID, $key, $field, $status );
						}
					}
					?>
				</div>
			</div>
			<?php
			$first = false;
		endforeach;
		?>
	</div>
	<?php
}

/**
 * Render one field control.
 *
 * @param int    $post_id Flat ID.
 * @param string $key     Field key.
 * @param array  $field   Field definition.
 * @param string $status  Current status (for conditional fields).
 */
function rentnest_core_render_field( $post_id, $key, array $field, $status ) {
	$id    = 'frc-' . $key;
	$name  = 'frc[' . $key . ']';
	$value = rentnest_core_get( $post_id, $key );
	$wide  = in_array( $field['type'], [ 'textarea', 'lines', 'gallery' ], true );

	$attrs = '';
	if ( ! empty( $field['show_when'] ) ) {
		$attrs = sprintf( ' data-show-when="%s"', esc_attr( implode( ' ', $field['show_when'] ) ) );
		if ( ! in_array( $status, $field['show_when'], true ) ) {
			$attrs .= ' hidden';
		}
	}
	$describedby = ! empty( $field['help'] ) ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
	?>
	<div class="frc-field<?php echo $wide ? ' frc-field--wide' : ''; ?>"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>>
		<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
		<?php
		switch ( $field['type'] ) {
			case 'select':
				printf( '<select id="%1$s" name="%2$s"%3$s>', esc_attr( $id ), esc_attr( $name ), $describedby ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				foreach ( $field['options'] as $opt_value => $opt_label ) {
					printf(
						'<option value="%1$s"%2$s>%3$s</option>',
						esc_attr( $opt_value ),
						selected( (string) $value, (string) $opt_value, false ),
						esc_html( $opt_label )
					);
				}
				echo '</select>';
				break;

			case 'textarea':
			case 'lines':
				printf(
					'<textarea id="%1$s" name="%2$s" rows="%3$d"%4$s>%5$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					'lines' === $field['type'] ? 5 : 3,
					$describedby, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_textarea( (string) $value )
				);
				break;

			case 'gallery':
				$ids = array_filter( array_map( 'absint', explode( ',', (string) $value ) ) );
				?>
				<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( implode( ',', $ids ) ); ?>">
				<ul class="frc-gallery" data-gallery-preview>
					<?php
					foreach ( $ids as $attachment_id ) {
						echo '<li>' . wp_get_attachment_image( $attachment_id, 'thumbnail' ) . '</li>';
					}
					?>
				</ul>
				<p>
					<button type="button" class="button" data-gallery-pick="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Choose images', 'rentnest-core' ); ?></button>
					<button type="button" class="button-link button-link-delete" data-gallery-clear="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Clear', 'rentnest-core' ); ?></button>
				</p>
				<?php
				break;

			default:
				$type = [
					'int'    => 'number',
					'number' => 'number',
					'date'   => 'date',
				][ $field['type'] ] ?? 'text';
				$step = 'number' === $field['type'] ? ' step="0.01" min="0"' : ( 'int' === $field['type'] ? ' step="1" min="0"' : '' );
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="widefat"%5$s%6$s>',
					esc_attr( $type ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					$step, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				);
		}

		if ( ! empty( $field['help'] ) ) {
			printf( '<p class="description" id="%1$s-help">%2$s</p>', esc_attr( $id ), esc_html( $field['help'] ) );
		}
		?>
	</div>
	<?php
}

/**
 * Save the meta box.
 *
 * @param int     $post_id Flat ID.
 * @param WP_Post $post    Flat post.
 */
function rentnest_core_save_meta_box( $post_id, $post ) {
	if ( ! isset( $_POST['rentnest_core_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['rentnest_core_meta_nonce'] ) ), 'rentnest_core_save_meta' ) ) {
		return;
	}
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value sanitised per field below.
	$input  = isset( $_POST['frc'] ) && is_array( $_POST['frc'] ) ? wp_unslash( $_POST['frc'] ) : [];
	$fields = rentnest_core_fields();
	$clean  = [];

	foreach ( $fields as $key => $field ) {
		if ( ! empty( $field['derived'] ) ) {
			continue; // Set elsewhere (the floor comes from the Floor taxonomy).
		}
		$clean[ $key ] = rentnest_core_sanitize_field( $input[ $key ] ?? $field['default'], $field );
	}

	$old_status = (string) get_post_meta( $post_id, rentnest_core_meta_key( 'status' ), true );
	$errors     = [];

	// Business rule: "Available soon" must have a future availability date.
	if ( 'soon' === $clean['status'] && '' === $clean['available_from'] ) {
		$errors[]        = __( '“Available soon” needs an “Available from” date. The status was not changed.', 'rentnest-core' );
		$clean['status'] = $old_status ? $old_status : 'occupied';
	}
	if ( 'soon' !== $clean['status'] ) {
		// Keep the date only while it is meaningful, so it never shows by accident later.
		$clean['available_from'] = '';
	}

	foreach ( $clean as $key => $value ) {
		update_post_meta( $post_id, rentnest_core_meta_key( $key ), $value );
	}

	if ( $old_status !== $clean['status'] ) {
		rentnest_core_log_status_change( $post_id, $old_status, $clean['status'] );
	}

	if ( $errors ) {
		set_transient( 'rentnest_core_admin_errors_' . get_current_user_id(), $errors, 60 );
	}
}

/**
 * Show validation messages after save.
 */
function rentnest_core_admin_save_notices() {
	$key    = 'rentnest_core_admin_errors_' . get_current_user_id();
	$errors = get_transient( $key );
	if ( ! $errors ) {
		return;
	}
	delete_transient( $key );
	foreach ( (array) $errors as $error ) {
		printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', esc_html( $error ) );
	}
}

/**
 * Availability history side box.
 *
 * @param WP_Post $post Current flat.
 */
function rentnest_core_render_log_box( $post ) {
	$log      = get_post_meta( $post->ID, '_fr_status_log', true );
	$statuses = rentnest_core_statuses();
	if ( ! is_array( $log ) || ! $log ) {
		echo '<p>' . esc_html__( 'No status changes recorded yet.', 'rentnest-core' ) . '</p>';
		return;
	}
	echo '<ol class="frc-log">';
	foreach ( array_slice( $log, 0, 8 ) as $entry ) {
		$user = get_userdata( (int) $entry['user'] );
		printf(
			'<li><strong>%1$s → %2$s</strong><br><span>%3$s · %4$s</span></li>',
			esc_html( $statuses[ $entry['from'] ]['admin'] ?? '—' ),
			esc_html( $statuses[ $entry['to'] ]['admin'] ?? $entry['to'] ),
			esc_html( date_i18n( get_option( 'date_format' ) . ' H:i', (int) $entry['time'] ) ),
			esc_html( $user ? $user->display_name : __( 'Unknown', 'rentnest-core' ) )
		);
	}
	echo '</ol>';
}
