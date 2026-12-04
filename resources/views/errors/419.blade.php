@extends('errors.layout')
@section('title', 'A página expirou')
@section('code', '419')
@section('heading', 'A página expirou')
@section('message', 'Ela ficou aberta por muito tempo e, por segurança, a sessão foi encerrada. Recarregue e tente de novo.')
@section('action')<button class="e-btn e-btn--gold" type="button" onclick="location.reload()">Recarregar a página</button>@endsection
