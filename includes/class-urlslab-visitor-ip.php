<?php

/**
 * Detects IP address of the visitor.
 *
 * Forwarding headers can be sent by anybody, so they are used only if the request was delivered by a trusted proxy.
 * This file is loaded also from advanced-cache.php (before WordPress is initialized), therefore it must not
 * depend on any WordPress function or other class of the plugin.
 *
 * Trusted by default are private and reserved networks (local reverse proxy, load balancer, docker) and Cloudflare.
 * Other public proxies can be added in wp-config.php, e.g.:
 *
 *     define( 'URLSLAB_TRUSTED_PROXIES', '203.0.113.10, 198.51.100.0/24' );
 *
 * Value '*' trusts forwarding headers of every request. Use it only if the web server is not reachable directly.
 */
class Urlslab_Visitor_Ip {

	// https://www.cloudflare.com/ips/
	const CLOUDFLARE_NETWORKS = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	// Carrier grade NAT range is used by some load balancers, but it is not covered by FILTER_FLAG_NO_PRIV_RANGE.
	const SHARED_NETWORK = '100.64.0.0/10';

	public static function get(): string {
		return self::detect( $_SERVER, defined( 'URLSLAB_TRUSTED_PROXIES' ) ? URLSLAB_TRUSTED_PROXIES : '' );
	}

	/**
	 * @param array $server content of $_SERVER
	 * @param string|array $trusted_proxies IP addresses or networks in CIDR notation
	 */
	public static function detect( array $server, $trusted_proxies = '' ): string {
		$remote_ip = self::normalize( $server['REMOTE_ADDR'] ?? '' );
		if ( ! is_array( $trusted_proxies ) ) {
			$trusted_proxies = preg_split( '/[\s,]+/', (string) $trusted_proxies, -1, PREG_SPLIT_NO_EMPTY );
		}

		$trust_all = in_array( '*', $trusted_proxies, true );
		if ( ! $trust_all && '' !== $remote_ip && ! self::is_trusted_proxy( $remote_ip, $trusted_proxies ) ) {
			return $remote_ip;
		}

		$cloudflare_ip = self::normalize( $server['HTTP_CF_CONNECTING_IP'] ?? '' );
		$hops          = array();
		foreach ( explode( ',', (string) ( $server['HTTP_X_FORWARDED_FOR'] ?? '' ) ) as $hop ) {
			$hop = self::normalize( $hop );
			if ( '' !== $hop ) {
				$hops[] = $hop;
			}
		}
		if ( empty( $hops ) ) {
			$real_ip = self::normalize( $server['HTTP_X_REAL_IP'] ?? '' );
			if ( '' !== $real_ip ) {
				$hops[] = $real_ip;
			}
		}

		if ( $trust_all ) {
			if ( '' !== $cloudflare_ip ) {
				return $cloudflare_ip;
			}

			return $hops[0] ?? $remote_ip;
		}

		if ( empty( $hops ) ) {
			// The proxy doesn't tell us who is behind it, Cloudflare header is the only information left.
			return '' !== $cloudflare_ip ? $cloudflare_ip : $remote_ip;
		}

		// Every proxy appends the address of its peer, so only the part added by trusted proxies (from right) is reliable.
		$chain = array_reverse( $hops );
		array_unshift( $chain, $remote_ip );
		foreach ( $chain as $hop ) {
			if ( '' === $hop ) {
				continue;
			}
			if ( '' !== $cloudflare_ip && self::is_in_networks( $hop, self::CLOUDFLARE_NETWORKS ) ) {
				return $cloudflare_ip;
			}
			if ( ! self::is_trusted_proxy( $hop, $trusted_proxies ) ) {
				return $hop;
			}
		}

		return $hops[0];
	}

	/**
	 * @param string $ip
	 * @param string $network IP address or network in CIDR notation
	 */
	public static function is_in_network( string $ip, string $network ): bool {
		$parts      = explode( '/', trim( $network ), 2 );
		$ip_bin     = self::to_binary( $ip );
		$subnet_bin = self::to_binary( trim( $parts[0] ) );
		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}

		$max_bits = strlen( $ip_bin ) * 8;
		$bits     = $max_bits;
		if ( isset( $parts[1] ) ) {
			$mask = trim( $parts[1] );
			if ( ! ctype_digit( $mask ) || (int) $mask > $max_bits ) {
				return false;
			}
			$bits = (int) $mask;
		}

		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}

		$remaining_bits = $bits % 8;
		if ( 0 === $remaining_bits ) {
			return true;
		}
		$mask = 0xFF & ( 0xFF << ( 8 - $remaining_bits ) );

		return ( ord( $ip_bin[ $bytes ] ) & $mask ) === ( ord( $subnet_bin[ $bytes ] ) & $mask );
	}

	private static function is_in_networks( string $ip, array $networks ): bool {
		foreach ( $networks as $network ) {
			if ( is_string( $network ) && self::is_in_network( $ip, $network ) ) {
				return true;
			}
		}

		return false;
	}

	private static function is_trusted_proxy( string $ip, array $trusted_proxies ): bool {
		return false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ||
			   self::is_in_network( $ip, self::SHARED_NETWORK ) ||
			   self::is_in_networks( $ip, self::CLOUDFLARE_NETWORKS ) ||
			   self::is_in_networks( $ip, $trusted_proxies );
	}

	/**
	 * @return string valid IP address without port or empty string
	 */
	private static function normalize( $ip ): string {
		if ( ! is_string( $ip ) ) {
			return '';
		}
		$ip = trim( $ip, " \t\n\r\0\x0B\"" );
		if ( preg_match( '/^\[([0-9a-fA-F:.]+)\](:\d+)?$/', $ip, $matches ) || preg_match( '/^(\d+\.\d+\.\d+\.\d+):\d+$/', $ip, $matches ) ) {
			$ip = $matches[1];
		}
		if ( 0 === stripos( $ip, '::ffff:' ) && false !== filter_var( substr( $ip, 7 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip = substr( $ip, 7 );
		}

		return false === filter_var( $ip, FILTER_VALIDATE_IP ) ? '' : $ip;
	}

	private static function to_binary( string $ip ) {
		return false === filter_var( $ip, FILTER_VALIDATE_IP ) ? false : inet_pton( $ip );
	}
}
