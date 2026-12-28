<?php
/** Mails an Mieter, Verwaltung und die Person für die Übergabe. Reiner Text. */

defined( 'ABSPATH' ) || exit;

function km_contract_link( $booking ) {
	return add_query_arg( array( 'km_vertrag' => $booking['id'], 't' => $booking['token'] ), home_url( '/' ) );
}

function km_booking_summary( $booking ) {
	$times = get_post_meta( $booking['object'], '_km_times', true );
	$lines = array(
		__( 'Object:', 'kiss-miete' ) . ' ' . get_post_field( 'post_title', $booking['object'], 'raw' ),
		__( 'Rental period:', 'kiss-miete' ) . ' ' . km_period( $booking['from'], $booking['to'] ),
	);
	if ( $times ) {
		$lines[] = __( 'Handover and return:', 'kiss-miete' ) . ' ' . $times;
	}
	$lines[] = __( 'Price:', 'kiss-miete' ) . ' ' . km_money( $booking['price'] );
	$deposit = (int) get_post_meta( $booking['object'], '_km_deposit', true );
	if ( $deposit ) {
		$lines[] = __( 'Deposit:', 'kiss-miete' ) . ' ' . km_money( $deposit );
	}
	return implode( "\n", $lines );
}

function km_person_lines( $person ) {
	return implode( "\n", array_filter( array( $person['name'], $person['phone'], $person['email'] ) ) );
}

function km_send( $to, $subject, $parts, $reply_to ) {
	$to = array_filter( (array) $to, 'is_email' );
	if ( ! $to ) {
		return true;
	}
	$subject = '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' . $subject;
	return wp_mail( $to, $subject, implode( "\n\n", array_filter( $parts ) ) . "\n", is_email( $reply_to ) ? array( 'Reply-To: ' . $reply_to ) : array() );
}

/** Neue Anfrage: Der Mieter muss zuerst zeigen, dass die Mailadresse ihm gehört. Sonst erfährt niemand davon. */
function km_mail_verify( $id ) {
	$booking = km_get_booking( $id );
	$subject = get_post_field( 'post_title', $booking['object'], 'raw' ) . ', ' . km_period( $booking['from'], $booking['to'] );
	return km_send( $booking['email'], __( 'Please confirm your request:', 'kiss-miete' ) . ' ' . $subject, array(
		/* translators: %s: name */
		sprintf( __( 'Hello %s', 'kiss-miete' ), $booking['name'] ),
		__( 'Please open this page and confirm your request there. The date is held for you for one hour.', 'kiss-miete' ) . "\n" . km_contract_link( $booking ),
		km_booking_summary( $booking ),
		__( 'On the same page you can always see the current status. Please keep this email.', 'kiss-miete' ),
		__( 'Was this not you? Then simply ignore this email, and the request will be deleted.', 'kiss-miete' ),
		km_setting( 'landlord' ),
	), km_setting( 'email' ) );
}

/** Der Mieter hat die Anfrage bestätigt: Hinweis an Verwaltung und Übergabe. */
function km_mail_request( $id ) {
	$booking = km_get_booking( $id );
	$keeper  = km_keeper( $booking['object'], $booking['from'] );
	$office  = km_setting( 'email' );
	$subject = get_post_field( 'post_title', $booking['object'], 'raw' ) . ', ' . km_period( $booking['from'], $booking['to'] );
	$staff   = km_send( $office, __( 'New request:', 'kiss-miete' ) . ' ' . $subject, array(
		km_booking_summary( $booking ),
		__( 'Tenant:', 'kiss-miete' ) . "\n" . km_person_lines( $booking ) . "\n" . $booking['address'],
		$booking['discount'] ? __( 'Discount claimed, please check:', 'kiss-miete' ) . ' ' . get_post_meta( $booking['object'], '_km_discount_label', true ) : '',
		$booking['message'] ? __( 'Message:', 'kiss-miete' ) . "\n" . $booking['message'] : '',
		$keeper ? __( 'Handover:', 'kiss-miete' ) . ' ' . $keeper['name'] : '',
		__( 'Confirm or decline:', 'kiss-miete' ) . "\n" . admin_url( 'post.php?action=edit&post=' . $id ),
	), $booking['email'] );
	if ( $keeper && $keeper['email'] !== $office ) {
		km_send( $keeper['email'], __( 'New request:', 'kiss-miete' ) . ' ' . $subject, array(
			__( 'You are responsible for the handover in this week. You will get another email when the booking is confirmed.', 'kiss-miete' ),
			km_booking_summary( $booking ),
		), $office );
	}
	return $staff;
}

