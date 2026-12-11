<?php
/**
 * Plugin Name: Simple Event Registration (demo)
 * Description: Event page with registration, live seat limit, add-to-calendar, attendee list and CSV export. Use the [event_registration] shortcode.
 * Version: 1.4.0
 * Update URI: false
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SER_TYPE = 'ser_registration';

require_once __DIR__ . '/includes/registration.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/mail.php';

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'ser_cleanup' );
} );

add_action( 'init', function () {
	register_post_type( SER_TYPE, array(
		'labels'          => array(
			'name'          => 'Registrations',
			'singular_name' => 'Registration',
		),
		'public'          => false,
		'show_ui'         => true,
		'menu_icon'       => 'dashicons-groups',
		'supports'        => array( 'title' ),
		'capability_type' => 'post',
		'capabilities'    => array(
			'create_posts'       => 'do_not_allow',
			'edit_posts'         => 'manage_options',
			'edit_others_posts'  => 'manage_options',
			'delete_posts'       => 'manage_options',
			'publish_posts'      => 'manage_options',
			'read_private_posts' => 'manage_options',
		),
		'map_meta_cap'    => true,
	) );
} );

/** Validates the submitted fields. Returns array( clean data, errors ). */
function ser_validate( array $input ) {
	$data = array(
		'name'  => sanitize_text_field( $input['ser_name'] ?? '' ),
		'email' => sanitize_email( $input['ser_email'] ?? '' ),
		'phone' => sanitize_text_field( $input['ser_phone'] ?? '' ),
	);
	$errors = array();

	// Letters only, and nothing that looks like a link: the name is later written into an email.
	if ( ! preg_match( "/^[\p{L}\p{M}][\p{L}\p{M}' .\-]{1,79}$/u", $data['name'] ) || preg_match( '/\p{L}\.\p{L}{2,}/u', $data['name'] ) ) {
		$errors['name'] = 'Please enter your full name.';
	}
	if ( ! is_email( $data['email'] ) || strlen( $data['email'] ) > 254 ) {
		$errors['email'] = 'Please enter a valid email address.';
	}
	if ( ! preg_match( '/^\+?[0-9 ()\-]{7,20}$/', $data['phone'] ) ) {
		$errors['phone'] = 'Please enter a valid phone number.';
	}

	return array( $data, $errors );
}

/** Event settings come from the shortcode attributes on the page. */
function ser_event( $post_id ) {
	$atts = array();
	if ( preg_match( '/\[event_registration([^\]]*)\]/', (string) get_post_field( 'post_content', $post_id, 'raw' ), $m ) ) {
		$atts = (array) shortcode_parse_atts( $m[1] );
	}
	return shortcode_atts( array(
		'brand'    => 'Northlight Studio',
		'title'    => get_the_title( $post_id ),
		'accent'   => '',
		'intro'    => '',
		'start'    => '',
		'end'      => '',
		'location' => '',
		'capacity' => 0,
		'contact'  => '',
		'map'      => '',
		'agenda'   => '',
		'gallery'  => '',
		'faq'      => '',
		'hero'       => '',
		'photo'      => '',
		'highlights' => '',
		'canvas'     => '',
		'notice'     => '',
		'whatsapp'   => '',
		'seo_title'   => '',
		'description' => '',
	), $atts );
}

function ser_registrations( $post_id, array $extra = array() ) {
	return get_posts( array(
		'post_type'   => SER_TYPE,
		'post_status' => 'private',
		'fields'      => 'ids',
		'numberposts' => -1,
		'meta_query'  => array_merge( array( array( 'key' => '_ser_event', 'value' => $post_id ) ), $extra ),
	) );
}

/** Seats still free, or null when the event has no limit. */
function ser_seats_left( $post_id, $capacity ) {
	return $capacity > 0 ? max( 0, $capacity - count( ser_registrations( $post_id ) ) ) : null;
}

function ser_is_registered( $post_id, $email ) {
	return (bool) ser_registrations( $post_id, array( array( 'key' => '_ser_email', 'value' => $email ) ) );
}

