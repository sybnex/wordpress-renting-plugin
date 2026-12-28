<?php
/** Website: Objekte anzeigen, Kalender, Anfrageformular, Vertragsseite. */

defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	wp_register_style( 'km', KM_URL . 'assets/kiss-miete.css', array(), KM_VERSION );
	wp_register_script( 'km', KM_URL . 'assets/kiss-miete.js', array(), KM_VERSION, true );
	wp_register_script( 'km-block', KM_URL . 'assets/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), KM_VERSION, true );
	add_shortcode( 'miete', 'km_shortcode' );
	register_block_type( 'kiss/miete', array(
		'api_version'     => 3,
		'title'           => __( 'Rental', 'kiss-miete' ),
		'category'        => 'widgets',
		'icon'            => 'admin-home',
		'description'     => __( 'All rental objects, or calendar and request form of one object.', 'kiss-miete' ),
		'attributes'      => array( 'objekt' => array( 'type' => 'string', 'default' => '' ) ),
		'supports'        => array( 'html' => false, 'align' => array( 'wide', 'full' ) ),
		'editor_script'   => 'km-block',
		'style'           => 'km',
		'render_callback' => function ( $attributes ) {
			return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), km_shortcode( $attributes ) );
		},
	) );
} );

add_action( 'enqueue_block_editor_assets', function () {
	$options = array( array( 'label' => __( 'All objects', 'kiss-miete' ), 'value' => '' ) );
	foreach ( km_objects() as $object ) {
		$options[] = array( 'label' => $object->post_title, 'value' => $object->post_name );
	}
	$data = array( 'objekte' => $options, 'titel' => __( 'Rental object', 'kiss-miete' ) );
	wp_add_inline_script( 'km-block', 'window.kmMiete = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
} );

function km_objects( $status = 'publish' ) {
	return get_posts( array( 'post_type' => 'km_object', 'post_status' => $status, 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC', 'has_password' => false ) );
}

/** [miete] zeigt alle Objekte, [miete objekt="slug"] Kalender und Formular eines Objekts. */
function km_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'objekt' => '' ), $atts, 'miete' );
	wp_enqueue_style( 'km' );
	if ( '' === $atts['objekt'] ) {
		return km_render_list();
	}
	$object = get_page_by_path( sanitize_title( $atts['objekt'] ), OBJECT, 'km_object' );
	return $object && 'publish' === $object->post_status && ! $object->post_password ? km_render_booking( $object->ID ) : '';
}

function km_render_list() {
	$html = '';
	foreach ( km_objects() as $object ) {
		$prices = array_filter( (array) get_post_meta( $object->ID, '_km_prices', true ), 'is_numeric' );
		$html  .= sprintf(
			'<li><a href="%s">%s<strong>%s</strong></a>%s%s</li>',
			esc_url( get_permalink( $object ) ),
			get_the_post_thumbnail( $object, 'medium_large' ),
			esc_html( $object->post_title ),
			$object->post_excerpt ? '<span>' . esc_html( wp_strip_all_tags( $object->post_excerpt ) ) . '</span>' : '',
			/* translators: %s: price */
			$prices ? '<span>' . esc_html( sprintf( min( $prices ) === max( $prices ) ? __( '%s per day', 'kiss-miete' ) : __( 'from %s per day', 'kiss-miete' ), km_money( min( $prices ) ) ) ) . '</span>' : ''
		);
	}
	return $html ? '<ul class="km-list">' . $html . '</ul>' : '<p>' . esc_html__( 'There is nothing to rent at the moment.', 'kiss-miete' ) . '</p>';
}

add_filter( 'the_content', function ( $content ) {
	if ( ! is_singular( 'km_object' ) || get_the_ID() !== get_queried_object_id() || doing_filter( 'get_the_excerpt' ) || post_password_required() ) {
		return $content;
	}
	wp_enqueue_style( 'km' );
	return $content . km_render_booking( get_the_ID() );
} );

