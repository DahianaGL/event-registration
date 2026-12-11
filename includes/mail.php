<?php
/**
 * Optional SMTP delivery, configured only through constants in wp-config.php.
 * SER_SMTP_USER and SER_SMTP_PASS are required; SER_SMTP_HOST defaults to Gmail.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'phpmailer_init', function ( $mailer ) {
	if ( ! defined( 'SER_SMTP_USER' ) || ! defined( 'SER_SMTP_PASS' ) || '' === SER_SMTP_PASS ) {
		return;
	}
	$mailer->isSMTP();
	$mailer->Host       = defined( 'SER_SMTP_HOST' ) ? SER_SMTP_HOST : 'smtp.gmail.com';
	$mailer->Port       = 587;
	$mailer->SMTPSecure = 'tls';
	$mailer->SMTPAuth   = true;
	$mailer->Username   = SER_SMTP_USER;
	$mailer->Password   = SER_SMTP_PASS;
	$mailer->setFrom( SER_SMTP_USER, 'Northlight Studio (demo)', false );
	$mailer->Sender = SER_SMTP_USER;
} );
