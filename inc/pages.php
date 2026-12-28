<?php
/** Menü und eigene Seiten: Schlüsselplan, Abrechnung, Einstellungen. */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	$parent = 'edit.php?post_type=km_object';
	$open   = count( get_posts( array( 'post_type' => 'km_booking', 'posts_per_page' => 99, 'fields' => 'ids', 'meta_key' => '_km_status', 'meta_value' => 'requested' ) ) );
	$badge  = $open ? ' <span class="awaiting-mod">' . $open . '</span>' : '';
	remove_submenu_page( $parent, 'post-new.php?post_type=km_object' );
	add_submenu_page( $parent, '', __( 'Bookings', 'kiss-miete' ) . $badge, 'km_manage', 'edit.php?post_type=km_booking', '', 0 );
	add_submenu_page( $parent, '', __( 'New booking', 'kiss-miete' ), 'km_manage', 'post-new.php?post_type=km_booking', '', 1 );
	add_submenu_page( $parent, '', __( 'New object', 'kiss-miete' ), 'km_manage', 'post-new.php?post_type=km_object' );
	add_submenu_page( $parent, __( 'Handover plan', 'kiss-miete' ), __( 'Handover plan', 'kiss-miete' ), 'km_manage', 'km_plan', 'km_page_plan' );
	add_submenu_page( $parent, __( 'Accounting', 'kiss-miete' ), __( 'Accounting', 'kiss-miete' ), 'km_manage', 'km_accounts', 'km_page_accounts' );
	add_submenu_page( $parent, __( 'Settings', 'kiss-miete' ), __( 'Settings', 'kiss-miete' ), 'km_manage', 'km_settings', 'km_page_settings' );
}, 20 );

// Das Menü "Vermietung" auch bei den Buchungen offen halten.
add_filter( 'parent_file', function ( $file ) {
	return 'edit.php?post_type=km_booking' === $file ? 'edit.php?post_type=km_object' : $file;
} );

function km_page_url( $page, $args = array() ) {
	return add_query_arg( array( 'post_type' => 'km_object', 'page' => $page ) + $args, admin_url( 'edit.php' ) );
}

