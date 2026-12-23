@extends('layouts.error')
@section('code', 'ERROR 403')
@section('title', 'You cannot open this page')
@section('message', $exception->getMessage() ?: 'You do not have access to this page.')
