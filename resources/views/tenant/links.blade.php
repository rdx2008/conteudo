@extends('layouts.luxe')

@section('title', $name)
@section('description', (string) ($bio ?? 'Links de '.$name))
@if ($photo)
    @section('og_image', url($photo))
@endif

@section('content')
    <main @class(['lx-bio', 'is-'.$background, 'shape-'.$shape])
          style="--accent: {{ $accent }}; @if ($background === 'photo') --bio-img: url('{{ $heroImage }}'); @endif">
        <div class="lx-bio-card">
            @if ($photo)
                <img src="{{ $photo }}" alt="{{ $name }}" class="lx-bio-photo">
            @else
                <span class="lx-bio-initial" aria-hidden="true">{{ mb_substr($name, 0, 1) }}</span>
            @endif

            <h1>{{ $name }}</h1>
            @if ($bio)
                <p class="lx-bio-text">{{ $bio }}</p>
            @endif

            <nav class="lx-bio-links" aria-label="Links">
                @forelse ($buttons as $button)
                    <a href="{{ $button['url'] }}" class="lx-bio-btn lx-reveal is-in" rel="noopener"
                       @if ($button['type'] === 'whatsapp' || $button['type'] === 'instagram' || $button['type'] === 'custom') target="_blank" @endif>
                        <span class="ico" aria-hidden="true">{{ $button['icon'] }}</span>
                        <span>{{ $button['label'] }}</span>
                    </a>
                @empty
                    <p class="lx-bio-text">Nenhum link publicado ainda.</p>
                @endforelse
            </nav>

            <p class="lx-bio-foot">✦ Atendimento exclusivo para maiores de 18 anos ✦</p>
        </div>
    </main>
@endsection