/* ---------- Preise, Kalender, Formular ---------- */

function km_render_booking( $object_id ) {
	global $km_form;
	wp_enqueue_style( 'km' );
	wp_enqueue_script( 'km' );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true ); // Belegte Tage sollen nicht aus einem Cache kommen.
	}
	$html = '<div class="km-booking" id="km-' . $object_id . '">';
	if ( isset( $_GET['km_ok'] ) && (string) $object_id === $_GET['km_ok'] ) {
		$html .= '<p class="km-ok" role="status">' . esc_html__( 'Almost done! We have sent you an email. Please open the link in it within one hour and confirm your request there. Only then do we receive it.', 'kiss-miete' ) . '</p>';
	}
	return $html . km_render_prices( $object_id ) . km_render_calendar( $object_id ) . km_render_form( $object_id, isset( $km_form[ $object_id ] ) ? $km_form[ $object_id ] : array() ) . '</div>';
}

/** Preistabelle; gleiche Preise an aufeinanderfolgenden Tagen werden zusammengefasst. */
function km_render_prices( $object_id ) {
	$prices = (array) get_post_meta( $object_id, '_km_prices', true );
	$rows   = array();
	for ( $n = 1; $n <= 7; $n++ ) {
		$price = isset( $prices[ $n ] ) ? $prices[ $n ] : '';
		$name  = km_format( 'l', '2024-01-0' . $n ); // Der 1. Januar 2024 war ein Montag.
		$last  = count( $rows ) - 1;
		if ( $rows && $rows[ $last ][2] === $price ) {
			$rows[ $last ][1] = $name;
		} else {
			$rows[] = array( $name, $name, $price );
		}
	}
	$html = '<table class="km-prices"><tbody>';
	$row  = function ( $label, $value ) {
		return '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
	};
	foreach ( $rows as $r ) {
		if ( '' !== $r[2] ) {
			$html .= $row( $r[0] === $r[1] ? $r[0] : $r[0] . ' – ' . $r[1], km_money( $r[2] ) );
		}
	}
	if ( isset( $prices['holiday'] ) && '' !== $prices['holiday'] ) {
		$html .= $row( __( 'Public holidays', 'kiss-miete' ), km_money( $prices['holiday'] ) );
	}
	$discount = (int) get_post_meta( $object_id, '_km_discount', true );
	if ( $discount ) {
		$html .= $row( get_post_meta( $object_id, '_km_discount_label', true ), '– ' . km_money( $discount ) );
	}
	$deposit = (int) get_post_meta( $object_id, '_km_deposit', true );
	if ( $deposit ) {
		$html .= $row( __( 'Deposit', 'kiss-miete' ), km_money( $deposit ) );
	}
	$times = get_post_meta( $object_id, '_km_times', true );
	if ( $times ) {
		$html .= $row( __( 'Handover and return', 'kiss-miete' ), $times );
	}
	/* translators: %d: number of days */
	$html .= $row( __( 'Cancel online', 'kiss-miete' ), sprintf( __( 'up to %d days before the start', 'kiss-miete' ), km_limit( $object_id, 'cancel' ) ) );
	return $html . '</tbody></table>';
}

