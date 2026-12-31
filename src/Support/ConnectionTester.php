<?php

/**
 * Test-connection utility for admin UIs.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\Ai\Support;

use ArtisanPackUI\Ai\Credentials\Credentials;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies whether stored credentials can actually reach the provider.
 *
 * The admin UI (issue #14) calls `test()` from a Livewire action to flash a
 * pass/fail toast. Kept small on purpose — a rich transport layer lives in
 * `laravel/ai`; this class only reaches for the cheapest liveness endpoint
 * available per provider so we don't burn tokens on every save.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.0.0
 */
final class ConnectionTester
{
    /**
     * Result codes returned by `test()`.
     */
    public const RESULT_OK               = 'ok';
    public const RESULT_UNSUPPORTED      = 'unsupported';
    public const RESULT_MISSING_KEY      = 'missing_key';
    public const RESULT_MISSING_BASE_URL = 'missing_base_url';
    public const RESULT_ERROR            = 'error';

    /**
     * Build the tester.
     *
     * @since 1.2.1
     *
     * @param  BaseUrlGuard  $urlGuard  Base URL validation.
     */
    public function __construct( private BaseUrlGuard $urlGuard = new BaseUrlGuard() )
    {
    }

    /**
     * Run a lightweight liveness check for the given credentials.
     *
     * Currently supports:
     *
     *   - `ollama`: `GET {base_url}/api/tags` — always safe, no cost.
     *   - `anthropic`: `GET {base_url}/models` with the API key — quick + free,
     *     verifies the key. Defaults to `https://api.anthropic.com/v1`.
     *   - `openai`: `GET {base_url}/models` with the API key. Defaults to
     *     `https://api.openai.com/v1`.
     *
     * Redirects are never followed, so the key only goes to the checked host.
     *
     * Every other provider returns `RESULT_UNSUPPORTED` for now — the admin
     * UI surfaces that as "connection check unavailable" without failing
     * the save.
     *
     * @since 1.0.0
     *
     * @param  Credentials  $credentials  Credentials to probe.
     *
     * @return array{ result: string, message: string }
     */
    public function test( Credentials $credentials ): array
    {
        $urlError = $this->urlGuard->check( $credentials->baseUrl );

        if ( null !== $urlError ) {
            return [
                'result'  => self::RESULT_ERROR,
                'message' => $urlError,
            ];
        }

        try {
            return match ( $credentials->provider ) {
                'ollama'    => $this->testOllama( $credentials ),
                'anthropic' => $this->testAnthropic( $credentials ),
                'openai'    => $this->testOpenai( $credentials ),
                default     => [
                    'result'  => self::RESULT_UNSUPPORTED,
                    'message' => (string) __(
                        'Connection tests are not implemented for provider ":provider"; credentials will still be saved.',
                        [ 'provider' => $credentials->provider ],
                    ),
                ],
            };
        } catch ( Throwable $exception ) {
            // Deliberately do NOT surface `$exception->getMessage()` — cloud
            // provider errors sometimes echo request headers or response
            // bodies, and a hostile Ollama daemon could return arbitrary
            // text. Return a generic error and log the raw exception for
            // the operator to inspect.
            report( $exception );

            return [
                'result'  => self::RESULT_ERROR,
                'message' => (string) __( 'Connection failed. Check the application log for details.' ),
            ];
        }
    }

    /**
     * Probe an Ollama daemon at `{base_url}/api/tags`.
     *
     * @since 1.0.0
     *
     * @param  Credentials  $credentials  Ollama credentials.
     *
     * @return array{ result: string, message: string }
     */
    protected function testOllama( Credentials $credentials ): array
    {
        $baseUrl = null === $credentials->baseUrl ? '' : trim( $credentials->baseUrl );

        if ( '' === $baseUrl ) {
            return [
                'result'  => self::RESULT_MISSING_BASE_URL,
                'message' => (string) __( 'Ollama requires a base URL (default: http://127.0.0.1:11434).' ),
            ];
        }

        $response = Http::timeout( 5 )->withoutRedirecting()->get( rtrim( $baseUrl, '/' ) . '/api/tags' );

        if ( $response->successful() ) {
            return [
                'result'  => self::RESULT_OK,
                'message' => (string) __( 'Connected to Ollama daemon at :url.', [ 'url' => $baseUrl ] ),
            ];
        }

        return [
            'result'  => self::RESULT_ERROR,
            'message' => (string) __(
                'Ollama daemon at :url returned HTTP :status.',
                [ 'url' => $baseUrl, 'status' => $response->status() ],
            ),
        ];
    }

    /**
     * Probe Anthropic's `/v1/models` endpoint.
     *
     * @since 1.0.0
     *
     * @param  Credentials  $credentials  Anthropic credentials.
     *
     * @return array{ result: string, message: string }
     */
    protected function testAnthropic( Credentials $credentials ): array
    {
        if ( '' === $credentials->apiKey ) {
            return [
                'result'  => self::RESULT_MISSING_KEY,
                'message' => (string) __( 'Anthropic requires an API key.' ),
            ];
        }

        $response = Http::timeout( 5 )
            ->withoutRedirecting()
            ->withHeaders( [
                'x-api-key'         => $credentials->apiKey,
                'anthropic-version' => '2023-06-01',
            ] )
            ->get( $this->endpoint( $credentials, 'https://api.anthropic.com/v1' ) . '/models' );

        return $this->summariseCloudResponse( $response->successful(), $response->status(), 'Anthropic' );
    }

    /**
     * Probe OpenAI's `/v1/models` endpoint.
     *
     * @since 1.0.0
     *
     * @param  Credentials  $credentials  OpenAI credentials.
     *
     * @return array{ result: string, message: string }
     */
    protected function testOpenai( Credentials $credentials ): array
    {
        if ( '' === $credentials->apiKey ) {
            return [
                'result'  => self::RESULT_MISSING_KEY,
                'message' => (string) __( 'OpenAI requires an API key.' ),
            ];
        }

        $response = Http::timeout( 5 )
            ->withoutRedirecting()
            ->withToken( $credentials->apiKey )
            ->get( $this->endpoint( $credentials, 'https://api.openai.com/v1' ) . '/models' );

        return $this->summariseCloudResponse( $response->successful(), $response->status(), 'OpenAI' );
    }

    /**
     * Address a cloud provider is reached at: the configured base URL, as at
     * runtime, or the provider's own.
     *
     * @since 1.2.1
     *
     * @param  Credentials  $credentials  Credentials to probe.
     * @param  string       $default      The provider's own base URL.
     *
     * @return string
     */
    protected function endpoint( Credentials $credentials, string $default ): string
    {
        $baseUrl = trim( (string) $credentials->baseUrl );

        return rtrim( '' === $baseUrl ? $default : $baseUrl, '/' );
    }

    /**
     * Shared success/failure summariser for cloud providers.
     *
     * @since 1.0.0
     *
     * @param  bool    $successful  Whether the response was 2xx.
     * @param  int     $status      HTTP status code.
     * @param  string  $vendor      Human-readable vendor name.
     *
     * @return array{ result: string, message: string }
     */
    protected function summariseCloudResponse( bool $successful, int $status, string $vendor ): array
    {
        if ( $successful ) {
            return [
                'result'  => self::RESULT_OK,
                'message' => (string) __( 'Authenticated against :vendor.', [ 'vendor' => $vendor ] ),
            ];
        }

        return [
            'result'  => self::RESULT_ERROR,
            'message' => (string) __(
                ':vendor returned HTTP :status.',
                [ 'vendor' => $vendor, 'status' => $status ],
            ),
        ];
    }
}