/** Der Mieter hat selbst storniert: alle informieren. */
function km_mail_cancelled( $id ) {
	$booking = km_get_booking( $id );
	$sent    = km_send( km_setting( 'email' ), __( 'Cancelled by the tenant:', 'kiss-miete' ) . ' ' . get_post_field( 'post_title', $booking['object'], 'raw' ) . ', ' . km_period( $booking['from'], $booking['to'] ), array(
		__( 'The tenant has cancelled. The date is free again.', 'kiss-miete' ),
		$booking['paid'] ? __( 'Please note: this booking has already been paid.', 'kiss-miete' ) : '',
		km_booking_summary( $booking ),
		__( 'Tenant:', 'kiss-miete' ) . "\n" . km_person_lines( $booking ),
		admin_url( 'post.php?action=edit&post=' . $id ),
	), $booking['email'] );
	return km_mail_status( $id ) && $sent;
}

/** Bestätigt, abgelehnt oder storniert. */
function km_mail_status( $id, $text = '' ) {
	$booking  = km_get_booking( $id );
	$keeper   = km_keeper( $booking['object'], $booking['from'] );
	$office   = km_setting( 'email' );
	$subject  = get_post_field( 'post_title', $booking['object'], 'raw' ) . ', ' . km_period( $booking['from'], $booking['to'] );
	$messages = array(
		'confirmed' => array( __( 'Confirmed:', 'kiss-miete' ), __( 'Your booking is confirmed.', 'kiss-miete' ) ),
		'declined'  => array( __( 'Declined:', 'kiss-miete' ), __( 'Unfortunately we cannot accept your request.', 'kiss-miete' ) ),
		'cancelled' => array( __( 'Cancelled:', 'kiss-miete' ), __( 'Your booking has been cancelled.', 'kiss-miete' ) ),
	);
	if ( ! isset( $messages[ $booking['status'] ] ) ) {
		return true;
	}
	list( $title, $sentence ) = $messages[ $booking['status'] ];
	$confirmed = 'confirmed' === $booking['status'];
	$contact   = '';
	if ( $confirmed ) {
		$contact = $keeper
			? __( 'Contact for the handover:', 'kiss-miete' ) . "\n" . km_person_lines( $keeper )
			: __( 'We will contact you about the handover.', 'kiss-miete' );
	}
	$sent = km_send( $booking['email'], $title . ' ' . $subject, array(
		sprintf( __( 'Hello %s', 'kiss-miete' ), $booking['name'] ),
		$sentence,
		$text,
		km_booking_summary( $booking ),
		$contact,
		$confirmed ? (string) get_post_meta( $booking['object'], '_km_info', true ) : '',
		$confirmed && $booking['token'] ? __( 'Details and current status:', 'kiss-miete' ) . "\n" . km_contract_link( $booking ) : '',
		km_setting( 'landlord' ),
	), $office );
	if ( $keeper && 'declined' !== $booking['status'] ) {
		$sent = km_send( $keeper['email'], $title . ' ' . $subject, array(
			$confirmed ? __( 'You are responsible for this handover.', 'kiss-miete' ) : __( 'This booking has been cancelled.', 'kiss-miete' ),
			km_booking_summary( $booking ),
			__( 'Tenant:', 'kiss-miete' ) . "\n" . km_person_lines( $booking ),
		), $office ) && $sent;
	}
	return $sent;
}
