@extends('errors.layout')
@section('title', 'Voltamos já')
@section('code', '503')
@section('heading', 'Voltamos já')
@section('message', 'Estamos fazendo uma melhoria rápida. Em poucos minutos tudo volta ao normal.')
@section('action')<button class="e-btn e-btn--gold" type="button" onclick="location.reload()">Tentar de novo</button>@endsection
