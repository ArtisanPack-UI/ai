<?php

/**
 * The Livewire admin components check the same ability as the JSON API.
 *
 * @package    ArtisanPack_UI
 * @subpackage Ai
 *
 * @since      1.2.1
 */

declare( strict_types=1 );

use ArtisanPackUI\Ai\Livewire\Admin\AiSettings;
use ArtisanPackUI\Ai\Livewire\Admin\FeatureToggles;
use ArtisanPackUI\Ai\Livewire\Admin\UsageDashboard;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

beforeEach( function (): void {
    $this->createSettingsTable();
    $this->createUsageTable();
} );

dataset( 'admin components', [ AiSettings::class, FeatureToggles::class, UsageDashboard::class ] );

it( 'refuses to mount without the ability', function ( string $component ): void {
    $this->signInAsAiAdmin( false );

    Livewire::test( $component )->assertForbidden();
} )->with( 'admin components' );

it( 'refuses to mount when the ability is not defined', function ( string $component ): void {
    Livewire::test( $component )->assertForbidden();
} )->with( 'admin components' );

it( 'refuses every action once the ability is gone', function ( string $component, string $action, array $arguments ): void {
    $this->signInAsAiAdmin();

    $test = Livewire::test( $component )->assertOk();

    Gate::define( 'manage_ai_settings', fn (): bool => false );

    $test->call( $action, ...$arguments )->assertForbidden();
} )->with( [
    [ AiSettings::class, 'save', [] ],
    [ AiSettings::class, 'testConnection', [] ],
    [ FeatureToggles::class, 'toggle', [ 'ai.summarize' ] ],
    [ FeatureToggles::class, 'enablePackage', [ 'artisanpack-ui/ai' ] ],
    [ FeatureToggles::class, 'disablePackage', [ 'artisanpack-ui/ai' ] ],
    [ UsageDashboard::class, 'openDrilldown', [ 'ai.summarize' ] ],
    [ UsageDashboard::class, 'closeDrilldown', [] ],
    [ UsageDashboard::class, '$set', [ 'from', '2026-01-01' ] ],
] );

it( 'uses the ability configured for the API', function (): void {
    config()->set( 'artisanpack.ai.api.ability', 'run_the_ai' );
    $this->signInAsAiAdmin();

    Livewire::test( FeatureToggles::class )->assertForbidden();

    Gate::define( 'run_the_ai', fn (): bool => true );

    Livewire::test( FeatureToggles::class )->assertOk();
} );