/** Alle buchbaren Monate; das Skript zeigt einen nach dem anderen. */
function km_render_calendar( $object_id ) {
	global $wp_locale;
	$first = km_first_day( $object_id );
	$last  = km_last_day( $object_id );
	$taken = km_taken_days( $object_id, $first, $last );
	$start = (int) get_option( 'start_of_week', 1 );
	$head  = '';
	for ( $i = 0; $i < 7; $i++ ) {
		$name  = $wp_locale->get_weekday( ( $start + $i ) % 7 );
		$head .= '<th scope="col" abbr="' . esc_attr( $name ) . '">' . esc_html( $wp_locale->get_weekday_abbrev( $name ) ) . '</th>';
	}
	$html = '<div class="km-calendar"><div class="km-nav" hidden><button type="button" aria-label="' . esc_attr__( 'Previous month', 'kiss-miete' ) . '">‹</button><button type="button" aria-label="' . esc_attr__( 'Next month', 'kiss-miete' ) . '">›</button></div>';
	for ( $month = substr( $first, 0, 8 ) . '01'; $month <= $last; $month = substr( km_add_days( $month, 31 ), 0, 8 ) . '01' ) {
		$html .= '<table class="km-month"><caption>' . esc_html( km_format( 'F Y', $month ) ) . '</caption><thead><tr>' . $head . '</tr></thead><tbody><tr>';
		$pad   = ( (int) gmdate( 'w', strtotime( $month . ' UTC' ) ) - $start + 7 ) % 7;
		$html .= str_repeat( '<td></td>', $pad );
		$days  = (int) gmdate( 't', strtotime( $month . ' UTC' ) );
		for ( $n = 1; $n <= $days; $n++ ) {
			$day   = substr( $month, 0, 8 ) . sprintf( '%02d', $n );
			$price = $day < $first || isset( $taken[ $day ] ) ? null : km_day_price( $object_id, $day );
			if ( null !== $price ) {
				$html .= sprintf(
					'<td><button type="button" data-day="%s" data-price="%d" aria-label="%s">%d<small>%s</small></button></td>',
					$day, $price, esc_attr( km_date( $day ) . ', ' . km_money( $price ) ), $n, esc_html( number_format_i18n( $price / 100, $price % 100 ? 2 : 0 ) )
				);
			} elseif ( isset( $taken[ $day ] ) ) {
				$html .= '<td class="km-taken"><span>' . $n . '</span><small>' . esc_html__( 'taken', 'kiss-miete' ) . '</small></td>';
			} else {
				$html .= '<td class="km-off"><span>' . $n . '</span></td>';
			}
			if ( 0 === ( $pad + $n ) % 7 && $n < $days ) {
				$html .= '</tr><tr>';
			}
		}
		$html .= '</tr></tbody></table>';
	}
	return $html . '</div>';
}

