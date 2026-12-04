@props(['url', 'brand' => null])
<tr>
<td align="center">
<table class="header" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" class="header-cell">
@if ($brand)
<span class="header-brand">{{ $brand }}</span>
@else
<a href="{{ $url }}" style="display: inline-block;">
@if (file_exists(public_path('plataforma/logo.png')))
<img src="{{ asset('plataforma/logo.png') }}" class="logo" width="128" height="40" alt="{{ config('app.name') }}">
@else
<span class="header-brand">{{ config('app.name') }}</span>
@endif
</a>
@endif
</td>
</tr>
<tr><td class="header-line" height="3"></td></tr>
</table>
</td>
</tr>
