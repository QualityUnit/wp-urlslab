<?php
define( 'URLSLAB_ADVANCED_CACHE', true );

if (
	isset( $_SERVER['REQUEST_METHOD'] ) &&
	'GET' === $_SERVER['REQUEST_METHOD'] &&
	(
		! isset( $_SERVER['HTTP_COOKIE'] ) ||
		! preg_match( '/(comment_author|wp-postpass|logged|wptouch_switch_toggle)/', $_SERVER['HTTP_COOKIE'] )
	) &&
	(
		! isset( $_SERVER['REQUEST_URI'] ) ||
		! preg_match( '/(comment_author|wp-postpass|logged|wptouch_switch_toggle)/', $_SERVER['REQUEST_URI'] )
	)
) {
	if ( isset( $_SERVER['UL_UPL'] ) ) {
		if ( ! class_exists( 'Urlslab_Visitor_Ip', false ) && is_file( __DIR__ . '/includes/class-urlslab-visitor-ip.php' ) ) {
			require_once __DIR__ . '/includes/class-urlslab-visitor-ip.php';
		}

		$ip = class_exists( 'Urlslab_Visitor_Ip', false ) ? Urlslab_Visitor_Ip::get() : '';
		if ( ! empty( $ip ) ) {
			$file_name = $_SERVER['UL_UPL'] . '/urlslab/' . md5( $ip ) . '_lock.html';
			if ( is_file( $file_name ) ) {
				$time = file_get_contents( $file_name );
				if ( is_numeric( $time ) && $time > time() ) {
					// remove header
					header_remove();
					@header( 'HTTP/1.1 429 Too Many Requests' );
					@header( 'Expires: Thu, 1 Jan 1970 00:00:00 GMT' );
					@header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
					@header( 'Cache-Control: post-check=0, pre-check=0', false );
					@header( 'Pragma: no-cache' );
					echo 'IP blocked';
					die();
				} else {
					unlink( $file_name );
				}
			}
		}
	}
}
