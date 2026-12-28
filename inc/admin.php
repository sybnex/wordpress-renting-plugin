<?php
/** Verwaltung: Formular der Objekte, Formular und Liste der Buchungen. */

defined( 'ABSPATH' ) || exit;

add_filter( 'use_block_editor_for_post_type', function ( $use, $type ) {
	return in_array( $type, array( 'km_object', 'km_booking' ), true ) ? false : $use;
}, 100, 2 );

add_action( 'admin_enqueue_scripts', function () {
	$screen = get_current_screen();
	if ( $screen && ( in_array( $screen->post_type, array( 'km_object', 'km_booking' ), true ) || false !== strpos( $screen->id, 'km_' ) ) ) {
		wp_enqueue_style( 'km-admin', KM_URL . 'assets/admin.css', array(), KM_VERSION );
	}
} );

/** Meldung auf der nächsten Seite. */
function km_notice( $text, $type = 'success' ) {
	$key       = 'km_notice_' . get_current_user_id();
	$notices   = array_filter( (array) get_transient( $key ), 'is_array' );
	$notices[] = array( $text, $type );
	set_transient( $key, $notices, 60 );
}
add_action( 'admin_notices', function () {
	$notices = array_filter( (array) get_transient( 'km_notice_' . get_current_user_id() ), 'is_array' );
	delete_transient( 'km_notice_' . get_current_user_id() );
	foreach ( $notices as $notice ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $notice[1] ), esc_html( $notice[0] ) );
	}
} );

// Bei Buchungen sagt km_notice(), was passiert ist; "Beitrag veröffentlicht" wäre bei einem Konflikt falsch.
add_filter( 'post_updated_messages', function ( $messages ) {
	$messages['km_booking'] = array_fill( 0, 11, '' );
	return $messages;
} );

function km_post( $key ) {
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? km_tidy( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore -- Aufrufer prüft die Nonce.
}
function km_post_text( $key ) {
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? km_tidy( sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ), true ) : ''; // phpcs:ignore -- Aufrufer prüft die Nonce.
}
/** Betrag aus einem Formular. Was sich nicht lesen lässt, wird gemeldet statt still verworfen. */
function km_post_money( $key ) {
	$cents = km_parse_money( km_post( $key ) );
	if ( '' === $cents && '' !== km_post( $key ) ) {
		/* translators: %s: what was typed */
		km_notice( sprintf( __( 'This is not a valid amount and was ignored: %s', 'kiss-miete' ), km_post( $key ) ), 'error' );
	}
	return $cents;
}

/** Darf dieses Speichern unsere Felder schreiben? */
function km_can_save( $post_id ) {
	return isset( $_POST['km_nonce'], $_POST['post_ID'] ) && wp_verify_nonce( sanitize_key( $_POST['km_nonce'] ), 'km_save' )
		&& ! ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) && (int) $_POST['post_ID'] === $post_id && current_user_can( 'edit_post', $post_id );
}

/* ---------- Mietobjekt ---------- */

