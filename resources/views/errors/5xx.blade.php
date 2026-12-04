@extends('errors.layout')
@section('title', 'Algo deu errado')
@section('code'){{ $exception->getStatusCode() }}@endsection
@section('heading', 'Algo deu errado')
@section('message', 'Tivemos um problema do nosso lado. Tente de novo em alguns instantes.')