/** Rechte und Nonce eines eigenen Formulars prüfen. */
function km_check_form( $action ) {
	if ( ! current_user_can( 'km_manage' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'kiss-miete' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

/* ---------- Schlüsselplan ---------- */

function km_page_plan() {
	$keepers = km_keepers();
	$plan    = (array) get_option( 'km_plan', array() );
	$monday  = km_add_days( current_time( 'Y-m-d' ), 1 - (int) current_time( 'N' ) );
	?>
	<div class="wrap"><h1><?php esc_html_e( 'Handover plan', 'kiss-miete' ); ?></h1>
	<p><?php esc_html_e( 'Who hands over the key or the object, and in which week? The tenant gets the contact with the confirmation.', 'kiss-miete' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="km_plan"><?php wp_nonce_field( 'km_plan' ); ?>
		<h2><?php esc_html_e( 'People', 'kiss-miete' ); ?></h2>
		<table class="widefat striped km-table"><thead><tr><th><?php esc_html_e( 'Name', 'kiss-miete' ); ?></th><th><?php esc_html_e( 'Email', 'kiss-miete' ); ?></th><th><?php esc_html_e( 'Phone', 'kiss-miete' ); ?></th></tr></thead><tbody>
		<?php
		foreach ( $keepers + array( 'new1' => null, 'new2' => null ) as $key => $person ) {
			echo '<tr>';
			foreach ( array( 'name' => __( 'Name', 'kiss-miete' ), 'email' => __( 'Email', 'kiss-miete' ), 'phone' => __( 'Phone', 'kiss-miete' ) ) as $field => $label ) {
				printf( '<td><input type="%s" name="km_person[%s][%s]" aria-label="%s" value="%s"></td>', 'email' === $field ? 'email' : 'text', esc_attr( $key ), esc_attr( $field ), esc_attr( $label ), esc_attr( $person ? $person[ $field ] : '' ) );
			}
			echo '</tr>';
		}
		?>
		</tbody></table>
		<p class="description"><?php esc_html_e( 'Clear the name to remove a person. New rows appear after saving.', 'kiss-miete' ); ?></p>
		<h2><?php esc_html_e( 'Weeks', 'kiss-miete' ); ?></h2>
		<?php if ( ! $keepers ) : ?>
			<p><?php esc_html_e( 'Please add and save people first.', 'kiss-miete' ); ?></p>
		<?php else : ?>
			<table class="widefat striped km-table"><tbody>
			<?php
			for ( $i = 0; $i < 52; $i++ ) {
				$day  = km_add_days( $monday, 7 * $i );
				$week = km_week( $day );
				/* translators: %s: number of the week */
				echo '<tr><td>' . esc_html( sprintf( __( 'Week %s', 'kiss-miete' ), (int) substr( $week, 6 ) ) ) . '</td><td>' . esc_html( km_period( $day, km_add_days( $day, 6 ) ) ) . '</td><td><select name="km_week[' . esc_attr( $week ) . ']" aria-label="' . esc_attr( $week ) . '"><option value="">–</option>';
				foreach ( $keepers as $key => $person ) {
					echo '<option value="' . esc_attr( $key ) . '"' . selected( isset( $plan[ $week ] ) ? $plan[ $week ] : '', (string) $key, false ) . '>' . esc_html( $person['name'] ) . '</option>';
				}
				echo '</select></td></tr>';
			}
			?>
			</tbody></table>
		<?php endif; ?>
		<?php submit_button(); ?>
	</form></div>
	<?php
}

add_action( 'admin_post_km_plan', function () {
	km_check_form( 'km_plan' );
	$keepers = array();
	foreach ( isset( $_POST['km_person'] ) && is_array( $_POST['km_person'] ) ? wp_unslash( $_POST['km_person'] ) : array() as $key => $person ) { // phpcs:ignore -- Felder werden unten gesäubert.
		if ( ! is_array( $person ) ) {
			continue;
		}
		$get  = function ( $field ) use ( $person ) {
			return isset( $person[ $field ] ) && is_string( $person[ $field ] ) ? sanitize_text_field( $person[ $field ] ) : '';
		};
		$name = $get( 'name' );
		if ( '' !== $name ) {
			$key             = preg_match( '/^p[a-z0-9]{8}$/D', (string) $key ) ? $key : 'p' . substr( bin2hex( random_bytes( 4 ) ), 0, 8 );
			$keepers[ $key ] = array( 'name' => $name, 'email' => sanitize_email( $get( 'email' ) ), 'phone' => $get( 'phone' ) );
		}
	}
	update_option( 'km_keepers', $keepers, false );
	// Vergangene Wochen bleiben ein Jahr stehen.
	$oldest = km_week( km_add_days( current_time( 'Y-m-d' ), -365 ) );
	$plan   = array_filter( (array) get_option( 'km_plan', array() ), function ( $who, $week ) use ( $keepers, $oldest ) {
		return $week >= $oldest && isset( $keepers[ $who ] );
	}, ARRAY_FILTER_USE_BOTH );
	foreach ( isset( $_POST['km_week'] ) && is_array( $_POST['km_week'] ) ? wp_unslash( $_POST['km_week'] ) : array() as $week => $who ) { // phpcs:ignore -- wird hier geprüft.
		if ( ! preg_match( '/^\d{4}-W\d\d$/D', (string) $week ) ) {
			continue;
		}
		if ( is_string( $who ) && isset( $keepers[ $who ] ) ) {
			$plan[ $week ] = $who;
		} else {
			unset( $plan[ $week ] );
		}
	}
	update_option( 'km_plan', $plan, false );
	km_notice( __( 'Saved.', 'kiss-miete' ) );
	wp_safe_redirect( km_page_url( 'km_plan' ) );
	exit;
} );

/* ---------- Abrechnung ---------- */

/** Bestätigte Buchungen, deren Miete in diesem Jahr beginnt, nach Datum. */
function km_accounts( $year, $object_id = 0 ) {
	$bookings = array_filter( km_find_bookings( $object_id, "$year-01-01", "$year-12-31", array( 'confirmed' ) ), function ( $booking ) use ( $year ) {
		return 0 === strpos( $booking['from'], $year . '-' );
	} );
	usort( $bookings, function ( $a, $b ) {
		return strcmp( $a['from'], $b['from'] );
	} );
	return $bookings;
}

function km_accounts_filter() {
	$year = (int) km_get_filter( 'jahr' );
	return array( (string) ( $year >= 2000 && $year < 2100 ? $year : (int) current_time( 'Y' ) ), (int) km_get_filter( 'objekt' ) );
}

function km_page_accounts() {
	list( $year, $object_id ) = km_accounts_filter();
	$bookings = km_accounts( $year, $object_id );
	$total    = array_sum( array_column( $bookings, 'price' ) );
	$paid     = array_sum( array_column( array_filter( $bookings, function ( $booking ) {
		return '' !== $booking['paid'];
	} ), 'price' ) );
	$this_year = (int) current_time( 'Y' );
	?>
	<div class="wrap"><h1><?php esc_html_e( 'Accounting', 'kiss-miete' ); ?></h1>
	<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
		<input type="hidden" name="post_type" value="km_object"><input type="hidden" name="page" value="km_accounts">
		<select name="jahr" aria-label="<?php esc_attr_e( 'Year', 'kiss-miete' ); ?>">
			<?php for ( $y = $this_year + 1; $y >= $this_year - 10; $y-- ) : ?>
				<option <?php selected( $year, (string) $y ); ?>><?php echo (int) $y; ?></option>
			<?php endfor; ?>
		</select>
		<select name="objekt" aria-label="<?php esc_attr_e( 'Rental object', 'kiss-miete' ); ?>"><option value=""><?php esc_html_e( 'All objects', 'kiss-miete' ); ?></option>
			<?php foreach ( km_objects( array( 'publish', 'draft', 'private' ) ) as $object ) : ?>
				<option value="<?php echo (int) $object->ID; ?>" <?php selected( $object_id, $object->ID ); ?>><?php echo esc_html( $object->post_title ); ?></option>
			<?php endforeach; ?>
		</select>
		<button class="button"><?php esc_html_e( 'Show', 'kiss-miete' ); ?></button>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( "admin-post.php?action=km_csv&jahr=$year&objekt=$object_id" ), 'km_csv' ) ); ?>"><?php esc_html_e( 'Export for Excel', 'kiss-miete' ); ?></a>
	</form>
	<table class="widefat striped km-table"><thead><tr>
		<th><?php esc_html_e( 'Rental period', 'kiss-miete' ); ?></th><th><?php esc_html_e( 'Rental object', 'kiss-miete' ); ?></th><th><?php esc_html_e( 'Tenant', 'kiss-miete' ); ?></th><th class="km-right"><?php esc_html_e( 'Amount', 'kiss-miete' ); ?></th><th><?php esc_html_e( 'Paid on', 'kiss-miete' ); ?></th>
	</tr></thead><tbody>
	<?php foreach ( $bookings as $booking ) : ?>
		<tr><td><a href="<?php echo esc_url( get_edit_post_link( $booking['id'] ) ); ?>"><?php echo esc_html( km_period( $booking['from'], $booking['to'] ) ); ?></a></td>
			<td><?php echo esc_html( get_post_field( 'post_title', $booking['object'], 'raw' ) ); ?></td>
			<td><?php echo esc_html( $booking['name'] ); ?></td>
			<td class="km-right"><?php echo esc_html( km_money( $booking['price'] ) ); ?></td>
			<td><?php echo $booking['paid'] ? esc_html( km_date( $booking['paid'] ) ) : km_action_link( $booking['id'], 'paid', __( 'Mark as paid', 'kiss-miete' ) ); // phpcs:ignore -- in km_action_link maskiert. ?></td></tr>
	<?php endforeach; ?>
	<?php if ( ! $bookings ) : ?>
		<tr><td colspan="5"><?php esc_html_e( 'No confirmed bookings in this year.', 'kiss-miete' ); ?></td></tr>
	<?php endif; ?>
	</tbody><tfoot>
		<?php foreach ( array( array( __( 'Total', 'kiss-miete' ), $total ), array( __( 'of which paid', 'kiss-miete' ), $paid ), array( __( 'of which open', 'kiss-miete' ), $total - $paid ) ) as $line ) : ?>
			<tr><th colspan="3"><?php echo esc_html( $line[0] ); ?></th><th class="km-right"><?php echo esc_html( km_money( $line[1] ) ); ?></th><th></th></tr>
		<?php endforeach; ?>
	</tfoot></table></div>
	<?php
}

/** Text für Excel: Ein Feld, das mit = + - @ beginnt, würde sonst als Formel ausgeführt. */
function km_csv_cell( $text ) {
	$text = (string) $text;
	return '"' . str_replace( '"', '""', preg_match( '/^[=+\-@\t\r]/', $text ) ? "'" . $text : $text ) . '"';
}

add_action( 'admin_post_km_csv', function () {
	km_check_form( 'km_csv' );
	list( $year, $object_id ) = km_accounts_filter();
	$rows = array( array( __( 'From', 'kiss-miete' ), __( 'To', 'kiss-miete' ), __( 'Rental object', 'kiss-miete' ), __( 'Tenant', 'kiss-miete' ), __( 'Amount', 'kiss-miete' ) . ' ' . km_setting( 'currency' ), __( 'Paid on', 'kiss-miete' ) ) );
	foreach ( km_accounts( $year, $object_id ) as $booking ) {
		$rows[] = array( $booking['from'], $booking['to'], get_post_field( 'post_title', $booking['object'], 'raw' ), $booking['name'], km_plain_money( $booking['price'] ), $booking['paid'] );
	}
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="abrechnung-' . $year . '.csv"' );
	echo "\xEF\xBB\xBF"; // Damit Excel die Umlaute erkennt.
	foreach ( $rows as $row ) {
		echo implode( ';', array_map( 'km_csv_cell', $row ) ) . "\r\n"; // phpcs:ignore -- CSV, kein HTML.
	}
	exit;
} );

/* ---------- Einstellungen ---------- */

function km_page_settings() {
	?>
	<div class="wrap"><h1><?php esc_html_e( 'Settings', 'kiss-miete' ); ?></h1>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="km_settings"><?php wp_nonce_field( 'km_settings' ); ?>
		<table class="form-table">
			<tr><th><label for="km_landlord"><?php esc_html_e( 'Landlord', 'kiss-miete' ); ?></label></th><td><textarea id="km_landlord" name="km_landlord" rows="4" class="regular-text"><?php echo esc_textarea( km_setting( 'landlord' ) ); ?></textarea><p class="description"><?php esc_html_e( 'Name and address, for contract and emails', 'kiss-miete' ); ?></p></td></tr>
			<tr><th><label for="km_email"><?php esc_html_e( 'Send requests to', 'kiss-miete' ); ?></label></th><td><input type="email" id="km_email" name="km_email" class="regular-text" value="<?php echo esc_attr( km_setting( 'email' ) ); ?>" required></td></tr>
			<tr><th><label for="km_currency"><?php esc_html_e( 'Currency', 'kiss-miete' ); ?></label></th><td><input type="text" id="km_currency" name="km_currency" class="small-text" maxlength="5" value="<?php echo esc_attr( km_setting( 'currency' ) ); ?>"></td></tr>
			<tr><th><?php esc_html_e( 'Public holidays', 'kiss-miete' ); ?></th><td><fieldset class="km-holidays">
				<?php foreach ( km_holiday_list() as $key => $holiday ) : ?>
					<label><input type="checkbox" name="km_holidays[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) km_setting( 'holidays' ), true ) ); ?>> <?php echo esc_html( $holiday[0] ); ?></label>
				<?php endforeach; ?>
			</fieldset></td></tr>
			<tr><th><label for="km_own_days"><?php esc_html_e( 'Other days at holiday price', 'kiss-miete' ); ?></label></th><td><textarea id="km_own_days" name="km_own_days" rows="4" class="regular-text" placeholder="12-06&#10;2027-05-08"><?php echo esc_textarea( km_setting( 'own_days' ) ); ?></textarea><p class="description"><?php esc_html_e( 'One per line: month-day for every year (12-06) or a full date (2027-05-08)', 'kiss-miete' ); ?></p></td></tr>
			<tr><th><label for="km_months"><?php esc_html_e( 'Delete personal data', 'kiss-miete' ); ?></label></th><td><input type="number" min="0" max="180" id="km_months" name="km_months" class="small-text" value="<?php echo (int) km_setting( 'months' ); ?>"> <?php esc_html_e( 'months after the rental', 'kiss-miete' ); ?><p class="description"><?php esc_html_e( 'Object, date and amount stay for the accounting. 0 = never delete.', 'kiss-miete' ); ?></p></td></tr>
		</table>
		<?php submit_button(); ?>
	</form></div>
	<?php
}

add_action( 'admin_post_km_settings', function () {
	km_check_form( 'km_settings' );
	$own = array_filter( preg_split( '/\s+/', km_post_text( 'km_own_days' ), -1, PREG_SPLIT_NO_EMPTY ), function ( $day ) {
		return km_clean_date( 5 === strlen( $day ) ? '2024-' . $day : $day );
	} );
	$email = sanitize_email( km_post( 'km_email' ) );
	update_option( 'km_settings', array(
		'landlord' => km_post_text( 'km_landlord' ),
		'email'    => is_email( $email ) ? $email : km_setting( 'email' ),
		'currency' => mb_substr( km_post( 'km_currency' ), 0, 5 ) ?: 'CHF',
		'holidays' => array_values( array_intersect( array_keys( km_holiday_list() ), isset( $_POST['km_holidays'] ) && is_array( $_POST['km_holidays'] ) ? array_filter( wp_unslash( $_POST['km_holidays'] ), 'is_string' ) : array() ) ), // phpcs:ignore -- nur bekannte Werte.
		'own_days' => implode( "\n", array_slice( $own, 0, 200 ) ),
		'months'   => min( 180, max( 0, (int) km_post( 'km_months' ) ) ),
	) );
	km_notice( __( 'Saved.', 'kiss-miete' ) );
	wp_safe_redirect( km_page_url( 'km_settings' ) );
	exit;
} );