function km_render_form( $object_id, $form ) {
	$value    = function ( $key ) use ( $form ) {
		return isset( $form['fields'][ $key ] ) ? $form['fields'][ $key ] : '';
	};
	$id       = 'km-' . $object_id . '-';
	$max      = max( km_limit( $object_id, 'min_days' ), km_limit( $object_id, 'max_days' ) );
	$discount = (int) get_post_meta( $object_id, '_km_discount', true );
	$rules    = get_post_meta( $object_id, '_km_rules', true );
	$contract = get_post_meta( $object_id, '_km_contract', true );
	$range    = 'min="' . km_first_day( $object_id ) . '" max="' . km_last_day( $object_id ) . '" required';
	ob_start();
	?>
	<form class="km-form" method="post" action="#km-<?php echo (int) $object_id; ?>" data-max="<?php echo (int) $max; ?>" data-min="<?php echo (int) km_limit( $object_id, 'min_days' ); ?>" data-discount="<?php echo (int) $discount; ?>" data-currency="<?php echo esc_attr( km_setting( 'currency' ) ); ?>" data-taken="<?php esc_attr_e( 'Not every day of this period is free.', 'kiss-miete' ); ?>">
		<h2><?php esc_html_e( 'Request', 'kiss-miete' ); ?></h2>
		<?php if ( ! empty( $form['error'] ) ) : ?>
			<p class="km-error" role="alert"><?php echo esc_html( $form['error'] ); ?></p>
		<?php endif; ?>
		<input type="hidden" name="km_request" value="<?php echo (int) $object_id; ?>">
		<div class="km-fields">
			<p><label for="<?php echo esc_attr( $id ); ?>from"><?php echo esc_html( $max > 1 ? __( 'From', 'kiss-miete' ) : __( 'Date', 'kiss-miete' ) ); ?></label>
				<input type="date" id="<?php echo esc_attr( $id ); ?>from" name="km_from" value="<?php echo esc_attr( $value( 'from' ) ); ?>" <?php echo $range; // phpcs:ignore -- nur geprüfte Daten. ?>></p>
			<?php if ( $max > 1 ) : ?>
				<p><label for="<?php echo esc_attr( $id ); ?>to"><?php esc_html_e( 'To', 'kiss-miete' ); ?></label>
					<input type="date" id="<?php echo esc_attr( $id ); ?>to" name="km_to" value="<?php echo esc_attr( $value( 'to' ) ); ?>" <?php echo $range; // phpcs:ignore -- nur geprüfte Daten. ?>></p>
			<?php endif; ?>
			<?php
			$inputs = array(
				'name'    => array( __( 'Name', 'kiss-miete' ), 'text', 'name', 100 ),
				'email'   => array( __( 'Email', 'kiss-miete' ), 'email', 'email', 100 ),
				'phone'   => array( __( 'Phone', 'kiss-miete' ), 'tel', 'tel', 40 ),
				'address' => array( __( 'Address (street, postcode, town)', 'kiss-miete' ), 'text', 'street-address', 200 ),
			);
			foreach ( $inputs as $key => $input ) :
				?>
				<p><label for="<?php echo esc_attr( $id . $key ); ?>"><?php echo esc_html( $input[0] ); ?></label>
					<input type="<?php echo esc_attr( $input[1] ); ?>" id="<?php echo esc_attr( $id . $key ); ?>" name="km_<?php echo esc_attr( $key ); ?>" autocomplete="<?php echo esc_attr( $input[2] ); ?>" maxlength="<?php echo (int) $input[3]; ?>" value="<?php echo esc_attr( $value( $key ) ); ?>" required></p>
			<?php endforeach; ?>
			<p class="km-wide"><label for="<?php echo esc_attr( $id ); ?>message"><?php esc_html_e( 'Message (optional)', 'kiss-miete' ); ?></label>
				<textarea id="<?php echo esc_attr( $id ); ?>message" name="km_message" rows="3" maxlength="2000"><?php echo esc_textarea( $value( 'message' ) ); ?></textarea></p>
		</div>
		<p class="km-trap" aria-hidden="true"><label>Website <input type="text" name="km_website" tabindex="-1" autocomplete="off"></label></p>
		<?php if ( $discount ) : ?>
			<p><label><input type="checkbox" name="km_discount" value="1" <?php checked( $value( 'discount' ), '1' ); ?>> <?php echo esc_html( get_post_meta( $object_id, '_km_discount_label', true ) . ' (– ' . km_money( $discount ) . ')' ); ?></label></p>
		<?php endif; ?>
		<?php if ( $contract ) : ?>
		<details>
			<summary><?php esc_html_e( 'Read the contract', 'kiss-miete' ); ?></summary>
			<div class="km-contract"><?php echo nl2br( esc_html( km_fill_contract( $contract, $object_id ) ) ); ?></div>
		</details>
		<?php endif; ?>
		<?php if ( $rules ) : ?>
			<p><a href="<?php echo esc_url( $rules ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'House rules / instructions', 'kiss-miete' ); ?></a></p>
		<?php endif; ?>
		<?php if ( $contract || $rules ) : ?>
			<p><label><input type="checkbox" name="km_accept" value="1" required> <?php echo esc_html( $contract && $rules ? __( 'I accept the contract and the rules.', 'kiss-miete' ) : ( $contract ? __( 'I accept the contract.', 'kiss-miete' ) : __( 'I accept the rules.', 'kiss-miete' ) ) ); ?></label></p>
		<?php endif; ?>
		<p class="km-total" aria-live="polite" hidden><?php esc_html_e( 'Price:', 'kiss-miete' ); ?> <strong></strong></p>
		<p><button type="submit" class="wp-element-button"><?php esc_html_e( 'Send request', 'kiss-miete' ); ?></button></p>
		<p class="km-note"><?php esc_html_e( 'The request is free of charge. The booking becomes binding with our confirmation. We only use your details for this rental.', 'kiss-miete' ); ?></p>
	</form>
	<?php
	return ob_get_clean();
}

