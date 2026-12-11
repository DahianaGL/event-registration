<?php
/** Search and social metadata for event pages. Stays out of the way if an SEO plugin is active. */

defined( 'ABSPATH' ) || exit;

function ser_seo_event() {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) ) {
		return null;
	}
	$post_id = ser_event_page_id();
	return $post_id ? array( $post_id, ser_event( $post_id ) ) : null;
}

add_filter( 'document_title_parts', function ( $parts ) {
	$found = ser_seo_event();
	if ( $found && $found[1]['seo_title'] ) {
		$parts['title'] = $found[1]['seo_title'];
	}
	return $parts;
} );

// Confirmation and result screens must not be indexed.
add_filter( 'wp_robots', function ( $robots ) {
	if ( ser_event_page_id() && array_intersect_key( $_GET, array_flip( array( 'ser_confirm', 'registered', 'check_email', 'ser_ics' ) ) ) ) {
		$robots['noindex'] = true;
	}
	return $robots;
} );

add_action( 'wp_head', function () {
	$found = ser_seo_event();
	if ( ! $found ) {
		return;
	}
	list( $post_id, $event ) = $found;

	$name        = trim( $event['title'] . ' ' . $event['accent'] );
	$title       = $event['seo_title'] ? $event['seo_title'] : $name;
	$description = $event['description'] ? $event['description'] : wp_html_excerpt( $event['intro'], 155, '…' );
	$image       = $event['hero'] ? ser_asset( $event['hero'] ) : '';
	$url         = get_permalink( $post_id );

	echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
	$tags = array(
		'og:type'        => 'website',
		'og:title'       => $title,
		'og:description' => $description,
		'og:url'         => $url,
		'og:site_name'   => $event['brand'],
		'og:image'       => $image,
	);
	foreach ( array_filter( $tags ) as $property => $content ) {
		echo '<meta property="' . esc_attr( $property ) . '" content="' . esc_attr( $content ) . '">' . "\n";
	}
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";

	if ( ! $event['start'] || ! $event['end'] ) {
		return;
	}
	$date = function ( $local ) {
		return ( new DateTime( $local, wp_timezone() ) )->format( DateTime::ATOM );
	};
	$schema = array(
		'@context'            => 'https://schema.org',
		'@type'               => 'Event',
		'name'                => $name,
		'description'         => $description,
		'startDate'           => $date( $event['start'] ),
		'endDate'             => $date( $event['end'] ),
		'eventStatus'         => 'https://schema.org/EventScheduled',
		'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
		'location'            => array( '@type' => 'Place', 'name' => $event['location'], 'address' => $event['location'] ),
		'organizer'           => array( '@type' => 'Organization', 'name' => $event['brand'], 'url' => home_url( '/' ) ),
		'offers'              => array(
			'@type'         => 'Offer',
			'price'         => '0',
			'priceCurrency' => 'USD',
			'url'           => $url,
			'availability'  => 'https://schema.org/' . ( 0 === ser_seats_left( $post_id, (int) $event['capacity'] ) ? 'SoldOut' : 'InStock' ),
		),
	);
	if ( $image ) {
		$schema['image'] = array( $image );
	}
	// JSON_HEX_TAG keeps page content from closing the script element.
	echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n";
}, 5 );
