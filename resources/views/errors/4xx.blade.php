@extends('errors.layout')
@section('title', 'Não deu certo')
@section('code'){{ $exception->getStatusCode() }}@endsection
@section('heading', 'Não deu certo')
@section('message', 'Não foi possível abrir esta página. Volte e tente de novo.')

