<?php
/**
 * Registration flow with email confirmation.
 *
 * 1. The visitor sends the form: a pending record is stored and a link is emailed. No seat is taken.
 * 2. The visitor opens the link and presses "Confirm": the seat is taken, if one is still free.
 *
 * Pending records expire. Both the sender's address and the total outgoing mail are rate limited.
 */

defined( 'ABSPATH' ) || exit;

const SER_PENDING_TTL  = DAY_IN_SECONDS;
const SER_RESEND_AFTER = 10 * MINUTE_IN_SECONDS;

/** ID of the current page when it is a published, unprotected event page; otherwise 0. */
function ser_event_page_id() {
	if ( ! is_singular() || is_preview() ) {
		return 0;
	}
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
		return 0;
	}
	return has_shortcode( $post->post_content, 'event_registration' ) ? $post->ID : 0;
}

/** Counts one action and says whether it is still within the hourly limit. */
function ser_within_limit( $key, $limit ) {
	$name   = 'ser_rl_' . md5( $key );
	$bucket = get_transient( $name );
	if ( ! is_array( $bucket ) || $bucket['reset'] <= time() ) {
		$bucket = array( 'count' => 0, 'reset' => time() + HOUR_IN_SECONDS );
	}
	if ( $bucket['count'] >= $limit ) {
		return false;
	}
	$bucket['count']++;
	set_transient( $name, $bucket, $bucket['reset'] - time() );
	return true;
}

/** Visitor key. Only REMOTE_ADDR is trusted (forwarded headers can be faked) and it is stored hashed. */
function ser_client_key() {
	return wp_hash( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
}

/** Database lock so concurrent requests cannot oversell seats or skip the limits. */
function ser_lock( $post_id ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $wpdb->prefix . 'ser_' . $post_id ) );
}

function ser_unlock( $post_id ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $wpdb->prefix . 'ser_' . $post_id ) );
}

function ser_pending_ids( array $meta ) {
	return get_posts( array(
		'post_type'   => SER_TYPE,
		'post_status' => 'draft',
		'fields'      => 'ids',
		'numberposts' => 1,
		'meta_query'  => $meta,
	) );
}

/** Pending record behind a confirmation link, or 0 if the link is unknown, used or expired. */
function ser_pending_by_token( $post_id, $token ) {
	if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
		return 0;
	}
	$ids = ser_pending_ids( array(
		array( 'key' => '_ser_token', 'value' => hash( 'sha256', $token ) ),
		array( 'key' => '_ser_event', 'value' => $post_id ),
		array( 'key' => '_ser_expires', 'value' => time(), 'compare' => '>', 'type' => 'NUMERIC' ),
	) );
	return $ids ? $ids[0] : 0;
}

function ser_delete_expired() {
	$expired = get_posts( array(
		'post_type'   => SER_TYPE,
		'post_status' => 'draft',
		'fields'      => 'ids',
		'numberposts' => 100,
		'meta_query'  => array( array( 'key' => '_ser_expires', 'value' => time(), 'compare' => '<=', 'type' => 'NUMERIC' ) ),
	) );
	foreach ( $expired as $id ) {
		wp_delete_post( $id, true );
	}

	// Public demos: define SER_DEMO_PURGE_DAYS to also drop confirmed sign-ups after that many days.
	if ( ! defined( 'SER_DEMO_PURGE_DAYS' ) ) {
		return;
	}
	$old = get_posts( array(
		'post_type'   => SER_TYPE,
		'post_status' => 'private',
		'fields'      => 'ids',
		'numberposts' => 100,
		'date_query'  => array( array( 'before' => (int) SER_DEMO_PURGE_DAYS . ' days ago' ) ),
	) );
	foreach ( $old as $id ) {
		wp_delete_post( $id, true );
	}
}
add_action( 'ser_cleanup', 'ser_delete_expired' );
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ser_cleanup' ) ) {
		wp_schedule_event( time(), 'daily', 'ser_cleanup' );
	}
} );

