<x-mail::message>
{!! $markdownBody !!}

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
Abrir
</x-mail::button>
@endif

{{ config('app.name') }}
</x-mail::message>
