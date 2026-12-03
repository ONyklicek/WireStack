{{-- Three tables over the same users on one page: two with a row context menu,
     one with the cell filter menu. Every record key appears three times, and
     every context-menu panel is teleported to <body>, where nothing but the key
     says which row it belongs to — the shape verify-two-tables.mjs drives. --}}
@extends('layouts.preview', [
    'title' => $title,
    'subtitle' => $subtitle,
    'captureOnly' => true,
])

@section('content')
    <div class="space-y-8">
        <div data-testid="twin-a">
            @livewire(\Workbench\App\Livewire\Previews\TablePreview::class, ['variant' => 'overview'], key('twin-a'))
        </div>
        <div data-testid="twin-b">
            @livewire(\Workbench\App\Livewire\Previews\TablePreview::class, ['variant' => 'record-actions'], key('twin-b'))
        </div>
        <div data-testid="twin-c">
            @livewire(\Workbench\App\Livewire\Previews\TablePreview::class, ['variant' => 'column-filters-popover'], key('twin-c'))
        </div>
    </div>
@endsection
