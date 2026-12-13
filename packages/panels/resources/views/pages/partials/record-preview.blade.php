{{-- A record page's preview section — InteractsWithRecordPreview. Absent when
     the page names no preview URL.

     Variables: $recordPreview — a Foundation\View\RecordPreview, or null. --}}
@if ($recordPreview !== null)
    <section data-testid="panels-record-preview" @wireEl('panels-record-preview') aria-label="{{ $recordPreview->title }}">
        {{ $recordPreview }}
    </section>
@endif
