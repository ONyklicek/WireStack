<?php

declare(strict_types=1);

return [
    'breadcrumbs' => 'Breadcrumb',

    // The touch list a select becomes on a phone (->touchOnMobile()).
    'select_done' => 'Done',
    'select_clear_all' => 'Clear all',
    'select_selected' => ':count selected',
    // Shared inline-edit messages (editable panel entries).
    'error' => 'Something went wrong.',
    'save_failed' => 'Could not save. Please try again.',
    'save_error' => 'Could not save: :error',
    'validation_failed' => 'The value is invalid.',
    'record_conflict' => 'This record was changed elsewhere. The latest value is shown.',
    'record_not_found' => 'Record not found.',
    'entry_not_editable' => 'This field cannot be edited.',
    'no_permission' => 'You are not allowed to edit this field.',
    'no_permission_edit' => 'You are not allowed to edit this record.',

    // The copy-to-clipboard affordance ({@see Foundation\View\CopyButton}).
    'copy' => 'Copy',
    'copied' => 'Copied!',

    // The notification bell ({@see Notifications\NotificationBell}).
    'notifications' => 'Notifications',
    'no_notifications' => 'Nothing here yet.',
    'mark_read' => 'Mark as read',
    'mark_all_read' => 'Mark all read',
    'notifications_all' => 'All',
    'notifications_unread' => 'Unread',
    'no_unread_notifications' => 'Nothing unread.',
    'view_all_notifications' => 'View all',
    'mark_unread' => 'Mark as unread',
    'delete_notification' => 'Delete',
    'clear_read' => 'Clear read',
    'notifications_today' => 'Today',
    'notifications_yesterday' => 'Yesterday',
    'notifications_earlier' => 'Earlier',
    'notifications_all_read' => 'Everything is read',

    // Queued actions ({@see Actions\Concerns\Queueable}).
    'action_queued' => ':action is running in the background.',
    'action_queued_done' => ':action finished.',
    'action_failed' => ':action failed. Nothing more was done; the error has been reported.',
    'action_failed_queued' => ':action failed on the worker; nothing more was done. The error has been reported.',
    'action_queued_refused' => ':action was not run: by the time it reached the worker it was no longer allowed for :count record(s).',

    // The three states of Foundation\Enums\Theme. `System` is a choice too —
    // it is what a laptop that dims itself in the evening needs somebody to be
    // able to go back to.
    'theme_light' => 'Light',
    'theme_system' => 'System',
    'theme_dark' => 'Dark',

    'shape_rounded' => 'Rounded',
    'shape_sharp' => 'Sharp',
    'density' => 'Density',
    'density_normal' => 'Normal',
    'density_compact' => 'Compact',

    // What a file is, as a family rather than as a format
    // ({@see Foundation\Enums\FileKind}). Shown where a file has no preview to
    // show and its name has no extension to print instead.
    'file_kinds' => [
        'image' => 'Image',
        'video' => 'Video',
        'audio' => 'Audio',
        'document' => 'Document',
        'spreadsheet' => 'Spreadsheet',
        'presentation' => 'Presentation',
        'archive' => 'Archive',
        'code' => 'Code',
        'other' => 'File',
    ],

    // The dashboard grid ({@see Widgets\Widget}). `widget_loading` is announced
    // to a screen reader while a deferred widget is being fetched; the empty
    // state is what a list widget shows when its query came back with nothing.
    'widget_loading' => 'Loading…',
    'widget_filter' => 'Filter',
    'widget_empty' => 'Nothing to show.',
    'widget_reorder' => 'Drag to reorder',
    'widget_tray' => 'Available widgets',
    'widget_tray_empty' => 'Everything is on the dashboard.',
    'widget_add' => 'Add to dashboard',
    'widget_remove' => 'Remove from dashboard',
    'widget_wider' => 'Wider',
    'widget_narrower' => 'Narrower',
    'widget_taller' => 'Taller',
    'widget_shorter' => 'Shorter',
    'widget_customise' => 'Customise',
    'widget_save_layout' => 'Save layout',
    'widget_cancel_layout' => 'Cancel',
    'widget_reset_layout' => 'Reset to default',
    'widget_saved_layouts' => 'Saved layouts',
    'widget_saved_layout_current' => 'Current layout',
    'widget_save_layout_as' => 'Save as…',
    'widget_save_layout_prompt' => 'Name this layout',
    'widget_delete_layout' => 'Delete this saved layout',
    'widget_size' => 'Size',
    'widget_done_layout' => 'Done',
    'widget_limit_reached' => 'The dashboard holds at most :max widgets. Remove one to add another.',
    'widget_filters_reset' => 'Clear filters',
    'widget_ignores_filters' => 'Not filtered',

    // The guided walkthrough (Tours/).
    'tour_next' => 'Next',
    'tour_back' => 'Back',
    'tour_finish' => 'Done',
    'tour_skip' => 'Skip',
    'tour_progress' => 'Step :current of :total',
    'tour_region' => 'Product tour',
    'tour_start' => 'Start the tour',
    'tour_later' => 'Maybe later',
    'tour_replay' => 'Replay the tour',
    'unsaved_edits' => 'Some changes have not been saved yet. Leave anyway?',

    // Named date ranges (Foundation\Enums\DatePreset).
    'date_preset_today' => 'Today',
    'date_preset_yesterday' => 'Yesterday',
    'date_preset_last_7_days' => 'Last 7 days',
    'date_preset_last_30_days' => 'Last 30 days',
    'date_preset_this_week' => 'This week',
    'date_preset_last_week' => 'Last week',
    'date_preset_this_month' => 'This month',
    'date_preset_last_month' => 'Last month',
    'date_preset_this_quarter' => 'This quarter',
    'date_preset_this_year' => 'This year',
    'date_preset_last_year' => 'Last year',

    // Foundation\View\RecordPreview and its device switcher (Foundation\Enums\PreviewDevice).
    'preview_title' => 'Record preview',
    'preview_devices' => 'Preview width',
    'preview_device_desktop' => 'Desktop',
    'preview_device_tablet' => 'Tablet',
    'preview_device_mobile' => 'Mobile',
    'preview_reload' => 'Reload preview',
    'preview_open' => 'Open preview in a new tab',
];
