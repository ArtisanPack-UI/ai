<?php

/**
 * A stored API key is only used with the endpoint it was entered for.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

use ArtisanPackUI\Ai\Credentials\Credentials;
use ArtisanPackUI\Ai\Credentials\SettingsCredentialStore;
use ArtisanPackUI\Ai\Livewire\Admin\AiSettings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach( function (): void {
    config()->set( 'artisanpack.ai.api.middleware', [ 'api', 'auth' ] );

    $this->createSettingsTable();
    $this->signInAsAiAdmin();

    $this->store = app( SettingsCredentialStore::class );
    $this->store->save( new Credentials( provider: 'anthropic', apiKey: 'stored-key', baseUrl: 'https://proxy.example.com/v1' ) );

    Http::fake( [ '*' => Http::response( [ 'data' => [] ] ) ] );
} );

dataset( 'other endpoints', [
    'another provider'               => [ 'openai', null ],
    'another provider, same address' => [ 'openai', 'https://proxy.example.com/v1' ],
    'another address'                => [ 'anthropic', 'http://127.0.0.1:9999/v1' ],
    'the default address'            => [ 'anthropic', null ],
] );

it( 'only returns the key for the same provider and base URL', function ( string $provider, ?string $baseUrl ): void {
    expect( $this->store->reusableApiKey( $provider, $baseUrl ) )->toBeNull();
    expect( $this->store->reusableApiKey( 'anthropic', ' https://proxy.example.com/v1/ ' ) )->toBe( 'stored-key' );
} )->with( 'other endpoints' );

it( 'asks for the key again when saving another endpoint in the admin', function ( string $provider, ?string $baseUrl ): void {
    Livewire::test( AiSettings::class )
        ->set( 'provider', $provider )
        ->set( 'baseUrl', $baseUrl )
        ->call( 'save' )
        ->assertHasErrors( [ 'apiKey' ] );

    expect( $this->store->load()->provider )->toBe( 'anthropic' );
    expect( $this->store->load()->baseUrl )->toBe( 'https://proxy.example.com/v1' );
} )->with( 'other endpoints' );

it( 'asks for the key again when saving another endpoint through the API', function ( string $provider, ?string $baseUrl ): void {
    $this->putJson( '/api/artisanpack-ai/settings', [ 'provider' => $provider, 'base_url' => $baseUrl ] )
        ->assertUnprocessable()
        ->assertJsonValidationErrors( [ 'api_key' ] );

    expect( $this->store->load()->provider )->toBe( 'anthropic' );
} )->with( 'other endpoints' );

it( 'never tests another endpoint with the stored key', function ( string $provider, ?string $baseUrl ): void {
    Livewire::test( AiSettings::class )
        ->set( 'provider', $provider )
        ->set( 'baseUrl', $baseUrl )
        ->call( 'testConnection' )
        ->assertSet( 'toast.type', 'error' );

    $this->postJson( '/api/artisanpack-ai/test-connection', [ 'provider' => $provider, 'base_url' => $baseUrl ] )
        ->assertUnprocessable();

    Http::assertNothingSent();
} )->with( 'other endpoints' );

it( 'drops the stored key when switching to Ollama', function (): void {
    $this->putJson( '/api/artisanpack-ai/settings', [ 'provider' => 'ollama', 'base_url' => 'http://127.0.0.1:11434' ] )
        ->assertSuccessful();

    expect( $this->store->load()->apiKey )->toBe( '' );

    $this->store->save( new Credentials( provider: 'anthropic', apiKey: 'stored-key' ) );

    Livewire::test( AiSettings::class )
        ->set( 'provider', 'ollama' )
        ->set( 'baseUrl', 'http://127.0.0.1:11434' )
        ->call( 'save' )
        ->assertHasNoErrors();

    expect( $this->store->load()->apiKey )->toBe( '' );
} );

it( 'still reuses the key when neither provider nor base URL changed', function (): void {
    Livewire::test( AiSettings::class )
        ->set( 'defaultModel', 'claude-opus-5' )
        ->call( 'save' )
        ->assertHasNoErrors()
        ->call( 'testConnection' )
        ->assertSet( 'toast.type', 'success' );

    $this->putJson( '/api/artisanpack-ai/settings', [ 'provider' => 'anthropic', 'base_url' => 'https://proxy.example.com/v1' ] )
        ->assertSuccessful();

    expect( $this->store->load()->apiKey )->toBe( 'stored-key' );

    Http::assertSent( fn ( Request $request ): bool => 'https://proxy.example.com/v1/models' === $request->url()
        && [ 'stored-key' ] === $request->header( 'x-api-key' ) );
} );

it( 'does not carry a hidden base URL over to another provider', function (): void {
    Livewire::test( AiSettings::class )
        ->set( 'provider', 'openai' )
        ->assertSet( 'baseUrl', null )
        ->set( 'provider', 'anthropic' )
        ->assertSet( 'baseUrl', 'https://proxy.example.com/v1' );
} );

it( 'refuses to save or test a blocked base URL for any provider', function ( string $provider ): void {
    Livewire::test( AiSettings::class )
        ->set( 'provider', $provider )
        ->set( 'baseUrl', 'http://2852039166/v1' )
        ->set( 'apiKey', 'new-key' )
        ->call( 'save' )
        ->assertHasErrors( [ 'baseUrl' ] )
        ->set( 'apiKey', 'new-key' )
        ->call( 'testConnection' )
        ->assertSet( 'toast.type', 'error' );

    $payload = [ 'provider' => $provider, 'api_key' => 'new-key', 'base_url' => 'http://2852039166/v1' ];

    $this->putJson( '/api/artisanpack-ai/settings', $payload )->assertJsonValidationErrors( [ 'base_url' ] );
    $this->postJson( '/api/artisanpack-ai/test-connection', $payload )->assertUnprocessable();

    expect( $this->store->load()->apiKey )->toBe( 'stored-key' );
    Http::assertNothingSent();
} )->with( [ 'anthropic', 'openai', 'ollama' ] );
