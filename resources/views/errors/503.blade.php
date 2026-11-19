@extends('errors.layout')
@section('code', '503')
@section('title', 'بنحدّث السيستم')
@section('message', 'السيستم هيرجع خلال دقايق. جرّب تاني بعد شوية.')
@section('actions')
    <a href="{{ url('/') }}" class="inline-flex h-11 items-center justify-center rounded-lg bg-brand px-5 text-sm font-semibold text-white hover:bg-brand-hover">جرّب تاني</a>
@endsection