/** Step 1. Returns an error message, or '' for the neutral "check your inbox" answer. */
function ser_request_seat( $post_id, array $data ) {
	if ( ! ser_within_limit( 'ip:' . ser_client_key(), (int) apply_filters( 'ser_ip_limit', 5 ) ) ) {
		return 'Too many attempts from your connection. Please try again in an hour.';
	}
	ser_delete_expired();
	$event = ser_event( $post_id );
	if ( 0 === ser_seats_left( $post_id, (int) $event['capacity'] ) ) {
		return 'Sorry, this event is now full.';
	}
	// Same answer for confirmed and new addresses, so the form does not reveal who signed up.
	if ( ser_is_registered( $post_id, $data['email'] ) ) {
		return '';
	}

	$pending = ser_pending_ids( array(
		array( 'key' => '_ser_event', 'value' => $post_id ),
		array( 'key' => '_ser_email', 'value' => $data['email'] ),
	) );
	if ( $pending && time() - (int) get_post_meta( $pending[0], '_ser_sent', true ) < SER_RESEND_AFTER ) {
		return '';
	}
	if ( ! ser_within_limit( 'mail', (int) apply_filters( 'ser_mail_limit', 60 ) ) ) {
		return 'We are receiving many requests. Please try again later.';
	}

	$id = $pending ? $pending[0] : wp_insert_post( array(
		'post_type'   => SER_TYPE,
		'post_status' => 'draft',
		'post_title'  => $data['name'],
	) );
	if ( ! $id ) {
		return 'We could not save your registration. Please try again.';
	}
	$token = wp_generate_password( 32, false );
	update_post_meta( $id, '_ser_event', $post_id );
	update_post_meta( $id, '_ser_email', $data['email'] );
	update_post_meta( $id, '_ser_phone', $data['phone'] );
	update_post_meta( $id, '_ser_token', hash( 'sha256', $token ) );
	update_post_meta( $id, '_ser_sent', time() );
	update_post_meta( $id, '_ser_expires', time() + SER_PENDING_TTL );

	ser_send_verification( $data['email'], $event, add_query_arg( 'ser_confirm', $token, get_permalink( $post_id ) ) . '#event-registration' );
	return '';
}

/** Step 2. Returns an error message, or '' once the seat is confirmed. */
function ser_confirm_seat( $post_id, $token ) {
	$id = ser_pending_by_token( $post_id, $token );
	if ( ! $id ) {
		return 'This confirmation link has expired or was already used.';
	}
	$event = ser_event( $post_id );
	$email = get_post_meta( $id, '_ser_email', true );

	if ( ser_is_registered( $post_id, $email ) ) {
		wp_delete_post( $id, true );
		return '';
	}
	if ( 0 === ser_seats_left( $post_id, (int) $event['capacity'] ) ) {
		return 'Sorry, this event is now full.';
	}
	wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) );
	foreach ( array( '_ser_token', '_ser_sent', '_ser_expires' ) as $key ) {
		delete_post_meta( $id, $key );
	}

	$name  = get_post_field( 'post_title', $id, 'raw' );
	$title = trim( $event['title'] . ' ' . $event['accent'] );
	ser_send_confirmation( $email, $name, $event, $post_id );
	wp_mail( get_option( 'admin_email' ), 'New event registration', "{$title}\n{$name}\n{$email}\n" . get_post_meta( $id, '_ser_phone', true ) );
	return '';
}

// Headers and form handling run before output, so a successful submit can redirect.
add_action( 'template_redirect', function () {
	$post_id = ser_event_page_id();
	if ( ! $post_id ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	if ( isset( $_GET['ser_confirm'] ) || isset( $_GET['registered'] ) || isset( $_GET['check_email'] ) ) {
		nocache_headers();
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}

	$input = wp_unslash( $_POST );
	if ( isset( $input['ser_token'] ) ) {
		// The secret token from the email is what authorizes this request.
		$token  = is_string( $input['ser_token'] ) ? $input['ser_token'] : '';
		$data   = array();
		$errors = array();
		$action = function () use ( $post_id, $token ) {
			return ser_confirm_seat( $post_id, $token );
		};
		$done   = 'registered';
	} elseif ( isset( $input['ser_nonce'] ) && is_string( $input['ser_nonce'] ) ) {
		list( $data, $errors ) = ser_validate( $input );
		if ( ! wp_verify_nonce( $input['ser_nonce'], 'ser_register' ) ) {
			$errors['form'] = 'Your session expired. Please send the form again.';
		}
		// Honeypot: people never see this field, many bots fill it in.
		$is_bot = ! empty( $input['ser_website'] );
		$action = function () use ( $post_id, $data, $is_bot ) {
			return $is_bot ? '' : ser_request_seat( $post_id, $data );
		};
		$done   = 'check_email';
	} else {
		return;
	}

	if ( ! $errors ) {
		if ( ! ser_lock( $post_id ) ) {
			$errors['form'] = 'We are busy right now. Please try again.';
		} else {
			$message = $action();
			ser_unlock( $post_id );
			if ( $message ) {
				$errors['form'] = $message;
			}
		}
	}

	if ( $errors ) {
		$GLOBALS['ser_state'] = array( $data, $errors );
		return;
	}
	wp_safe_redirect( add_query_arg( $done, '1', get_permalink( $post_id ) ) . '#event-registration' );
	exit;
} );