/* ---------- Anfrage entgegennehmen ---------- */

// Nach Plugins, die eine Website nur für Angemeldete freigeben (Standard: 10).
add_action( 'template_redirect', function () {
	if ( ! isset( $_POST['km_request'] ) || ! is_string( $_POST['km_request'] ) ) {
		return;
	}
	global $km_form;
	$object = get_post( (int) $_POST['km_request'] );
	if ( ! $object || 'km_object' !== $object->post_type || 'publish' !== $object->post_status || $object->post_password ) {
		return;
	}
	$text   = function ( $key, $length ) {
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? km_tidy( mb_substr( km_tidy( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ), 0, $length ) ) : '';
	};
	$from   = km_clean_date( $text( 'km_from', 10 ) );
	$fields = array(
		'object'   => $object->ID,
		'from'     => $from,
		'to'       => isset( $_POST['km_to'] ) ? km_clean_date( $text( 'km_to', 10 ) ) : $from,
		'name'     => $text( 'km_name', 100 ),
		'email'    => str_replace( ' ', '', $text( 'km_email', 100 ) ),
		'phone'    => $text( 'km_phone', 40 ),
		'address'  => $text( 'km_address', 200 ),
		'message'  => isset( $_POST['km_message'] ) && is_string( $_POST['km_message'] ) ? mb_substr( km_tidy( sanitize_textarea_field( wp_unslash( $_POST['km_message'] ) ), true ), 0, 2000 ) : '',
		'discount' => $text( 'km_discount', 1 ) && (int) get_post_meta( $object->ID, '_km_discount', true ) ? '1' : '',
	);

	$error = km_check_period( $object->ID, $fields['from'], $fields['to'] );
	if ( '' === $error && ( ! $fields['name'] || ! km_clean_email( $fields['email'] ) || ! $fields['phone'] || ! $fields['address'] ) ) {
		$error = __( 'Please fill in name, email, phone and address.', 'kiss-miete' );
	}
	// Der Name steht in der Mail an die angegebene Adresse: keine Links, sonst liesse sich das Formular für Werbung missbrauchen.
	if ( '' === $error && ( preg_match( '#://|www\.|@|[<>]#i', $fields['name'] ) || ! preg_match( '/\p{L}/u', $fields['name'] ) || ! preg_match( '/\p{L}/u', $fields['address'] ) || preg_match_all( '/\d/', $fields['phone'] ) < 6 ) ) {
		$error = __( 'Please check name, phone and address.', 'kiss-miete' );
	}
	$contract = get_post_meta( $object->ID, '_km_contract', true );
	$accept   = $contract || get_post_meta( $object->ID, '_km_rules', true );
	if ( '' === $error && $accept && ! $text( 'km_accept', 1 ) ) {
		$error = __( 'Please accept the conditions.', 'kiss-miete' );
	}
	if ( '' === $error && '' !== $text( 'km_website', 10 ) ) {
		$error = __( 'The request could not be sent.', 'kiss-miete' ); // Unsichtbares Feld, das nur Programme ausfüllen.
	}
	if ( '' === $error && km_too_many( $fields['email'] ) ) {
		$error = __( 'Too many requests. Please try again later or contact us directly.', 'kiss-miete' );
	}
	if ( '' === $error ) {
		$id = km_create_booking( $fields + array(
			'status'   => 'pending',
			'created'  => time(),
			'price'    => km_total_price( $object->ID, $fields['from'], $fields['to'], (bool) $fields['discount'] ),
			'contract' => $contract,
			'accepted' => $accept ? current_time( 'Y-m-d H:i' ) : '',
		) );
		if ( $id ) {
			if ( km_mail_verify( $id ) ) {
				wp_safe_redirect( add_query_arg( 'km_ok', $object->ID ) . '#km-' . $object->ID, 303 );
				exit;
			}
			wp_delete_post( $id, true ); // Ohne Mail könnte der Mieter nicht bestätigen.
			$error = __( 'The email could not be sent. Please contact us directly.', 'kiss-miete' );
		} else {
			$error = __( 'Sorry, somebody has just booked this date. Please choose another one.', 'kiss-miete' );
		}
	}
	$km_form = array( $object->ID => array( 'error' => $error, 'fields' => $fields ) );
}, 20 );

