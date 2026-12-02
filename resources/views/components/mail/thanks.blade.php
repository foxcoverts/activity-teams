@props([
    'team' => null,
])

{{ __('Thanks') }},<br>
{{ \App\Support\TeamMailIdentity::thanksName($team) }}
