<?php

/**
 * Base URL validation for provider endpoints.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

use ArtisanPackUI\Ai\Support\BaseUrlGuard;

it( 'refuses link-local and metadata addresses however they are written', function ( string $url ): void {
    expect( ( new BaseUrlGuard( fn (): array => [] ) )->check( $url ) )->toBeString();
} )->with( [
    'dotted'             => 'http://169.254.169.254/latest',
    'other link-local'   => 'http://169.254.10.20',
    'decimal'            => 'http://2852039166',
    'hexadecimal'        => 'http://0xA9FEA9FE',
    'hexadecimal parts'  => 'http://0xa9.0xfe.0xa9.0xfe',
    'octal'              => 'http://0251.0376.0251.0376',
    'octal, long'        => 'http://025177524776',
    'two parts'          => 'http://169.16689662',
    'IPv6-mapped'        => 'http://[::ffff:169.254.169.254]',
    'IPv6-mapped hex'    => 'http://[::ffff:a9fe:a9fe]:80/',
    'IPv4-compatible'    => 'http://[::169.254.169.254]',
    'NAT64'              => 'http://[64:ff9b::a9fe:a9fe]',
    '6to4'               => 'http://[2002:a9fe:a9fe::1]',
    'IPv6 link-local'    => 'http://[fe80::1]',
    'IPv6 metadata'      => 'http://[fd00:ec2::254]',
    'other metadata'     => 'http://100.100.100.200',
    'metadata name'      => 'http://metadata.google.internal',
    'trailing dot'       => 'http://METADATA.google.internal./',
    'percent-encoded'    => 'http://%31%36%39.254.169.254',
    'full-width'         => 'http://１６９.254.169.254',
    'user info'          => 'http://example.com@169.254.169.254/',
] );

it( 'refuses anything that is not an http(s) URL', function ( string $url ): void {
    expect( ( new BaseUrlGuard( fn (): array => [] ) )->check( $url ) )->toBeString();
} )->with( [ 'file:///etc/hosts', 'gopher://127.0.0.1', 'ftp://example.com', 'example.com', '//example.com', 'http://' ] );

it( 'refuses a name that resolves to a blocked address', function ( array $addresses ): void {
    $guard = new BaseUrlGuard( fn (): array => $addresses );

    expect( $guard->check( 'http://ollama.example' ) )->toContain( 'cloud metadata' );
} )->with( [
    'IPv4'           => [ [ '169.254.169.254' ] ],
    'one of several' => [ [ '203.0.113.5', '169.254.1.1' ] ],
    'IPv6'           => [ [ 'fe80::1' ] ],
    'mapped'         => [ [ '::ffff:169.254.169.254' ] ],
] );

it( 'allows public, private and loopback addresses', function ( ?string $url ): void {
    expect( ( new BaseUrlGuard( fn (): array => [ '10.0.0.5' ] ) )->check( $url ) )->toBeNull();
} )->with( [
    'none'     => null,
    'blank'    => '  ',
    'loopback' => 'http://127.0.0.1:11434',
    'IPv6'     => 'http://[::1]:11434',
    'private'  => 'http://192.168.1.20:11434',
    'ULA'      => 'http://[fd12:3456::1]:11434',
    'name'     => 'http://host.docker.internal:11434',
    'service'  => 'http://my_ollama:11434',
    'public'   => 'https://proxy.example.com/v1',
] );

it( 'allows a name that does not resolve', function (): void {
    expect( ( new BaseUrlGuard( fn (): array => [] ) )->check( 'http://ollama.internal:11434' ) )->toBeNull();
} );
