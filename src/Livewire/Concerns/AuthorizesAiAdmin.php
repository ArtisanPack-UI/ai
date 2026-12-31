<?php

/**
 * Livewire concern that guards the AI admin components.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

namespace ArtisanPackUI\Ai\Livewire\Concerns;

use Illuminate\Contracts\Auth\Access\Gate;

/**
 * Checks the AI admin ability on every request to the component.
 *
 * Livewire calls `boot{Trait}()` before mounting and again before every
 * action and property update, so one hook covers them all. The ability is
 * the one the JSON API checks: `artisanpack.ai.api.ability`.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */
trait AuthorizesAiAdmin
{
    /**
     * Abort with a 403 when the user may not manage AI settings.
     *
     * @since 1.2.1
     *
     * @return void
     */
    public function bootAuthorizesAiAdmin(): void
    {
        app( Gate::class )->authorize(
            (string) config( 'artisanpack.ai.api.ability', 'manage_ai_settings' ),
        );
    }
}
