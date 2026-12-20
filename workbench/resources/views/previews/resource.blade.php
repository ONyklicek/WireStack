@extends('layouts.preview', [
    'title' => $title,
    'subtitle' => $subtitle,
    'captureOnly' => true,
])

@section('content')
    {{-- The root the docs capture flattens to its own surface, in both schemes. --}}
    <div data-preview-root>
        @livewire($component, $params, key($component))
    </div>
@endsection