/**
 * Bremse gegen Missbrauch: pro Stunde 5 Anfragen pro Anschluss und 20 insgesamt, dazu 5 offene pro Mailadresse.
 * Unter einer Sperre, damit gleichzeitige Anfragen richtig gezählt werden.
 */
function km_too_many( $email ) {
	return ! km_locked( 'limit', function () use ( $email ) {
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$hour   = (int) floor( time() / HOUR_IN_SECONDS );
		$limits = array(
			'km_ip_' . md5( wp_salt() . $ip ) . $hour => 5,
			'km_ip_all' . $hour                      => 20,
		);
		foreach ( $limits as $key => $limit ) {
			if ( (int) get_transient( $key ) >= $limit ) {
				return false;
			}
		}
		$open = get_posts( array(
			'post_type'      => 'km_booking',
			'posts_per_page' => 5,
			'fields'         => 'ids',
			'meta_query'     => array(
				array( 'key' => '_km_email', 'value' => $email ),
				array( 'key' => '_km_status', 'value' => array( 'pending', 'requested' ), 'compare' => 'IN' ),
			),
		) );
		if ( count( $open ) >= 5 ) {
			return false;
		}
		foreach ( array_keys( $limits ) as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, HOUR_IN_SECONDS );
		}
		return true;
	} );
}

/* ---------- Persönliche Seite des Mieters: Status, Vertrag, bestätigen, stornieren ---------- */

