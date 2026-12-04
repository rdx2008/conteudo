@props(['brand' => null])
{{-- Cabeçalho escuro com o logo LUX (ou o nome da profissional, quando o
     e-mail sai em nome dela) e rodapé discreto. Tema: themes/lux.css. --}}
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="config('app.url')" :brand="$brand" />
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
@if ($brand)
Enviado por {{ $brand }} com {{ config('app.name') }}.
@else
© {{ date('Y') }} {{ config('app.name') }}
@endif
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
