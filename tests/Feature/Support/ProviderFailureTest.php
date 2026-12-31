<?php

/**
 * What users see, what is logged and what is counted when a provider call goes wrong.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

use ArtisanPackUI\Ai\Agents\ContentRewriteAgent;
use ArtisanPackUI\Ai\Credentials\Credentials;
use ArtisanPackUI\Ai\Credentials\SettingsCredentialStore;
use ArtisanPackUI\Ai\Exceptions\FeatureError;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\AiServiceProvider as LaravelAiServiceProvider;

beforeEach( function (): void {
    $this->app->register( LaravelAiServiceProvider::class );
    $this->createSettingsTable();
    $this->createUsageTable();

    app( SettingsCredentialStore::class )->save( new Credentials( provider: 'anthropic', apiKey: 'sk-ant-abcd1234efgh' ) );

    $this->agent = ContentRewriteAgent::for( [ 'content' => 'Hello', 'intent' => 'shorter' ] );
} );

function anthropic_answer( string $text ): array
{
    return [
        'id'          => 'msg_1',
        'type'        => 'message',
        'role'        => 'assistant',
        'model'       => 'claude-haiku-4-5',
        'content'     => [ [ 'type' => 'text', 'text' => $text ] ],
        'stop_reason' => 'end_turn',
        'usage'       => [ 'input_tokens' => 1000, 'output_tokens' => 200 ],
    ];
}

it( 'keeps provider error details out of the message and logs them without the key', function (): void {
    Log::spy();
    Http::fake( [ '*' => Http::response( [
        'type'  => 'error',
        'error' => [ 'type' => 'authentication_error', 'message' => 'Bad key sk-ant-abcd1234efgh (sk-ant-****efgh) for org-Example' ],
    ], 401 ) ] );

    try {
        $this->agent->run();
        $this->fail( 'Expected a FeatureError.' );
    } catch ( FeatureError $error ) {
        expect( $error->getMessage() )
            ->not->toContain( 'sk-ant' )
            ->not->toContain( 'org-Example' )
            ->toContain( 'could not complete the request' );
        expect( $error->getPrevious() )->not->toBeNull();
    }

    Log::shouldHaveReceived( 'error' )
        ->withArgs( fn ( string $message, array $context = [] ): bool => str_contains( $message, 'provider call failed' )
            && 'anthropic' === $context['provider']
            && ! str_contains( json_encode( $context ), 'sk-ant' ) )
        ->once();

    expect( DB::table( 'ai_usage_events' )->count() )->toBe( 0 );
} );

it( 'records the tokens of an answer that cannot be decoded', function ( string $answer ): void {
    Http::fake( [ '*' => Http::response( anthropic_answer( $answer ) ) ] );

    expect( fn () => $this->agent->run() )->toThrow( FeatureError::class );

    $rows = DB::table( 'ai_usage_events' )->get();

    expect( $rows )->toHaveCount( 1 );
    expect( (int) $rows[0]->input_tokens )->toBe( 1000 );
    expect( (int) $rows[0]->output_tokens )->toBe( 200 );
    expect( (float) $rows[0]->estimated_cost_usd )->toBeGreaterThan( 0.0 );
} )->with( [ 'not JSON' => 'sorry', 'not an object' => '"text"' ] );
