{{-- hreflang: a mesma página em português e em inglês. --}}
<link rel="alternate" hreflang="pt-BR" href="{{ request()->fullUrlWithQuery(['lang' => 'pt']) }}">
<link rel="alternate" hreflang="en" href="{{ request()->fullUrlWithQuery(['lang' => 'en']) }}">
<link rel="alternate" hreflang="x-default" href="{{ request()->fullUrlWithQuery(['lang' => null]) }}">