function ser_ics_text( $value ) {
	return str_replace( array( '\\', ';', ',', "\r", "\n" ), array( '\\\\', '\;', '\,', '', '\n' ), $value );
}

add_action( 'template_redirect', function () {
	$id = ser_event_page_id();
	if ( ! isset( $_GET['ser_ics'] ) || ! $id ) {
		return;
	}
	$event = ser_event( $id );
	if ( ! $event['start'] || ! $event['end'] ) {
		return;
	}
	$utc = function ( $local ) {
		return ( new DateTime( $local, wp_timezone() ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	};

	nocache_headers();
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="event.ics"' );
	echo implode( "\r\n", array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Simple Event Registration//EN',
		'BEGIN:VEVENT',
		'UID:event-' . $id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART:' . $utc( $event['start'] ),
		'DTEND:' . $utc( $event['end'] ),
		'SUMMARY:' . ser_ics_text( trim( $event['title'] . ' ' . $event['accent'] ) ),
		'LOCATION:' . ser_ics_text( $event['location'] ),
		'END:VEVENT',
		'END:VCALENDAR',
	) ) . "\r\n";
	exit;
} );

/** "a|b;c|d" shortcode values become pairs. */
function ser_pairs( $value ) {
	$pairs = array();
	foreach ( array_filter( array_map( 'trim', explode( ';', $value ) ) ) as $row ) {
		$pairs[] = array_pad( array_map( 'trim', explode( '|', $row, 2 ) ), 2, '' );
	}
	return $pairs;
}

/** Images are either a full URL or a file inside assets/. */
function ser_asset( $file ) {
	return preg_match( '#^https?://#', $file ) ? $file : plugins_url( 'assets/' . $file, __FILE__ );
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! ser_event_page_id() ) {
		return;
	}
	foreach ( array( 'css', 'js' ) as $type ) {
		$path    = 'assets/event.' . $type;
		$version = filemtime( plugin_dir_path( __FILE__ ) . $path );
		if ( 'css' === $type ) {
			wp_enqueue_style( 'ser-event', plugins_url( $path, __FILE__ ), array(), $version );
		} else {
			wp_enqueue_script( 'ser-event', plugins_url( $path, __FILE__ ), array(), $version, true );
		}
	}
} );

