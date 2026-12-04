<x-mail::message :brand="$brand">
{!! $markdownBody !!}

@if ($actionUrl)
<x-mail::button :url="$actionUrl">
Abrir
</x-mail::button>
@endif
</x-mail::message>
