<?php
/**
 * Optional SMTP delivery and demo clean-up.
 * Set it under Registrations > Email, or with SER_SMTP_USER / SER_SMTP_PASS in wp-config.php.
 */

defined( 'ABSPATH' ) || exit;

/** @return array{0:string,1:string} SMTP user and password; wp-config.php wins over the saved option. */
function ser_smtp_credentials() {
	return array(
		defined( 'SER_SMTP_USER' ) ? SER_SMTP_USER : (string) get_option( 'ser_smtp_user', '' ),
		defined( 'SER_SMTP_PASS' ) ? SER_SMTP_PASS : (string) get_option( 'ser_smtp_pass', '' ),
	);
}

add_action( 'phpmailer_init', function ( $mailer ) {
	list( $user, $pass ) = ser_smtp_credentials();
	if ( '' === $user || '' === $pass ) {
		return;
	}
	$mailer->isSMTP();
	$mailer->Host       = defined( 'SER_SMTP_HOST' ) ? SER_SMTP_HOST : 'smtp.gmail.com';
	$mailer->Port       = 587;
	$mailer->SMTPSecure = 'tls';
	$mailer->SMTPAuth   = true;
	$mailer->Username   = $user;
	$mailer->Password   = $pass;
	$mailer->setFrom( $user, get_bloginfo( 'name' ), false );
	$mailer->Sender = $user;
} );

add_action( 'admin_init', function () {
	register_setting( 'ser_mail', 'ser_smtp_user', array( 'sanitize_callback' => 'sanitize_email' ) );
	register_setting( 'ser_mail', 'ser_smtp_pass', array(
		// An empty field keeps the saved password; Google shows app passwords with spaces.
		'sanitize_callback' => function ( $value ) {
			$value = preg_replace( '/\s+/', '', (string) $value );
			return '' === $value ? (string) get_option( 'ser_smtp_pass', '' ) : $value;
		},
	) );
	register_setting( 'ser_mail', 'ser_purge_days', array( 'sanitize_callback' => 'absint' ) );
} );

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=' . SER_TYPE, 'Email settings', 'Email', 'manage_options', 'ser-mail', 'ser_mail_page' );
} );

function ser_mail_page() {
	$saved = '' !== (string) get_option( 'ser_smtp_pass', '' );
	?>
	<div class="wrap">
		<h1>Email settings</h1>
		<?php settings_errors(); ?>
		<p>For Gmail, use an <strong>app password</strong>, never your account password.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'ser_mail' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="ser_smtp_user">Sender address</label></th>
					<td><input class="regular-text" type="email" id="ser_smtp_user" name="ser_smtp_user" value="<?php echo esc_attr( get_option( 'ser_smtp_user', '' ) ); ?>"></td></tr>
				<tr><th><label for="ser_smtp_pass">App password</label></th>
					<td><input class="regular-text" type="password" id="ser_smtp_pass" name="ser_smtp_pass" value="" autocomplete="new-password" placeholder="<?php echo $saved ? 'Saved. Leave empty to keep it' : ''; ?>"></td></tr>
				<tr><th><label for="ser_purge_days">Delete sign-ups after (days)</label></th>
					<td><input class="small-text" type="number" min="0" id="ser_purge_days" name="ser_purge_days" value="<?php echo (int) get_option( 'ser_purge_days', 0 ); ?>"> <span class="description">0 keeps them. Use it on public demos.</span></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
