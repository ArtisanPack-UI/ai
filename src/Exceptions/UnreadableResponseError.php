<?php

/**
 * Provider answered, but the answer couldn't be used.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

namespace ArtisanPackUI\Ai\Exceptions;

use Throwable;

/**
 * Carries the token counts of a response that was billed but couldn't be
 * decoded, so `ArtisanPackAgent::run()` can still record its usage.
 *
 * Extends {@see FeatureError}, so existing `catch` blocks keep working.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */
class UnreadableResponseError extends FeatureError
{
    /**
     * Prompt tokens the provider reported.
     *
     * @since 1.2.1
     *
     * @var int
     */
    public int $inputTokens = 0;

    /**
     * Completion tokens the provider reported.
     *
     * @since 1.2.1
     *
     * @var int
     */
    public int $outputTokens = 0;

    /**
     * Build the exception from a decoding failure and the reported usage.
     *
     * @since 1.2.1
     *
     * @param  Throwable  $cause         Decoding failure; its message is reused.
     * @param  int        $inputTokens   Prompt tokens.
     * @param  int        $outputTokens  Completion tokens.
     *
     * @return self
     */
    public static function fromFailure( Throwable $cause, int $inputTokens, int $outputTokens ): self
    {
        $error               = new self( $cause->getMessage(), 0, $cause );
        $error->inputTokens  = $inputTokens;
        $error->outputTokens = $outputTokens;

        return $error;
    }
}
