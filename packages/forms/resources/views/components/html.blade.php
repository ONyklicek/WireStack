@php /** @var \NyonCode\WireForms\Components\Display\Html $field */ @endphp

{{-- WARNING: Raw HTML output — content must be trusted. Never pass unsanitized user input. --}}
<div @wireExtraAttributes($field, 'wire-field')>
    {!! $field->getContent() !!}
</div>
