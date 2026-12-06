{{-- Troca português/inglês nas páginas públicas (anúncios e site da profissional). --}}
@props(['class' => ''])
@php($langNow = \App\Http\Middleware\SetPublicLocale::current())
<nav {{ $attributes->merge(['class' => trim('lang-switch '.$class)]) }} aria-label="{{ __('Idioma') }}">
    <a href="{{ \App\Http\Middleware\SetPublicLocale::switchUrl(request(), 'pt') }}" hreflang="pt-BR" lang="pt-BR" @if ($langNow === 'pt') aria-current="true" @endif>PT</a>
    <a href="{{ \App\Http\Middleware\SetPublicLocale::switchUrl(request(), 'en') }}" hreflang="en" lang="en" @if ($langNow === 'en') aria-current="true" @endif>EN</a>
</nav>