add_action( 'edit_form_after_title', function ( $post ) {
	if ( 'km_object' !== $post->post_type ) {
		return;
	}
	$new    = 'auto-draft' === $post->post_status;
	$meta   = function ( $key ) use ( $post ) {
		return get_post_meta( $post->ID, '_km_' . $key, true );
	};
	$prices = (array) $meta( 'prices' );
	$keeper = (string) $meta( 'keeper' );
	$money  = function ( $name, $cents ) {
		return '<input type="text" inputmode="decimal" class="km-money" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( km_plain_money( $cents ) ) . '">';
	};
	wp_nonce_field( 'km_save', 'km_nonce' );
	?>
	<div class="postbox km-form">
		<div class="km-row"><strong><?php echo esc_html( sprintf( /* translators: %s: currency */ __( 'Price per day (%s)', 'kiss-miete' ), km_setting( 'currency' ) ) ); ?></strong>
			<div>
				<?php for ( $n = 1; $n <= 7; $n++ ) : ?>
					<label class="km-day"><?php echo esc_html( km_format( 'D', '2024-01-0' . $n ) ); ?><input type="text" inputmode="decimal" name="km_price_<?php echo (int) $n; ?>" value="<?php echo esc_attr( km_plain_money( isset( $prices[ $n ] ) ? $prices[ $n ] : '' ) ); ?>"></label>
				<?php endfor; ?>
				<label class="km-day"><?php esc_html_e( 'Holiday', 'kiss-miete' ); ?><input type="text" inputmode="decimal" name="km_price_holiday" value="<?php echo esc_attr( km_plain_money( isset( $prices['holiday'] ) ? $prices['holiday'] : '' ) ); ?>"></label>
				<p class="description"><?php esc_html_e( 'Empty weekday = cannot be rented on this day. Empty holiday = same price as the weekday. 0 = free of charge.', 'kiss-miete' ); ?></p>
			</div></div>
		<div class="km-row"><strong><?php esc_html_e( 'Rental period', 'kiss-miete' ); ?></strong>
			<div>
				<label><?php esc_html_e( 'from', 'kiss-miete' ); ?> <input type="number" min="1" max="90" name="km_min_days" value="<?php echo (int) km_limit( $post->ID, 'min_days' ); ?>"></label>
				<label><?php esc_html_e( 'to', 'kiss-miete' ); ?> <input type="number" min="1" max="90" name="km_max_days" value="<?php echo (int) km_limit( $post->ID, 'max_days' ); ?>"> <?php esc_html_e( 'days', 'kiss-miete' ); ?></label>
			</div></div>
		<div class="km-row"><strong><?php esc_html_e( 'Book online', 'kiss-miete' ); ?></strong>
			<div>
				<label><?php esc_html_e( 'at least', 'kiss-miete' ); ?> <input type="number" min="0" max="365" name="km_lead" value="<?php echo (int) km_limit( $post->ID, 'lead' ); ?>"> <?php esc_html_e( 'days ahead', 'kiss-miete' ); ?></label>
				<label><?php esc_html_e( 'at most', 'kiss-miete' ); ?> <input type="number" min="1" max="24" name="km_months" value="<?php echo (int) km_limit( $post->ID, 'months' ); ?>"> <?php esc_html_e( 'months ahead', 'kiss-miete' ); ?></label>
			</div></div>
		<div class="km-row"><label for="km_cancel"><?php esc_html_e( 'Cancel online', 'kiss-miete' ); ?></label>
			<div><input type="number" min="0" max="365" id="km_cancel" name="km_cancel" value="<?php echo (int) km_limit( $post->ID, 'cancel' ); ?>"> <?php esc_html_e( 'days before the start at the latest', 'kiss-miete' ); ?></div></div>
		<div class="km-row"><label for="km_times"><?php esc_html_e( 'Handover and return', 'kiss-miete' ); ?></label>
			<div><input type="text" class="regular-text" id="km_times" name="km_times" placeholder="<?php esc_attr_e( 'e.g. 09:00 to 08:00 on the next day', 'kiss-miete' ); ?>" value="<?php echo esc_attr( $meta( 'times' ) ); ?>"></div></div>
		<div class="km-row"><label for="km_discount"><?php esc_html_e( 'Discount', 'kiss-miete' ); ?></label>
			<div><?php echo $money( 'km_discount', $meta( 'discount' ) ); // phpcs:ignore -- oben maskiert. ?>
				<input type="text" class="regular-text" name="km_discount_label" aria-label="<?php esc_attr_e( 'Discount for', 'kiss-miete' ); ?>" placeholder="<?php esc_attr_e( 'for whom, e.g. club members', 'kiss-miete' ); ?>" value="<?php echo esc_attr( $meta( 'discount_label' ) ); ?>">
				<span class="description"><?php esc_html_e( 'per booking', 'kiss-miete' ); ?></span></div></div>
		<div class="km-row"><label for="km_deposit"><?php esc_html_e( 'Deposit', 'kiss-miete' ); ?></label>
			<div><?php echo $money( 'km_deposit', $meta( 'deposit' ) ); // phpcs:ignore -- oben maskiert. ?> <span class="description"><?php esc_html_e( 'is only shown, not added to the price', 'kiss-miete' ); ?></span></div></div>
		<div class="km-row"><label for="km_keeper"><?php esc_html_e( 'Handover by', 'kiss-miete' ); ?></label>
			<div><select id="km_keeper" name="km_keeper">
				<option value=""><?php esc_html_e( 'nobody in particular', 'kiss-miete' ); ?></option>
				<option value="plan" <?php selected( $keeper, 'plan' ); ?>><?php esc_html_e( 'according to the weekly plan', 'kiss-miete' ); ?></option>
				<?php foreach ( km_keepers() as $key => $person ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $keeper, (string) $key ); ?>><?php echo esc_html( $person['name'] ); ?></option>
				<?php endforeach; ?>
			</select></div></div>
		<div class="km-row"><label for="km_rules"><?php esc_html_e( 'House rules / instructions', 'kiss-miete' ); ?></label>
			<div><input type="url" class="regular-text" id="km_rules" name="km_rules" placeholder="https://…" value="<?php echo esc_attr( $meta( 'rules' ) ); ?>"> <span class="description"><?php esc_html_e( 'link, e.g. to a PDF in the media library', 'kiss-miete' ); ?></span></div></div>
		<div class="km-row"><label for="km_info"><?php esc_html_e( 'Information with the confirmation', 'kiss-miete' ); ?></label>
			<div><textarea id="km_info" name="km_info" rows="3" placeholder="<?php esc_attr_e( 'e.g. where to leave the key on return', 'kiss-miete' ); ?>"><?php echo esc_textarea( $meta( 'info' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Not shown on the website. Only tenants with a confirmed booking get this text.', 'kiss-miete' ); ?></p></div></div>
		<div class="km-row"><label for="km_contract"><?php esc_html_e( 'Contract', 'kiss-miete' ); ?></label>
			<div><textarea id="km_contract" name="km_contract" rows="14"><?php echo esc_textarea( $new ? km_default_contract() : $meta( 'contract' ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'The text is an example: adapt it, or delete it to rent without a separate contract. These placeholders are filled in:', 'kiss-miete' ); ?> <code>{vermieter} {mieter} {adresse} {objekt} {zeitraum} {zeiten} {preis} {kaution}</code></p></div></div>
	</div>
	<h2><?php esc_html_e( 'Description for the website', 'kiss-miete' ); ?></h2>
	<?php
} );

add_action( 'save_post_km_object', function ( $post_id ) {
	if ( ! km_can_save( $post_id ) ) {
		return;
	}
	$prices = array( 'holiday' => km_post_money( 'km_price_holiday' ) );
	for ( $n = 1; $n <= 7; $n++ ) {
		$prices[ $n ] = km_post_money( 'km_price_' . $n );
	}
	$keeper = km_post( 'km_keeper' );
	$min    = max( 1, (int) km_post( 'km_min_days' ) );
	$fields = array(
		'prices'         => $prices,
		'min_days'       => $min,
		'max_days'       => max( $min, (int) km_post( 'km_max_days' ) ),
		'lead'           => max( 0, (int) km_post( 'km_lead' ) ),
		'cancel'         => max( 0, (int) ( '' === km_post( 'km_cancel' ) ? 14 : km_post( 'km_cancel' ) ) ),
		'months'         => max( 1, (int) km_post( 'km_months' ) ),
		'times'          => km_post( 'km_times' ),
		'discount'       => km_post_money( 'km_discount' ),
		'discount_label' => km_post( 'km_discount_label' ) ?: __( 'Discount', 'kiss-miete' ),
		'deposit'        => km_post_money( 'km_deposit' ),
		'keeper'         => 'plan' === $keeper || isset( km_keepers()[ $keeper ] ) ? $keeper : '',
		'rules'          => isset( $_POST['km_rules'] ) && is_string( $_POST['km_rules'] ) ? esc_url_raw( wp_unslash( $_POST['km_rules'] ), array( 'http', 'https' ) ) : '',
		'contract'       => km_post_text( 'km_contract' ),
		'info'           => km_post_text( 'km_info' ),
	);
	foreach ( $fields as $key => $value ) {
		update_post_meta( $post_id, '_km_' . $key, wp_slash( $value ) );
	}
} );

/* ---------- Buchung ---------- */

add_action( 'add_meta_boxes_km_booking', function () {
	remove_meta_box( 'submitdiv', 'km_booking', 'side' );
	remove_meta_box( 'slugdiv', 'km_booking', 'normal' );
} );

add_action( 'edit_form_after_title', function ( $post ) {
	if ( 'km_booking' !== $post->post_type ) {
		return;
	}
	$new     = 'auto-draft' === $post->post_status;
	$booking = km_get_booking( $post->ID );
	$status  = $booking['status'] ?: 'confirmed';
	$keeper  = $booking['from'] ? km_keeper( $booking['object'], $booking['from'] ) : null;
	$row     = function ( $key, $label, $type = 'text', $more = '' ) use ( $booking ) {
		printf(
			'<div class="km-row"><label for="km_%1$s">%2$s</label><div><input type="%3$s" class="regular-text" id="km_%1$s" name="km_%1$s" value="%4$s"> %5$s</div></div>',
			esc_attr( $key ), esc_html( $label ), esc_attr( $type ), esc_attr( $booking[ $key ] ), wp_kses_post( $more )
		);
	};
	wp_nonce_field( 'km_save', 'km_nonce' );
	?>
	<input type="hidden" name="km_was" value="<?php echo esc_attr( $booking['status'] ); ?>">
	<div class="postbox km-form">
		<div class="km-row"><label for="km_status"><?php esc_html_e( 'Status', 'kiss-miete' ); ?></label>
			<div><select id="km_status" name="km_status">
				<?php foreach ( array_diff_key( km_statuses(), 'pending' === $status ? array() : array( 'pending' => 1 ) ) as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label><input type="checkbox" name="km_inform" value="1" checked> <?php echo esc_html( $new ? __( 'Send the confirmation by email', 'kiss-miete' ) : __( 'Send an email when the status changes', 'kiss-miete' ) ); ?></label></div></div>
		<div class="km-row"><label for="km_text"><?php esc_html_e( 'Text for this email', 'kiss-miete' ); ?></label>
			<div><textarea id="km_text" name="km_text" rows="2" placeholder="<?php esc_attr_e( 'optional, e.g. a reason', 'kiss-miete' ); ?>"></textarea></div></div>
		<div class="km-row"><label for="km_object"><?php esc_html_e( 'Rental object', 'kiss-miete' ); ?></label>
			<div><select id="km_object" name="km_object">
				<?php foreach ( km_objects( array( 'publish', 'draft', 'private' ) ) as $object ) : ?>
					<option value="<?php echo (int) $object->ID; ?>" <?php selected( $booking['object'], $object->ID ); ?>><?php echo esc_html( $object->post_title ); ?></option>
				<?php endforeach; ?>
			</select></div></div>
		<div class="km-row"><label for="km_from"><?php esc_html_e( 'Rental period', 'kiss-miete' ); ?></label>
			<div><input type="date" id="km_from" name="km_from" value="<?php echo esc_attr( $booking['from'] ); ?>" required> <?php esc_html_e( 'to', 'kiss-miete' ); ?>
				<input type="date" name="km_to" aria-label="<?php esc_attr_e( 'To', 'kiss-miete' ); ?>" value="<?php echo esc_attr( $booking['to'] ); ?>"> <span class="description"><?php esc_html_e( 'empty = one day', 'kiss-miete' ); ?></span></div></div>
		<div class="km-row"><label for="km_price"><?php echo esc_html( sprintf( /* translators: %s: currency */ __( 'Price (%s)', 'kiss-miete' ), km_setting( 'currency' ) ) ); ?></label>
			<div><input type="text" inputmode="decimal" class="km-money" id="km_price" name="km_price" value="<?php echo esc_attr( $new ? '' : km_plain_money( $booking['price'] ) ); ?>"> <span class="description"><?php esc_html_e( 'empty = calculate', 'kiss-miete' ); ?></span>
				<label><input type="checkbox" name="km_discount" value="1" <?php checked( $booking['discount'], '1' ); ?>> <?php echo esc_html( $new ? __( 'Discount', 'kiss-miete' ) : ( get_post_meta( $booking['object'], '_km_discount_label', true ) ?: __( 'Discount', 'kiss-miete' ) ) ); ?></label></div></div>
		<?php
		$row( 'paid', __( 'Paid on', 'kiss-miete' ), 'date' );
		$row( 'name', __( 'Name', 'kiss-miete' ) );
		$row( 'email', __( 'Email', 'kiss-miete' ), 'email' );
		$row( 'phone', __( 'Phone', 'kiss-miete' ) );
		$row( 'address', __( 'Address', 'kiss-miete' ) );
		?>
		<?php if ( $booking['message'] ) : ?>
			<div class="km-row"><strong><?php esc_html_e( 'Message', 'kiss-miete' ); ?></strong><div><?php echo nl2br( esc_html( $booking['message'] ) ); ?></div></div>
		<?php endif; ?>
		<div class="km-row"><label for="km_note"><?php esc_html_e( 'Internal note', 'kiss-miete' ); ?></label>
			<div><textarea id="km_note" name="km_note" rows="2"><?php echo esc_textarea( $booking['note'] ); ?></textarea></div></div>
		<?php if ( ! $new ) : ?>
			<div class="km-row"><strong><?php esc_html_e( 'Handover by', 'kiss-miete' ); ?></strong><div><?php echo esc_html( $keeper ? $keeper['name'] : '–' ); ?></div></div>
			<?php if ( $booking['token'] ) : ?>
				<div class="km-row"><strong><?php esc_html_e( 'Page for the tenant', 'kiss-miete' ); ?></strong><div><a href="<?php echo esc_url( km_contract_link( $booking ) ); ?>" target="_blank"><?php esc_html_e( 'View and print', 'kiss-miete' ); ?></a></div></div>
			<?php endif; ?>
		<?php endif; ?>
		<div class="km-row"><span></span><div>
			<button type="submit" name="publish" value="1" class="button button-primary button-large"><?php esc_html_e( 'Save', 'kiss-miete' ); ?></button>
			<?php if ( ! $new ) : ?>
				<a class="submitdelete" href="<?php echo esc_url( get_delete_post_link( $post->ID ) ); ?>"><?php esc_html_e( 'Move to trash', 'kiss-miete' ); ?></a>
			<?php endif; ?>
		</div></div>
	</div>
	<?php
} );

add_action( 'save_post_km_booking', function ( $post_id ) {
	static $busy = false;
	if ( $busy || ! km_can_save( $post_id ) ) {
		return;
	}
	$old    = km_get_booking( $post_id );
	$object = get_post( (int) km_post( 'km_object' ) );
	$from   = km_clean_date( km_post( 'km_from' ) );
	$to     = km_clean_date( km_post( 'km_to' ) ) ?: $from;
	$status = km_post( 'km_status' );
	if ( ! $object || 'km_object' !== $object->post_type || ! $from || $to < $from || km_count_days( $from, $to ) > 366 || ! isset( km_statuses()[ $status ] ) ) {
		km_notice( __( 'Not saved: please check object and period.', 'kiss-miete' ), 'error' );
		return;
	}
	if ( km_post( 'km_was' ) !== $old['status'] ) {
		km_notice( __( 'Not saved: the status has changed in the meantime, for example because the tenant has cancelled. Please check the booking again.', 'kiss-miete' ), 'error' );
		return;
	}
	$discount = '1' === km_post( 'km_discount' ) ? '1' : '';
	$price    = km_post_money( 'km_price' );
	if ( $discount !== $old['discount'] && (string) $price === (string) $old['price'] ) {
		$price = ''; // Rabatt geändert, Preis nicht von Hand: neu berechnen.
	}
	$fields = array(
		'object'   => $object->ID,
		'from'     => $from,
		'to'       => $to,
		'status'   => $status,
		'price'    => '' !== $price ? $price : ( 'blocked' === $status ? 0 : (int) km_total_price( $object->ID, $from, $to, (bool) $discount ) ),
		'discount' => $discount,
		'paid'     => km_clean_date( km_post( 'km_paid' ) ),
		'name'     => km_post( 'km_name' ),
		'email'    => km_clean_email( km_post( 'km_email' ) ),
		'phone'    => km_post( 'km_phone' ),
		'address'  => km_post( 'km_address' ),
		'note'     => km_post_text( 'km_note' ),
	);
	if ( '' === $old['token'] && '' === $old['status'] ) {
		$fields['token']    = bin2hex( random_bytes( 16 ) );
		$fields['contract'] = get_post_meta( $object->ID, '_km_contract', true );
	}
	$saved = km_locked( $object->ID, function () use ( $post_id, $fields ) {
		if ( in_array( $fields['status'], KM_ACTIVE, true ) && ! km_is_free( $fields['object'], $fields['from'], $fields['to'], $post_id ) ) {
			return false;
		}
		km_save_fields( $post_id, $fields );
		return true;
	} );
	if ( ! $saved ) {
		if ( '' === $old['status'] ) {
			km_save_fields( $post_id, array( 'status' => 'cancelled' ) + $fields );
		}
		km_notice( __( 'Not possible: this period is already taken. The booking does not reserve it.', 'kiss-miete' ), 'error' );
		return;
	}
	$busy = true; // wp_update_post ruft diesen Hook noch einmal auf.
	wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_title' => $fields['name'] ?: km_statuses()[ $status ] ) ) );
	if ( $status === $old['status'] || ! km_post( 'km_inform' ) || ! km_inform( $post_id, km_post_text( 'km_text' ) ) ) {
		km_notice( __( 'Saved.', 'kiss-miete' ) );
	}
} );

/** Mail zum neuen Status schicken und sagen, ob es geklappt hat. false, wenn es zu diesem Status keine Mail gibt. */
function km_inform( $id, $text = '' ) {
	$booking = km_get_booking( $id );
	if ( ! in_array( $booking['status'], array( 'confirmed', 'declined', 'cancelled' ), true ) ) {
		return false;
	}
	if ( km_mail_status( $id, $text ) ) {
		delete_post_meta( $id, '_km_mailfail' );
		if ( is_email( $booking['email'] ) ) {
			km_notice( __( 'Saved. The people concerned have been informed by email.', 'kiss-miete' ) );
		} else {
			km_notice( __( 'Saved. There is no email address for the tenant, so please inform them yourself.', 'kiss-miete' ), 'warning' );
		}
	} else {
		update_post_meta( $id, '_km_mailfail', '1' );
		km_notice( __( 'Saved, but the email could not be sent. Please inform the tenant yourself.', 'kiss-miete' ), 'warning' );
	}
	return true;
}

/** Bestätigen, ablehnen, bezahlt: ein Klick in der Liste. */
function km_action_link( $id, $do, $label ) {
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=km_booking&do=' . $do . '&id=' . $id ), 'km_booking_' . $do . $id );
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

add_action( 'admin_post_km_booking', function () {
	$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0;
	$do = isset( $_GET['do'] ) ? sanitize_key( $_GET['do'] ) : '';
	check_admin_referer( 'km_booking_' . $do . $id );
	if ( 'km_booking' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'kiss-miete' ), '', array( 'response' => 403 ) );
	}
	if ( 'paid' === $do ) {
		km_save_fields( $id, array( 'paid' => current_time( 'Y-m-d' ) ) );
	} elseif ( in_array( $do, array( 'confirmed', 'declined' ), true ) && 'requested' === km_get_booking( $id )['status'] ) {
		if ( km_set_status( $id, $do, array( 'requested' ) ) ) {
			km_inform( $id );
		} else {
			km_notice( __( 'Not possible: this period is already taken. The booking does not reserve it.', 'kiss-miete' ), 'error' );
		}
	}
	wp_safe_redirect( wp_get_referer() ?: admin_url( 'edit.php?post_type=km_booking' ) );
	exit;
} );

/* ---------- Liste der Buchungen ---------- */

add_filter( 'manage_km_booking_posts_columns', function () {
	return array(
		'cb'        => '<input type="checkbox">',
		'title'     => __( 'Tenant', 'kiss-miete' ),
		'km_period' => __( 'Rental period', 'kiss-miete' ),
		'km_object' => __( 'Rental object', 'kiss-miete' ),
		'km_status' => __( 'Status', 'kiss-miete' ),
		'km_keeper' => __( 'Handover by', 'kiss-miete' ),
		'km_price'  => __( 'Price', 'kiss-miete' ),
	);
} );

add_action( 'manage_km_booking_posts_custom_column', function ( $column, $id ) {
	$booking = km_get_booking( $id );
	switch ( $column ) {
		case 'km_period':
			echo $booking['from'] ? esc_html( km_period( $booking['from'], $booking['to'] ) ) : '–';
			break;
		case 'km_object':
			echo esc_html( get_post_field( 'post_title', $booking['object'], 'raw' ) );
			break;
		case 'km_status':
			$statuses = km_statuses();
			echo '<span class="km-badge km-' . esc_attr( $booking['status'] ) . '">' . esc_html( isset( $statuses[ $booking['status'] ] ) ? $statuses[ $booking['status'] ] : '–' ) . '</span>';
			if ( get_post_meta( $id, '_km_mailfail', true ) ) {
				echo '<br><strong>' . esc_html__( 'Email not sent', 'kiss-miete' ) . '</strong>';
			}
			break;
		case 'km_keeper':
			$keeper = $booking['from'] ? km_keeper( $booking['object'], $booking['from'] ) : null;
			echo esc_html( $keeper ? $keeper['name'] : '–' );
			break;
		case 'km_price':
			echo esc_html( km_money( $booking['price'] ) );
			if ( 'confirmed' === $booking['status'] && $booking['price'] ) {
				echo '<br>' . ( $booking['paid'] ? esc_html__( 'paid', 'kiss-miete' ) : '<strong>' . esc_html__( 'open', 'kiss-miete' ) . '</strong>' );
			}
	}
}, 10, 2 );

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( 'km_booking' !== $post->post_type || 'trash' === $post->post_status ) {
		return $actions;
	}
	unset( $actions['inline hide-if-no-js'] );
	$booking = km_get_booking( $post->ID );
	$own     = array();
	if ( 'requested' === $booking['status'] ) {
		$own['km_yes'] = km_action_link( $post->ID, 'confirmed', __( 'Confirm', 'kiss-miete' ) );
		$own['km_no']  = km_action_link( $post->ID, 'declined', __( 'Decline', 'kiss-miete' ) );
	} elseif ( 'confirmed' === $booking['status'] && ! $booking['paid'] && $booking['price'] ) {
		$own['km_paid'] = km_action_link( $post->ID, 'paid', __( 'Mark as paid', 'kiss-miete' ) );
	}
	return $own + $actions;
}, 10, 2 );

add_filter( 'bulk_actions-edit-km_booking', function ( $actions ) {
	unset( $actions['edit'] );
	return $actions;
} );
add_filter( 'months_dropdown_results', function ( $months, $type ) {
	return in_array( $type, array( 'km_object', 'km_booking' ), true ) ? array() : $months;
}, 10, 2 );

function km_get_filter( $key ) {
	return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_key( $_GET[ $key ] ) : ''; // phpcs:ignore -- nur Anzeige.
}

add_action( 'restrict_manage_posts', function ( $type ) {
	if ( 'km_booking' !== $type ) {
		return;
	}
	echo '<select name="km_status"><option value="">' . esc_html__( 'All statuses', 'kiss-miete' ) . '</option>';
	foreach ( km_statuses() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( km_get_filter( 'km_status' ), $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select><select name="km_object"><option value="">' . esc_html__( 'All objects', 'kiss-miete' ) . '</option>';
	foreach ( km_objects( array( 'publish', 'draft', 'private' ) ) as $object ) {
		echo '<option value="' . (int) $object->ID . '"' . selected( km_get_filter( 'km_object' ), (string) $object->ID, false ) . '>' . esc_html( $object->post_title ) . '</option>';
	}
	echo '</select>';
} );

add_action( 'pre_get_posts', function ( $query ) {
	if ( ! is_admin() || ! $query->is_main_query() || 'km_booking' !== $query->get( 'post_type' ) ) {
		return;
	}
	$meta = array( 'km_from' => array( 'key' => '_km_from', 'compare' => 'EXISTS' ) );
	foreach ( array( 'km_status', 'km_object' ) as $key ) {
		if ( km_get_filter( $key ) ) {
			$meta[] = array( 'key' => '_' . $key, 'value' => km_get_filter( $key ) );
		}
	}
	$query->set( 'meta_query', $meta );
	if ( ! $query->get( 'orderby' ) ) {
		$query->set( 'orderby', array( 'km_from' => 'DESC' ) );
	}
} );

/* ---------- Aus dem Papierkorb zurückholen ---------- */

add_filter( 'wp_untrash_post_status', function ( $status, $id ) {
	return 'km_booking' === get_post_type( $id ) ? 'publish' : $status;
}, 10, 2 );

// Wurde der Zeitraum inzwischen vergeben, kommt die Buchung als storniert zurück.
add_action( 'untrashed_post', function ( $id ) {
	if ( 'km_booking' !== get_post_type( $id ) ) {
		return;
	}
	$booking = km_get_booking( $id );
	km_locked( $booking['object'], function () use ( $id, $booking ) {
		if ( in_array( $booking['status'], KM_ACTIVE, true ) && ! km_is_free( $booking['object'], $booking['from'], $booking['to'], $id ) ) {
			km_save_fields( $id, array( 'status' => 'cancelled' ) );
			km_notice( __( 'Not possible: this period is already taken. The booking does not reserve it.', 'kiss-miete' ), 'error' );
		}
		return true;
	} );
} );
