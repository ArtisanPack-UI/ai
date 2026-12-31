<?php

/**
 * Validation for administrator-supplied provider base URLs.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

namespace ArtisanPackUI\Ai\Support;

use Closure;

/**
 * Rejects base URLs that aren't plain http(s) or that lead to a link-local
 * or cloud-metadata address.
 *
 * Loopback and private addresses stay allowed on purpose: a self-hosted
 * Ollama daemon normally lives on one. A host name that doesn't resolve is
 * allowed too, since a request to it can't reach anything.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */
class BaseUrlGuard
{
    /**
     * Host names that cloud providers reserve for instance metadata.
     *
     * @since 1.2.1
     *
     * @var array<int, string>
     */
    protected const BLOCKED_HOSTS = [
        'metadata.google.internal',
        'metadata',
        'instance-data',
        'instance-data.ec2.internal',
    ];

    /**
     * Metadata addresses outside the link-local ranges.
     *
     * @since 1.2.1
     *
     * @var array<int, string>
     */
    protected const BLOCKED_ADDRESSES = [
        '100.100.100.200',
        'fd00:ec2::254',
        'fd20:ce::254',
    ];

    /**
     * Build the guard.
     *
     * @since 1.2.1
     *
     * @param  Closure|null  $resolver  `function ( string $host ): array` returning IP addresses. Defaults to DNS.
     */
    public function __construct( protected ?Closure $resolver = null )
    {
    }

    /**
     * Check a base URL.
     *
     * @since 1.2.1
     *
     * @param  string|null  $baseUrl  URL to check. Blank means "the provider's own address" and passes.
     *
     * @return string|null Error message, or null when the URL is allowed.
     */
    public function check( ?string $baseUrl ): ?string
    {
        $baseUrl = null === $baseUrl ? '' : trim( $baseUrl );

        if ( '' === $baseUrl ) {
            return null;
        }

        $parts = parse_url( $baseUrl );

        if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) ) {
            if ( is_array( $parts ) && isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) {
                return (string) __( 'Base URL scheme must be http or https.' );
            }

            return (string) __( 'Base URL must include a scheme and host (e.g. http://127.0.0.1:11434).' );
        }

        if ( ! in_array( strtolower( $parts['scheme'] ), [ 'http', 'https' ], true ) ) {
            return (string) __( 'Base URL scheme must be http or https.' );
        }

        $host = strtolower( rtrim( trim( $parts['host'], '[]' ), '.' ) );

        if ( in_array( $host, self::BLOCKED_HOSTS, true ) ) {
            return (string) __( 'Base URL host is not allowed (cloud metadata alias).' );
        }

        // HTTP clients decode percent signs and map full-width characters in
        // a host, so what they connect to could differ from what is checked.
        if ( ! str_contains( $host, ':' ) && 1 !== preg_match( '/^[a-z0-9._-]+$/', $host ) ) {
            return (string) __( 'Base URL host contains characters that are not allowed.' );
        }

        $literal   = $this->literalAddress( $host );
        $addresses = null === $literal ? $this->lookUp( $host ) : [ $literal ];

        foreach ( $addresses as $address ) {
            if ( $this->isBlockedAddress( $address ) ) {
                return (string) __( 'Base URL host is not allowed (cloud metadata range).' );
            }
        }

        return null;
    }

    /**
     * Read a host as an IP address, including the shorthand IPv4 forms
     * (decimal, hexadecimal, octal, fewer than four parts) HTTP clients accept.
     *
     * @since 1.2.1
     *
     * @param  string  $host  Lower-case host without brackets.
     *
     * @return string|null Canonical address, or null when the host is a name.
     */
    protected function literalAddress( string $host ): ?string
    {
        $host = explode( '%', $host )[0];

        if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
            return $host;
        }

        $parts = explode( '.', $host );

        if ( count( $parts ) > 4 ) {
            return null;
        }

        $numbers = [];

        foreach ( $parts as $part ) {
            if ( 1 === preg_match( '/^0x([0-9a-f]{0,8})$/', $part, $match ) ) {
                $numbers[] = (int) hexdec( '0' . $match[1] );
            } elseif ( 1 === preg_match( '/^0[0-7]{1,12}$/', $part ) ) {
                $numbers[] = (int) octdec( $part );
            } elseif ( 1 === preg_match( '/^[0-9]{1,10}$/', $part ) ) {
                $numbers[] = (int) $part;
            } else {
                return null;
            }
        }

        $last  = array_pop( $numbers );
        $value = $last;

        foreach ( $numbers as $index => $number ) {
            if ( $number > 255 ) {
                return null;
            }

            $value += $number << ( 24 - 8 * $index );
        }

        if ( $last >= 2 ** ( 32 - 8 * count( $numbers ) ) ) {
            return null;
        }

        return long2ip( $value );
    }

    /**
     * Resolve a host name to its IPv4 and IPv6 addresses.
     *
     * @since 1.2.1
     *
     * @param  string  $host  Host name.
     *
     * @return array<int, string>
     */
    protected function lookUp( string $host ): array
    {
        if ( null !== $this->resolver ) {
            return ( $this->resolver )( $host );
        }

        $addresses = gethostbynamel( $host );
        $addresses = false === $addresses ? [] : $addresses;
        $records   = @dns_get_record( $host, DNS_AAAA );

        foreach ( false === $records ? [] : $records as $record ) {
            if ( isset( $record['ipv6'] ) ) {
                $addresses[] = (string) $record['ipv6'];
            }
        }

        return $addresses;
    }

    /**
     * Whether an address is link-local or a known metadata address, also when
     * an IPv4 address is wrapped in an IPv6 one.
     *
     * @since 1.2.1
     *
     * @param  string  $address  IPv4 or IPv6 address.
     *
     * @return bool
     */
    protected function isBlockedAddress( string $address ): bool
    {
        $packed = @inet_pton( $address );

        if ( false === $packed ) {
            return false;
        }

        foreach ( self::BLOCKED_ADDRESSES as $blocked ) {
            if ( inet_pton( $blocked ) === $packed ) {
                return true;
            }
        }

        if ( 4 === strlen( $packed ) ) {
            return str_starts_with( $packed, "\xA9\xFE" );
        }

        // fe80::/10 — IPv6 link-local.
        if ( "\xFE" === $packed[0] && 0x80 === ( ord( $packed[1] ) & 0xC0 ) ) {
            return true;
        }

        // IPv4-compatible (::/96), IPv4-mapped (::ffff:0:0/96) and NAT64
        // (64:ff9b::/96) carry the IPv4 address in the last four bytes;
        // 6to4 (2002::/16) carries it in bytes two to five.
        $zeros  = str_repeat( "\0", 10 );
        $prefix = substr( $packed, 0, 12 );

        if ( in_array( $prefix, [ $zeros . "\0\0", $zeros . "\xFF\xFF", "\x00\x64\xFF\x9B" . str_repeat( "\0", 8 ) ], true ) ) {
            return $this->isBlockedAddress( (string) inet_ntop( substr( $packed, 12 ) ) );
        }

        if ( str_starts_with( $packed, "\x20\x02" ) ) {
            return $this->isBlockedAddress( (string) inet_ntop( substr( $packed, 2, 4 ) ) );
        }

        return false;
    }
}