add_action( 'template_redirect', function () {
	if ( ! isset( $_GET['km_vertrag'], $_GET['t'] ) || ! is_string( $_GET['km_vertrag'] ) || ! is_string( $_GET['t'] ) ) {
		return;
	}
	$post    = get_post( (int) $_GET['km_vertrag'] );
	$booking = $post && 'km_booking' === $post->post_type && 'publish' === $post->post_status ? km_get_booking( $post->ID ) : null;
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	if ( ! $booking || '' === $booking['token'] || ! hash_equals( $booking['token'], $_GET['t'] ) ) {
		wp_die( esc_html__( 'This link is not valid any more.', 'kiss-miete' ), '', array( 'response' => 404 ) );
	}
	// Nur auf Knopfdruck: Virenscanner und Mailprogramme öffnen Links von selbst.
	if ( isset( $_POST['km_do'] ) ) {
		$id = $booking['id'];
		if ( 'confirm' === $_POST['km_do'] && km_set_status( $id, 'requested', array( 'pending' ) ) ) {
			$sent = km_mail_request( $id );
		} elseif ( 'cancel' === $_POST['km_do'] && km_can_cancel( $booking ) && km_set_status( $id, 'cancelled', array( $booking['status'] ) ) ) {
			$sent = km_mail_cancelled( $id );
		}
		if ( isset( $sent ) && ! $sent ) {
			update_post_meta( $id, '_km_mailfail', '1' );
		}
		wp_safe_redirect( km_contract_link( $booking ), 303 );
		exit;
	}
	$free     = 'pending' !== $booking['status'] || km_is_free( $booking['object'], $booking['from'], $booking['to'], $booking['id'] );
	$statuses = km_statuses();
	$keeper   = 'confirmed' === $booking['status'] ? km_keeper( $booking['object'], $booking['from'] ) : null;
	$rules    = get_post_meta( $booking['object'], '_km_rules', true );
	$info     = 'confirmed' === $booking['status'] ? get_post_meta( $booking['object'], '_km_info', true ) : '';
	$title    = get_post_field( 'post_title', $booking['object'], 'raw' );
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $title ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( KM_URL . 'assets/kiss-miete.css?ver=' . KM_VERSION ); // phpcs:ignore ?>">
</head>
<body class="km-page">
	<p class="km-status"><?php esc_html_e( 'Status:', 'kiss-miete' ); ?> <strong><?php echo esc_html( isset( $statuses[ $booking['status'] ] ) ? $statuses[ $booking['status'] ] : '' ); ?></strong></p>
	<?php if ( ! $free ) : ?>
		<p class="km-error"><?php esc_html_e( 'Sorry, somebody has just booked this date. Please choose another one.', 'kiss-miete' ); ?></p>
	<?php elseif ( 'pending' === $booking['status'] ) : ?>
		<form method="post"><p><?php esc_html_e( 'Your request has not been sent yet.', 'kiss-miete' ); ?></p>
			<p><button type="submit" name="km_do" value="confirm" class="km-button"><?php esc_html_e( 'Confirm request', 'kiss-miete' ); ?></button></p></form>
	<?php elseif ( 'requested' === $booking['status'] ) : ?>
		<p><?php esc_html_e( 'We have received your request and will get back to you. The booking only becomes binding when we confirm it.', 'kiss-miete' ); ?></p>
	<?php endif; ?>
	<?php if ( $keeper ) : ?>
		<p><?php esc_html_e( 'Contact for the handover:', 'kiss-miete' ); ?><br><?php echo nl2br( esc_html( km_person_lines( $keeper ) ) ); ?></p>
	<?php endif; ?>
	<?php if ( $info ) : ?>
		<p><?php echo nl2br( esc_html( $info ) ); ?></p>
	<?php endif; ?>
	<div class="km-contract"><?php echo nl2br( esc_html( $booking['contract'] ? km_fill_contract( $booking['contract'], $booking['object'], $booking ) : km_booking_summary( $booking ) . "\n\n" . __( 'Tenant:', 'kiss-miete' ) . "\n" . $booking['name'] . "\n" . $booking['address'] ) ); ?></div>
	<?php if ( $booking['accepted'] ) : ?>
		<p>
		<?php
		/* translators: 1: name, 2: date and time */
		echo esc_html( sprintf( __( 'Accepted online by %1$s on %2$s', 'kiss-miete' ), $booking['name'], km_date( substr( $booking['accepted'], 0, 10 ) ) . ', ' . substr( $booking['accepted'], 11 ) ) );
		?>
		</p>
	<?php endif; ?>
	<?php if ( $rules ) : ?>
		<p><a href="<?php echo esc_url( $rules ); ?>"><?php esc_html_e( 'House rules / instructions', 'kiss-miete' ); ?></a></p>
	<?php endif; ?>
	<p class="km-print"><button type="button" onclick="print()"><?php esc_html_e( 'Print', 'kiss-miete' ); ?></button></p>
	<?php if ( km_can_cancel( $booking ) ) : ?>
		<details class="km-print"><summary><?php esc_html_e( 'Cancel the booking', 'kiss-miete' ); ?></summary>
			<form method="post"><p><?php esc_html_e( 'Do you really want to cancel? The date becomes free for others at once.', 'kiss-miete' ); ?></p>
				<p><button type="submit" name="km_do" value="cancel" class="km-button"><?php esc_html_e( 'Yes, cancel', 'kiss-miete' ); ?></button></p></form></details>
	<?php elseif ( 'confirmed' === $booking['status'] && $booking['from'] >= current_time( 'Y-m-d' ) ) : ?>
		<p class="km-print"><?php esc_html_e( 'This booking can no longer be cancelled online. Please contact us.', 'kiss-miete' ); ?></p>
	<?php endif; ?>
</body>
</html>
	<?php
	exit;
}, 20 );
