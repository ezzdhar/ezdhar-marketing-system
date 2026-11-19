@extends('errors.layout')
@section('code', '419')
@section('title', 'الصفحة قعدت مفتوحة كتير')
@section('message', 'الجلسة خلصت. حدّث الصفحة وجرّب تاني، ولو طلب منك تسجّل دخول سجّل تاني.')
@section('actions')
    <a href="{{ url()->previous() ?: url('/') }}" class="inline-flex h-11 items-center justify-center rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover">تحديث</a>
@endsection
