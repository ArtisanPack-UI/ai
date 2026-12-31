@component('mail::message')
# AI spend is approaching your monthly cap

Month-to-date spend for **{{ $month }}** has reached **${{ number_format($spentUsd, 2) }}** — {{ (int) $thresholdPercentage }}% of your **${{ number_format($capUsd, 2) }}** cap.

@if ( $hardCapEnforced ?? false )
Once spend reaches the cap, AI features stop making new requests until next month. Answers that are already cached are still shown, and features marked as critical keep running.
@else
The cap is not enforced on this site, so AI features keep running after it is reached.
@endif

You'll only receive this warning once per calendar month.

Thanks,
{{ config('app.name') }}
@endcomponent