/** Confirmation email. Tables and inline styles, because mail apps ignore most CSS. Returns array( html, plain text ). */
function ser_confirmation_email( $name, array $event, $post_id ) {
	$title = trim( $event['title'] . ' ' . $event['accent'] );
	$first = strtok( $name, ' ' );
	$rows  = array();
	if ( $event['start'] && $event['end'] ) {
		$start        = new DateTime( $event['start'], wp_timezone() );
		$end          = new DateTime( $event['end'], wp_timezone() );
		$rows['When'] = $start->format( 'l, F j, Y' ) . ', ' . $start->format( 'g:i a' ) . ' – ' . $end->format( 'g:i a' );
	}
	if ( $event['location'] ) {
		$rows['Where'] = $event['location'];
	}
	$calendar = isset( $rows['When'] ) ? add_query_arg( 'ser_ics', '1', get_permalink( $post_id ) ) : '';

	$text = "Hi {$first},\n\nYour seat for {$title} is saved.\n\n";
	foreach ( $rows as $label => $value ) {
		$text .= "{$label}: {$value}\n";
	}
	if ( $calendar ) {
		$text .= "\nAdd to calendar: {$calendar}\n";
	}

	$font = "font-family:'Segoe UI',Helvetica,Arial,sans-serif;";
	ob_start();
	?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html( $title ); ?></title></head>
<body style="margin:0;padding:0;background:#f1eff6;">
<div style="display:none;max-height:0;overflow:hidden;">Your seat is saved. Here are the date and place.</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1eff6;">
<tr><td align="center" style="padding:32px 12px;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:20px;overflow:hidden;">
		<tr><td style="background:#17151f;padding:36px 32px;<?php echo $font; ?>">
			<p style="margin:0 0 18px;color:#c9c2ff;font-size:13px;"><?php echo esc_html( $event['brand'] ); ?></p>
			<h1 style="margin:0;color:#ffffff;font-size:32px;line-height:1.15;"><?php echo esc_html( $event['title'] ); ?><br><span style="font-family:Georgia,serif;font-style:italic;font-weight:400;color:#b4a9ff;"><?php echo esc_html( $event['accent'] ); ?></span></h1>
		</td></tr>
		<tr><td style="padding:32px;color:#17151f;<?php echo $font; ?>">
			<p style="margin:0 0 8px;font-size:20px;font-weight:700;">You're in, <?php echo esc_html( $first ); ?>!</p>
			<p style="margin:0 0 24px;font-size:15px;line-height:1.6;color:#6b6776;">Your seat is saved. Keep this email handy for the day of the workshop.</p>
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f7f6fb;border-radius:14px;">
				<?php foreach ( $rows as $label => $value ) : ?>
				<tr>
					<td valign="top" width="80" style="padding:14px 0 14px 20px;font-size:12px;letter-spacing:1px;color:#6b6776;<?php echo $font; ?>"><?php echo esc_html( strtoupper( $label ) ); ?></td>
					<td style="padding:14px 20px 14px 8px;font-size:15px;font-weight:600;line-height:1.5;<?php echo $font; ?>"><?php echo esc_html( $value ); ?></td>
				</tr>
				<?php endforeach; ?>
			</table>
			<?php if ( $calendar ) : ?>
			<table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px auto 0;">
				<tr><td style="background:#4b3fd6;border-radius:99px;">
					<a href="<?php echo esc_url( $calendar ); ?>" style="display:inline-block;padding:15px 34px;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;<?php echo $font; ?>">Add to calendar</a>
				</td></tr>
			</table>
			<?php endif; ?>
		</td></tr>
		<tr><td style="padding:20px 32px 28px;border-top:1px solid #eceaf2;font-size:12px;line-height:1.6;color:#8a8696;text-align:center;<?php echo $font; ?>">
			<?php if ( $event['contact'] ) : ?>
				Questions? Write to <a href="mailto:<?php echo esc_attr( $event['contact'] ); ?>" style="color:#4b3fd6;"><?php echo esc_html( $event['contact'] ); ?></a><br>
			<?php endif; ?>
			<?php if ( $event['notice'] ) : ?>
				<strong><?php echo esc_html( $event['notice'] ); ?></strong><br>
			<?php endif; ?>
			You received this because this address was used to register for the event. If that wasn't you, ignore this message.
		</td></tr>
	</table>
</td></tr>
</table>
</body>
</html>
	<?php
	return array( ob_get_clean(), $text );
}

