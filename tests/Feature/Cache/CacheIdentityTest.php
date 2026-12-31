<?php

/**
 * Which runs may share a cached answer.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

use ArtisanPackUI\Ai\Contracts\CredentialResolver;
use ArtisanPackUI\Ai\Credentials\Credentials;
use Tests\Support\FakeAgent;

beforeEach( function (): void {
    config( [ 'artisanpack.ai.cache.enabled' => true, 'artisanpack.ai.cache.ttl' => 60 ] );

    $this->useCredentials = function ( string $provider = 'anthropic', ?string $baseUrl = null ): void {
        $resolver = app( CredentialResolver::class );
        $resolver->setOverride( new Credentials( provider: $provider, apiKey: 'k', defaultModel: 'haiku', baseUrl: $baseUrl ) );
        $resolver->useStore( fn () => null );
    };

    $this->calls = function ( array $tools = [] ): int {
        $agent = FakeAgent::for( 'same' )->withTools( $tools );
        $agent->run();

        return $agent->executeCallCount;
    };

    ( $this->useCredentials )();

    expect( ( $this->calls )() )->toBe( 1 );
} );

it( 'serves an identical run from the cache', function (): void {
    expect( ( $this->calls )() )->toBe( 0 );
} );

it( 'does not share answers between providers', function (): void {
    ( $this->useCredentials )( 'openai' );

    expect( ( $this->calls )() )->toBe( 1 );
} );

it( 'does not share answers between base URLs', function (): void {
    ( $this->useCredentials )( 'anthropic', 'https://proxy.example.com/v1' );

    expect( ( $this->calls )() )->toBe( 1 );
} );

it( 'does not share answers between instructions', function (): void {
    config( [ 'artisanpack.ai.features' => [ 'fake.echo' => [ 'instructions' => 'Answer in capitals.' ] ] ] );

    expect( ( $this->calls )() )->toBe( 1 );
} );

it( 'neither reads nor writes the cache for a run with tools', function (): void {
    expect( ( $this->calls )( [ 'SomeTool' ] ) )->toBe( 1 );
    expect( ( $this->calls )( [ 'SomeTool' ] ) )->toBe( 1 );
    expect( ( $this->calls )( [ 'OtherTool' ] ) )->toBe( 1 );
    expect( ( $this->calls )() )->toBe( 0 );
} );

it( 'counts tools added through the ap.ai.registerTools filter', function (): void {
    addFilter( 'ap.ai.registerTools', fn ( array $tools ): array => [ ...$tools, 'HostTool' ] );

    try {
        expect( ( $this->calls )() )->toBe( 1 );
    } finally {
        removeAllFilters( 'ap.ai.registerTools' );
    }
} );

it( 'skips the cache for a filter that only adds tools in some contexts, without applying it early', function (): void {
    $applied = 0;

    addFilter( 'ap.ai.registerTools', function ( array $tools, array $context ) use ( &$applied ): array {
        $applied++;

        return $context['attachments'] > 0 ? [ ...$tools, 'ImageTool' ] : $tools;
    } );

    try {
        expect( ( $this->calls )() )->toBe( 1 );
        expect( ( $this->calls )() )->toBe( 1 );
        expect( $applied )->toBe( 0 );
    } finally {
        removeAllFilters( 'ap.ai.registerTools' );
    }

    expect( ( $this->calls )() )->toBe( 0 );
} );