function ser_send_confirmation( $to, $name, array $event, $post_id ) {
	list( $html, $text ) = ser_confirmation_email( $name, $event, $post_id );
	$plain               = function ( $mailer ) use ( $text ) {
		$mailer->AltBody = $text;
	};

	add_action( 'phpmailer_init', $plain );
	wp_mail( $to, 'Your seat is confirmed: ' . trim( $event['title'] . ' ' . $event['accent'] ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	remove_action( 'phpmailer_init', $plain );
}

/** Email with the link that turns a pending request into a seat. It carries no text typed by the visitor. */
function ser_send_verification( $to, array $event, $link ) {
	$title = trim( $event['title'] . ' ' . $event['accent'] );
	$font  = "font-family:'Segoe UI',Helvetica,Arial,sans-serif;";
	$html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#f1eff6"><tr><td align="center" style="padding:32px 12px;">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="#ffffff" style="max-width:560px;' . $font . '">'
		. '<tr><td bgcolor="#17151f" style="padding:28px 32px;color:#ffffff;font-size:22px;font-weight:700;">' . esc_html( $title ) . '</td></tr>'
		. '<tr><td align="center" style="padding:32px;color:#17151f;font-size:15px;line-height:1.6;">'
		. '<p style="margin:0 0 24px;">One more step: confirm this email address to take your seat.</p>'
		. '<a href="' . esc_url( $link ) . '" style="display:inline-block;padding:14px 32px;background:#4b3fd6;border-radius:99px;color:#ffffff;font-weight:700;text-decoration:none;">Confirm my seat</a>'
		. '<p style="margin:24px 0 0;font-size:12px;color:#8a8696;">The link expires in 24 hours. If you did not ask for this, ignore this message.</p>'
		. ( $event['notice'] ? '<p style="margin:12px 0 0;font-size:12px;color:#8a8696;"><strong>' . esc_html( $event['notice'] ) . '</strong></p>' : '' )
		. '</td></tr></table></td></tr></table>';
	$plain = function ( $mailer ) use ( $title, $link ) {
		$mailer->AltBody = "Confirm your seat for {$title}:\n{$link}\n\nThe link expires in 24 hours. If you did not ask for this, ignore this message.";
	};

	add_action( 'phpmailer_init', $plain );
	wp_mail( $to, 'Confirm your seat: ' . $title, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	remove_action( 'phpmailer_init', $plain );
}

// canvas="yes" lets the plugin draw the whole page, without the theme header and footer.
add_filter( 'template_include', function ( $template ) {
	$post_id = ser_event_page_id();
	return $post_id && 'yes' === ser_event( $post_id )['canvas'] ? __DIR__ . '/includes/canvas.php' : $template;
} );

add_shortcode( 'event_registration', function () {
	list( $data, $errors ) = $GLOBALS['ser_state'] ?? array( array(), array() );

	$post_id    = get_the_ID();
	$event      = ser_event( $post_id );
	$capacity   = (int) $event['capacity'];
	$left       = ser_seats_left( $post_id, $capacity );
	$done       = isset( $_GET['registered'] ) && ! $errors;
	$sent       = isset( $_GET['check_email'] ) && ! $errors;
	$token      = isset( $_GET['ser_confirm'] ) && is_string( $_GET['ser_confirm'] ) ? sanitize_text_field( wp_unslash( $_GET['ser_confirm'] ) ) : '';
	$start      = $event['start'] ? new DateTime( $event['start'], wp_timezone() ) : null;
	$end        = $event['end'] ? new DateTime( $event['end'], wp_timezone() ) : null;
	$agenda     = ser_pairs( $event['agenda'] );
	$faq        = ser_pairs( $event['faq'] );
	$gallery    = ser_pairs( $event['gallery'] );
	$highlights = ser_pairs( $event['highlights'] );

	ob_start();
	?>
	<div class="nl">
		<?php if ( $event['notice'] ) : ?>
			<p class="nl-notice" role="note"><?php echo esc_html( $event['notice'] ); ?></p>
		<?php endif; ?>
		<nav class="nl-nav" aria-label="Page">
			<a class="nl-logo" href="#top"><?php echo esc_html( $event['brand'] ); ?></a>
			<div class="nl-links">
				<?php if ( $agenda ) : ?><a href="#agenda">Program</a><?php endif; ?>
				<?php if ( $gallery ) : ?><a href="#gallery">Gallery</a><?php endif; ?>
				<?php if ( $event['map'] ) : ?><a href="#visit">Location</a><?php endif; ?>
				<?php if ( $faq ) : ?><a href="#faq">FAQ</a><?php endif; ?>
			</div>
			<a class="nl-pill" href="#event-registration">Reserve a seat</a>
		</nav>

		<main>
		<header id="top" class="ser nl-hero">
			<div class="nl-intro">
				<p class="nl-eyebrow"><span></span>Free hands-on workshop</p>
				<h1><?php echo esc_html( $event['title'] ); ?> <em><?php echo esc_html( $event['accent'] ); ?></em></h1>
				<p class="nl-lead"><?php echo esc_html( $event['intro'] ); ?></p>
				<ul class="nl-facts">
					<?php if ( $start && $end ) : ?>
						<li><small>When</small><?php echo esc_html( $start->format( 'D, M j, Y' ) ); ?><br><?php echo esc_html( $start->format( 'g:i a' ) . ' – ' . $end->format( 'g:i a' ) ); ?></li>
					<?php endif; ?>
					<?php if ( $event['location'] ) : ?>
						<li><small>Where</small><?php echo esc_html( $event['location'] ); ?></li>
					<?php endif; ?>
					<li><small>Price</small>Free<?php echo $capacity ? ', ' . (int) $capacity . ' seats' : ''; ?></li>
				</ul>
				<?php if ( $start && $start > new DateTime() ) : ?>
					<div class="nl-countdown" data-start="<?php echo esc_attr( $start->format( DateTime::ATOM ) ); ?>" hidden>
						<?php foreach ( array( 'days', 'hours', 'min', 'sec' ) as $unit ) : ?>
							<span><b data-unit="<?php echo esc_attr( $unit ); ?>">0</b><?php echo esc_html( $unit ); ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="nl-stage">
				<?php if ( $event['hero'] ) : ?>
					<img class="nl-photo" src="<?php echo esc_url( ser_asset( $event['hero'] ) ); ?>" alt="Skincare products arranged for a photo shoot" width="853" height="1280" fetchpriority="high">
				<?php endif; ?>

				<div id="event-registration" class="nl-card">
					<?php if ( $done ) : ?>
						<div class="nl-success" role="status">
							<span class="nl-check" aria-hidden="true">✓</span>
							<h2>You're in!</h2>
							<p>Your seat is confirmed and the details are on their way to your email. Add it to your calendar so you don't miss it.</p>
							<?php if ( $start && $end ) : ?>
								<a class="nl-button" href="<?php echo esc_url( add_query_arg( 'ser_ics', '1', get_permalink() ) ); ?>">Add to calendar</a>
							<?php endif; ?>
						</div>
					<?php elseif ( $sent ) : ?>
						<div class="nl-success" role="status">
							<span class="nl-check" aria-hidden="true">✉</span>
							<h2>Check your inbox</h2>
							<p>Open the link we sent you to confirm your seat. It works for 24 hours. Check your spam folder too.</p>
						</div>
					<?php elseif ( $token && ! $errors ) : ?>
						<div class="nl-success">
							<h2>One last step</h2>
							<p>Press the button to take your seat.</p>
							<form method="post" action="<?php echo esc_url( get_permalink() . '#event-registration' ); ?>">
								<input type="hidden" name="ser_token" value="<?php echo esc_attr( $token ); ?>">
								<button class="nl-button" type="submit">Confirm my seat</button>
							</form>
						</div>
					<?php elseif ( 0 === $left && ! $errors ) : ?>
						<div class="nl-success"><h2>Sold out</h2><p>All seats for this date are taken.</p></div>
					<?php else : ?>
						<h2>Save your seat</h2>
						<?php if ( null !== $left ) : ?>
							<p class="nl-seats"><strong data-count="<?php echo (int) $left; ?>"><?php echo (int) $left; ?></strong> of <?php echo (int) $capacity; ?> seats left</p>
							<div class="nl-bar" aria-hidden="true" data-tip="<?php echo (int) ( $capacity - $left ); ?> taken · <?php echo (int) $left; ?> open"><span style="width:<?php echo (int) round( 100 * ( $capacity - $left ) / $capacity ); ?>%"></span></div>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( get_permalink() . '#event-registration' ); ?>">
							<?php if ( isset( $errors['form'] ) ) : ?>
								<p class="nl-error" role="alert"><?php echo esc_html( $errors['form'] ); ?></p>
							<?php endif; ?>
							<?php
							$fields = array(
								'name'  => array( 'Full name', 'text', 'name', 'Jane Cooper' ),
								'email' => array( 'Email', 'email', 'email', 'jane@yourbrand.com' ),
								'phone' => array( 'Phone', 'tel', 'tel', '+57 300 000 0000' ),
							);
							foreach ( $fields as $key => $field ) :
								?>
								<p>
									<label for="ser_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label>
									<input id="ser_<?php echo esc_attr( $key ); ?>" name="ser_<?php echo esc_attr( $key ); ?>"
										type="<?php echo esc_attr( $field[1] ); ?>" autocomplete="<?php echo esc_attr( $field[2] ); ?>"
										placeholder="<?php echo esc_attr( $field[3] ); ?>"
										value="<?php echo esc_attr( $data[ $key ] ?? '' ); ?>" required
										<?php echo isset( $errors[ $key ] ) ? 'aria-invalid="true" aria-describedby="ser_' . esc_attr( $key ) . '_error"' : ''; ?>>
									<?php if ( isset( $errors[ $key ] ) ) : ?>
										<span class="nl-error" id="ser_<?php echo esc_attr( $key ); ?>_error"><?php echo esc_html( $errors[ $key ] ); ?></span>
									<?php endif; ?>
								</p>
							<?php endforeach; ?>
							<p class="nl-hp" aria-hidden="true">
								<label for="ser_website">Leave this empty</label>
								<input id="ser_website" name="ser_website" type="text" tabindex="-1" autocomplete="off">
							</p>
							<?php wp_nonce_field( 'ser_register', 'ser_nonce' ); ?>
							<button class="nl-button" type="submit">Reserve my seat →</button>
							<p class="nl-note">🔒 We only use your details for this event.</p>
						</form>
					<?php endif; ?>
				</div>
			</div>
		</header>

		<?php if ( $highlights ) : ?>
			<section class="nl-section">
				<p class="nl-kicker">What you'll leave with</p>
				<h2>Skills you can use the same afternoon</h2>
				<div class="nl-grid3">
					<?php foreach ( $highlights as $i => $item ) : ?>
						<article class="nl-tile nl-reveal"><span><?php echo (int) $i + 1; ?></span><h3><?php echo esc_html( $item[0] ); ?></h3><p><?php echo esc_html( $item[1] ); ?></p></article>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( $agenda ) : ?>
			<section id="agenda" class="nl-section nl-split">
				<div class="nl-reveal">
					<p class="nl-kicker">The morning</p>
					<h2>What we'll do</h2>
					<?php if ( $event['photo'] ) : ?>
						<img class="nl-side" src="<?php echo esc_url( ser_asset( $event['photo'] ) ); ?>" alt="Photographer looking through a camera" loading="lazy" width="687" height="1000">
					<?php endif; ?>
				</div>
				<ol class="nl-agenda">
					<?php foreach ( $agenda as $item ) : ?>
						<li class="nl-reveal"><time><?php echo esc_html( $item[0] ); ?></time><span><?php echo esc_html( $item[1] ); ?></span></li>
					<?php endforeach; ?>
				</ol>
			</section>
		<?php endif; ?>

		<?php if ( $gallery ) : ?>
			<section id="gallery" class="nl-section nl-dark">
				<p class="nl-kicker">Practice sets</p>
				<h2>Shots you'll practice</h2>
				<div class="nl-gallery">
					<?php foreach ( $gallery as $item ) : ?>
						<figure class="nl-reveal"><img src="<?php echo esc_url( ser_asset( $item[0] ) ); ?>" alt="<?php echo esc_attr( $item[1] ); ?>" loading="lazy" width="600" height="750"><figcaption><?php echo esc_html( $item[1] ); ?></figcaption></figure>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( $event['map'] ) : ?>
			<section id="visit" class="nl-section nl-visit">
				<div class="nl-reveal">
					<p class="nl-kicker">Location</p>
					<h2>Find us</h2>
					<p><?php echo esc_html( $event['location'] ); ?></p>
					<?php if ( $event['contact'] ) : ?>
						<p><a href="mailto:<?php echo esc_attr( antispambot( $event['contact'] ) ); ?>"><?php echo esc_html( antispambot( $event['contact'] ) ); ?></a></p>
					<?php endif; ?>
					<a class="nl-link" href="<?php echo esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $event['map'] ) ); ?>" target="_blank" rel="noopener">Get directions →</a>
				</div>
				<iframe title="Map of the event location" src="<?php echo esc_url( 'https://www.google.com/maps?q=' . rawurlencode( $event['map'] ) . '&output=embed' ); ?>" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
			</section>
		<?php endif; ?>

		<?php if ( $faq ) : ?>
			<section id="faq" class="nl-section nl-narrow">
				<p class="nl-kicker">FAQ</p>
				<h2>Good to know</h2>
				<?php foreach ( $faq as $item ) : ?>
					<details class="nl-reveal"><summary><?php echo esc_html( $item[0] ); ?></summary><p><?php echo esc_html( $item[1] ); ?></p></details>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>

		<section class="nl-section nl-cta">
			<h2 class="nl-reveal">Your product deserves a better photo.</h2>
			<a class="nl-pill nl-pill-light" href="#event-registration">Save my seat ↑</a>
		</section>
		</main>
		<footer class="nl-footer">
			<span><?php echo esc_html( $event['brand'] ); ?></span>
			<span>Demo project: fictional studio and sample data.</span>
		</footer>

		<?php if ( 'yes' === $event['whatsapp'] ) : ?>
			<div class="nl-wa">
				<p id="nl-wa-note" role="status" hidden>Demo button: chat is not connected.</p>
				<button type="button" aria-label="Chat on WhatsApp (demo)" aria-controls="nl-wa-note" aria-expanded="false">
					<svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true"><path fill="none" stroke="#fff" stroke-width="2.4" stroke-linejoin="round" d="M16 4a12 12 0 0 0-10.3 18.1L4 28l6.1-1.6A12 12 0 1 0 16 4Z"/><path fill="#fff" d="M12.2 10.5c.5 0 .9 0 1.200 .8l1.1 2.600c.1.300 0 .600-.2.800l-.8.9c1.200 2.200 2.900 3.700 5.100 4.700l.8-1c.2-.300.500-.3.8-.2l2.500 1.2c.3.200.5.300.5.600 0 1.500-1.200 2.900-2.700 3-1.300.1-3 .1-5.900-1.800-2.700-1.900-4.800-5.100-4.900-6.900-.1-1.700.9-3.500 1.800-4.200.2-.2.5-.5.7-.5Z"/></svg>
				</button>
			</div>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
} );

add_filter( 'manage_' . SER_TYPE . '_posts_columns', function () {
	return array(
		'cb'        => '<input type="checkbox">',
		'title'     => 'Name',
		'ser_email' => 'Email',
		'ser_phone' => 'Phone',
		'ser_event' => 'Event',
		'ser_status' => 'Status',
		'ser_date'   => 'Registered',
	);
} );

add_action( 'manage_' . SER_TYPE . '_posts_custom_column', function ( $column, $id ) {
	if ( 'ser_event' === $column ) {
		echo esc_html( get_the_title( (int) get_post_meta( $id, '_ser_event', true ) ) );
	}
	if ( 'ser_status' === $column ) {
		echo 'private' === get_post_status( $id ) ? 'Confirmed' : 'Waiting for email';
	}
	if ( 'ser_date' === $column ) {
		echo esc_html( get_the_date( 'M j, Y', $id ) );
	}
	if ( 'ser_email' === $column || 'ser_phone' === $column ) {
		echo esc_html( get_post_meta( $id, '_' . $column, true ) );
	}
}, 10, 2 );

add_action( 'manage_posts_extra_tablenav', function ( $which ) {
	if ( 'top' !== $which || SER_TYPE !== get_current_screen()->post_type ) {
		return;
	}
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=ser_export' ), 'ser_export' );
	echo '<a class="button" href="' . esc_url( $url ) . '">Export CSV</a>';
} );

/** Stops spreadsheet apps from running a cell as a formula. */
function ser_csv_cell( $value ) {
	return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

add_action( 'admin_post_ser_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.', 403 );
	}
	check_admin_referer( 'ser_export' );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="registrations.csv"' );

	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'Name', 'Email', 'Phone', 'Registered', 'Event' ) );
	$ids = get_posts( array( 'post_type' => SER_TYPE, 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids' ) );
	foreach ( $ids as $id ) {
		fputcsv( $out, array_map( 'ser_csv_cell', array(
			get_post_field( 'post_title', $id, 'raw' ),
			get_post_meta( $id, '_ser_email', true ),
			get_post_meta( $id, '_ser_phone', true ),
			get_post_field( 'post_date', $id ),
			get_post_field( 'post_title', (int) get_post_meta( $id, '_ser_event', true ), 'raw' ),
		) ) );
	}
	fclose( $out );
	exit;
} );
