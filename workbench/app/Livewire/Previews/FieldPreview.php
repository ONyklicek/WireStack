<?php

declare(strict_types=1);

namespace Workbench\App\Livewire\Previews;

use Livewire\Component;
use NyonCode\WireCore\Actions\Action;
use NyonCode\WireCore\Foundation\Components\LayoutComponent;
use NyonCode\WireCore\Foundation\Html\AttributeRule;
use NyonCode\WireForms\Components\Button;
use NyonCode\WireForms\Components\Checkbox;
use NyonCode\WireForms\Components\CheckboxList;
use NyonCode\WireForms\Components\CodeEditor;
use NyonCode\WireForms\Components\ColorPicker;
use NyonCode\WireForms\Components\DateRangePicker;
use NyonCode\WireForms\Components\DateTimePicker;
use NyonCode\WireForms\Components\Display\Alert;
use NyonCode\WireForms\Components\Display\Html;
use NyonCode\WireForms\Components\Display\Placeholder;
use NyonCode\WireForms\Components\Field;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\KeyValue;
use NyonCode\WireForms\Components\MarkdownEditor;
use NyonCode\WireForms\Components\Mention;
use NyonCode\WireForms\Components\Mention\Source;
use NyonCode\WireForms\Components\MoneyInput;
use NyonCode\WireForms\Components\MorphToSelect;
use NyonCode\WireForms\Components\MorphToSelect\Type as MorphType;
use NyonCode\WireForms\Components\OtpInput;
use NyonCode\WireForms\Components\PhoneInput;
use NyonCode\WireForms\Components\Radio;
use NyonCode\WireForms\Components\Rating;
use NyonCode\WireForms\Components\RichEditor;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\SignaturePad;
use NyonCode\WireForms\Components\Slider;
use NyonCode\WireForms\Components\Tags;
use NyonCode\WireForms\Components\Textarea;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Components\TimePicker;
use NyonCode\WireForms\Components\TiptapEditor;
use NyonCode\WireForms\Components\Toggle;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireForms\Forms\WithForms;
use NyonCode\WireForms\Support\TiptapSchema;
use Workbench\App\Models\Document;
use Workbench\App\Models\Invoice;
use Workbench\App\Models\Task;
use Workbench\App\Models\User;

class FieldPreview extends Component
{
    use WithForms;

    public string $field = 'text-input';

    public array $data = [];

    public function mount(string $variant = 'text-input'): void
    {
        $this->field = $variant;
        $this->data = [
            'name' => 'Amelia Stone',
            'title' => 'Quarterly report 2026',
            'snippet' => "public function handle(): void\n{\n    // Tab indents here.\n}",
            'subject_type' => null,
            'subject_id' => null,
            'bio' => 'Owns product configuration, release notes, and customer rollouts across the workspace.',
            'role' => 'admin',
            'agree' => true,
            'permissions' => ['view', 'edit'],
            'skills_choice' => ['php'],
            'grants' => ['invoices.view'],
            'plan' => 'pro',
            'alignment' => 'center',
            'range' => 'week',
            'priority' => 'high',
            'size_sm' => 'b',
            'size_md' => 'b',
            'size_lg' => 'b',
            'notifications' => true,
            'brand_color' => '#f59e0b',
            'volume' => 65,
            'skills' => ['PHP', 'Laravel', 'Livewire'],
            'score' => 4,
            'code' => '283041',
            // KeyValue's state is a list of rows, not a map — the field edits
            // pairs and saves them in that shape.
            'metadata' => [
                ['key' => 'plan', 'value' => 'pro'],
                ['key' => 'seats', 'value' => '12'],
                ['key' => 'region', 'value' => 'eu-central'],
            ],
            'price' => '1 234,50',
            'phone' => '+420 123 456 789',
            // Left empty: the pad has to come up blank, so a driver can prove a
            // stroke is what fills it.
            'signature' => null,
            'valid_from' => '2026-06-01',
            'valid_to' => '2026-06-30',
            'shift_from' => null,
            'period_from' => null,
            'period_to' => null,
            'shift_to' => null,
            'event_at' => '2026-06-15 14:30',
            // Left empty on purpose: the bounds preview has to show where an
            // unset picker opens. The key still has to exist — entangle() is a
            // no-op on a state path Livewire has never seen.
            'slot_at' => null,
            // Same rule as slot_at: the key has to exist for entangle() to bind.
            // Left empty so the clock starts where an unset time picker opens.
            'opens_at' => null,
            'urgency' => null,
            'starts_at' => null,
            'closes_at' => null,
            'shift_at' => null,
            'touch_city' => null,
            'touch_tags' => [],
            'due_on' => null,
        ];

        // State a variant needs that the shared seed would contradict.
        $this->data = array_replace($this->data, self::VARIANT_STATE[$variant] ?? []);
    }

    /** @var array<string, array<string, mixed>> */
    private const VARIANT_STATE = [
        'radio-inline' => ['size' => 'm'],
        'radio-boolean' => ['newsletter' => true],
        'toggle-colours' => ['notifications_enabled' => true],
        'slider-color' => ['volume' => 65, 'health' => 80],
        'slider-no-value' => ['threshold' => 40],
        'rating-half' => ['rating' => 3.5],
        'rating-scale' => ['priority' => 2],
        'rating-colour' => ['satisfaction' => 4],
        'otp-masked' => ['pin' => '2846'],
        'markdown-live' => ['article' => "## Release 2.11\n\nThe table remembers **column widths** per user.\n\n- Faster exports\n- Undo for bulk delete"],
        'code-no-lines' => ['query' => "select id, number, total\nfrom invoices\nwhere status = 'overdue'\norder by issued_at desc;"],
        'select-multiple' => ['tags' => ['laravel', 'livewire']],
        'tiptap-toolbar' => ['content' => '<h2>Onboarding</h2><p>Every new member gets <strong>edit</strong> access for the first week.</p>'],
        'tiptap-no-toolbar' => ['content' => '<p>Thanks for the quick turnaround on the March invoices.</p>'],
        'tiptap-extensions' => ['notes' => '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"See "},{"type":"nexusLink","attrs":{"documentId":"01hzy3k4m5n6p7q8r9s0t1v2w3"},"content":[{"type":"text","text":"the price list"}]},{"type":"text","text":" first."}]}]}'],
        'tiptap-extensions-missing' => ['notes' => '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"See "},{"type":"nexusLink","attrs":{"documentId":"01hzy3k4m5n6p7q8r9s0t1v2w3"},"content":[{"type":"text","text":"the price list"}]},{"type":"text","text":" first."}]}]}'],
        'tiptap-extensions-undeclared' => ['notes' => '{"type":"doc","content":[{"type":"paragraph","content":[{"type":"text","text":"See "},{"type":"nexusLink","attrs":{"documentId":"01hzy3k4m5n6p7q8r9s0t1v2w3"},"content":[{"type":"text","text":"the price list"}]},{"type":"text","text":" first."}]}]}'],
    ];

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema($this->schemaFor($this->field));
    }

    public function render()
    {
        return view('livewire.previews.field-preview');
    }

    /**
     * Schema for a preview key. Most previews render a single field; a few compose
     * several fields to showcase one axis (e.g. the size scale).
     *
     * @return array<int, Field|LayoutComponent>
     */
    protected function schemaFor(string $field): array
    {
        // Not a Field: a range is a layout composing two DateTimePickers over
        // two columns, so it is returned before the single-field match below.
        if ($field === 'date-range-picker') {
            return [
                DateRangePicker::make('validity')
                    ->label('Validity')
                    ->from('valid_from')
                    ->until('valid_to')
                    ->presets(),
            ];
        }

        // The bounds the owner keeps on a period: the days it may fall on (Q4
        // 2026) and, with a clock, the hours of each day (06:00–18:00).
        if ($field === 'date-range-picker-hours') {
            return [
                DateRangePicker::make('shift')
                    ->label('Shift')
                    ->from('shift_from')
                    ->until('shift_to')
                    ->withTime()
                    ->minDate('2026-10-01')
                    ->maxDate('2026-12-31')
                    ->minTime('06:00')
                    ->maxTime('18:00')
                    ->configurePickers(fn (DateTimePicker $picker) => $picker->minutesStep(15))
                    ->presets(),
            ];
        }

        // Every picker at once, ->touchOnMobile() where it has a touch control:
        // the desktop panels from sm up, the wheel on a phone. For trying the
        // phone side by hand.
        if ($field === 'pickers-touch') {
            return [
                DateTimePicker::make('due_on')->label('Date')->asDate()
                    ->minDate('2026-10-01')->maxDate('2026-12-31')->touchOnMobile(),
                DateTimePicker::make('starts_at')->label('Date and time, 06:00–18:00')
                    ->minDate('2026-10-01')->maxDate('2026-12-31')
                    ->minTime('06:00')->maxTime('18:00')->minutesStep(15)->touchOnMobile(),
                TimePicker::make('opens_at')->label('Time, 06:00–18:00')
                    ->minTime('06:00')->maxTime('18:00')->touchOnMobile(),
                DateRangePicker::make('validity')
                    ->label('Period, Q4 2026')
                    ->from('period_from')
                    ->until('period_to')
                    ->minDate('2026-10-01')
                    ->maxDate('2026-12-31')
                    ->configurePickers(fn (DateTimePicker $picker) => $picker->touchOnMobile())
                    ->presets(),
                DateRangePicker::make('shift')
                    ->label('Shift with time, 06:00–18:00')
                    ->from('shift_from')
                    ->until('shift_to')
                    ->withTime()
                    ->minTime('06:00')
                    ->maxTime('18:00')
                    ->configurePickers(fn (DateTimePicker $picker) => $picker->minutesStep(15)->touchOnMobile()),
            ];
        }

        // ->nativeOnMobile(): the custom control from sm up, the browser's own
        // below it. Driven by verify-native-on-mobile, which also checks the
        // combobox keeps integer keys in the given order and skips a disabled one.
        if ($field === 'native-on-mobile') {
            return [
                Select::make('urgency')
                    ->label('Urgency')
                    ->options([10 => 'Urgent', 2 => 'Normal', 7 => 'Someday'])
                    ->disabledOptions([7])
                    ->nativeOnMobile(),
                DateTimePicker::make('due_on')->label('Due on')->asDate()->nativeOnMobile(),
                TimePicker::make('opens_at')->label('Opens at')->nativeOnMobile(),
                DateTimePicker::make('starts_at')->label('Starts at')->minutesStep(15)->nativeOnMobile(),
            ];
        }

        // ->touchOnMobile() on selects: the full-height touch list on a phone.
        // Driven by verify-touch-select.
        if ($field === 'touch-select') {
            $cities = ['Praha', 'Brno', 'Ostrava', 'Plzeň', 'Liberec', 'Olomouc', 'České Budějovice', 'Hradec Králové',
                'Ústí nad Labem', 'Pardubice', 'Zlín', 'Havířov', 'Kladno', 'Most', 'Opava', 'Frýdek-Místek', 'Karviná',
                'Jihlava', 'Teplice', 'Děčín', 'Karlovy Vary', 'Chomutov', 'Jablonec nad Nisou', 'Mladá Boleslav'];

            return [
                Select::make('touch_city')->label('City')->searchable()->placeholder('None')
                    // Keys descending on purpose: the list must keep this order, not sort by id.
                    ->options(array_combine(range(count($cities) + 100, 101, -1), $cities))
                    ->touchOnMobile(),
                Select::make('touch_tags')->label('Tags')->multiple()
                    ->options(['vip' => 'VIP', 'express' => 'Express', 'gift' => 'Gift', 'b2b' => 'B2B', 'fragile' => 'Fragile'])
                    ->disabledOptions(['fragile'])
                    ->touchOnMobile(),
            ];
        }

        // ->touchOnMobile(): the prototype touch wheel for times on a phone.
        // Driven by verify-time-wheel.
        if ($field === 'time-wheel') {
            return [
                TimePicker::make('opens_at')->label('Opens at')->minDate('08:00')->maxDate('18:00')->touchOnMobile(),
                DateTimePicker::make('closes_at')->label('Closes at')->asTime()->minutesStep(5)->touchOnMobile(),
                // A bound with seconds on a datetime, whose slots the wheel builds
                // itself: 06:00 would commit 06:00:00, before it.
                DateTimePicker::make('shift_at')->label('Shift from')->minTime('06:00:30')->maxTime('18:00')->minutesStep(15)->touchOnMobile(),
                DateTimePicker::make('due_on')->label('Due on')->asDate()
                    ->minDate('2026-01-10')->maxDate('2027-12-31')->disabledDates(['2026-03-01'])->touchOnMobile(),
                DateTimePicker::make('starts_at')->label('Starts at')->minutesStep(15)
                    ->minDate('2026-09-01 08:30')->maxDate('2026-12-31')->touchOnMobile(),
            ];
        }

        // Every icon whose size is the field's own, not the default 16px: a
        // toggle's on/off icon, an xs choice and a hint action.
        if ($field === 'icon-sizes') {
            return [
                Toggle::make('notifications')->label('Toggle with on/off icons')
                    ->onIcon('check')->offIcon('x-mark'),
                Radio::make('align_xs')->label('Radio · xs')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
                    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
                    ->buttons()->inline()->xs(),
                CheckboxList::make('skills_xs')->label('CheckboxList · xs')
                    ->options(['php' => 'PHP', 'js' => 'JavaScript', 'css' => 'CSS'])
                    ->icons(['php' => 'code-bracket', 'js' => 'bolt', 'css' => 'swatch'])
                    ->buttons()->inline()->xs(),
                TextInput::make('slug')->label('Text input with a hint action')
                    ->hintAction(Action::make('generate')->label('Generate')->icon('sparkles')),
            ];
        }

        if ($field === 'slider-color') {
            return [
                Slider::make('volume')
                    ->color('#f59e0b'),

                Slider::make('health')
                    ->color('rgb(16 185 129)'),
            ];
        }

        if ($field === 'radio-sizes') {
            return [
                Radio::make('size_sm')->label('Small')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
                    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
                    ->buttons()->inline()->sm(),
                Radio::make('size_md')->label('Medium')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
                    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
                    ->buttons()->inline()->md(),
                Radio::make('size_lg')->label('Large')->options(['a' => 'Left', 'b' => 'Center', 'c' => 'Right'])
                    ->icons(['a' => 'bars-3-bottom-left', 'b' => 'bars-3', 'c' => 'bars-3-bottom-right'])
                    ->buttons()->inline()->lg(),
            ];
        }

        // The multiple-choice half of the toggle-button vocabulary: same chrome
        // as the Radio variants above, several options selectable at once.
        if ($field === 'checkbox-list-choices') {
            return [
                CheckboxList::make('permissions')
                    ->label('Permissions')
                    ->helperText('Several can be active at once.')
                    ->options(['view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete'])
                    ->segmented(),
                CheckboxList::make('skills_choice')
                    ->label('Skills')
                    ->options(['php' => 'PHP', 'js' => 'JavaScript', 'css' => 'CSS'])
                    ->icons(['php' => 'code-bracket'])
                    ->colors(['php' => 'danger'])
                    ->buttons()
                    ->inline(),
            ];
        }

        // The display components: none binds to state, so each preview shows
        // one in the company it keeps — beside the inputs it explains.
        if ($field === 'alert') {
            return [
                Alert::make('alert_info')->info()->icon('outline:information-circle')
                    ->title('Changes apply to every user')
                    ->message('The new role takes effect at the next sign-in.'),
                Alert::make('alert_success')->success()->icon('outline:check-circle')
                    ->title('Domain verified')
                    ->message('Mail from this domain is now delivered.'),
                Alert::make('alert_warning')->warning()->icon('outline:exclamation-triangle')
                    ->title('This cannot be undone')
                    ->message('Deleting the project removes every task in it.')
                    ->dismissible(),
                Alert::make('alert_danger')->danger()->icon('outline:x-circle')
                    ->title('Account suspended')
                    ->message('Billing failed three times. Update the card to restore access.'),
            ];
        }

        if ($field === 'button') {
            return [
                TextInput::make('title')->label('Title'),
                Button::make('generate_slug')
                    ->label('Generate slug')
                    ->icon('outline:sparkles')
                    ->action(fn () => null),
                Button::make('verify')
                    ->label('Verify now')
                    ->icon('outline:check', 'after')
                    ->color('success')
                    ->action(fn () => null),
            ];
        }

        if ($field === 'placeholder') {
            return [
                Placeholder::make('reference')
                    ->label('Reference')
                    ->content('INV-2026-0184'),
                TextInput::make('name')->label('Customer'),
                Placeholder::make('total')
                    ->label('Total')
                    ->content('1 234,50 CZK')
                    ->helperText('Shown for reference; not submitted with the form.'),
            ];
        }

        if ($field === 'html') {
            return [
                Html::heading('Billing details'),
                Html::paragraph('We never store card numbers.'),
                TextInput::make('name')->label('Name on the invoice'),
                Html::divider(),
                Html::heading('Contact', 3),
                TextInput::make('phone')->label('Contact phone'),
            ];
        }

        return [$this->fieldFor($field)];
    }

    protected function fieldFor(string $field): Field
    {
        return match ($field) {
            'textarea' => Textarea::make('bio')
                ->label('Internal note')
                ->helperText('Free-form notes shown to teammates.')
                ->rows(4),

            // Core editor: no opt-in extensions, so only the base ESM entry + the
            // shared core chunk load (the addon chunk is never injected).
            'tiptap' => TiptapEditor::make('bio')
                ->label('Description')
                ->helperText('Saved as HTML. Tables and images are opt-in extensions.'),

            // A pre-formatted starting document. `intro` is deliberately absent
            // from $data, so nothing seeded it server-side — the editor itself
            // has to open on ->default() and push it back into Livewire.
            'tiptap-default' => TiptapEditor::make('intro')
                ->label('Meeting notes')
                ->default('<h2>Weekly sync</h2><p>Release <strong>2.11</strong> moves to Thursday.</p><ul><li>Docs review on Tuesday</li></ul>')
                ->helperText('Opens on the default document while the field is empty.'),

            // Two models under one trigger — the case a single ->model() could not
            // express, and the reason a mention stores a morph type beside its id.
            'tiptap-mentions' => TiptapEditor::make('bio')
                ->label('Comment')
                ->mentions(
                    Mention::make('@')->source(
                        Source::make(User::class)->titleAttribute('name')->label('People'),
                    ),
                    Mention::make('#')->sources([
                        Source::make(Task::class)->titleAttribute('title')->label('Tasks'),
                        Source::make(Invoice::class)->titleAttribute('number')->label('Invoices'),
                    ]),
                )
                ->helperText('Type @ for people, # for tasks and invoices.'),

            // An application node in both halves: the server schema keeps it
            // (schemaUsing), the browser learns it from the declared script.
            'tiptap-extensions' => TiptapEditor::make('notes')
                ->label('Notes')
                ->outputJson()
                ->schemaUsing(fn (TiptapSchema $schema) => $schema->allowNode('nexusLink', ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()]))
                ->extensions(['nexusLink'], scripts: url('/previews/assets/tiptap-nexus-link.js'))
                ->extensionButton('nexusLink', 'Link a document', label: 'NX')
                ->helperText('The document link is the application\'s own node.'),

            // The same field with the script left out: the editor must lock
            // rather than open on a document it would save without the link.
            // Allowed on the server, never declared for the browser: the stored
            // document names a node this editor's schema does not have.
            'tiptap-extensions-undeclared' => TiptapEditor::make('notes')
                ->label('Notes')
                ->outputJson()
                ->schemaUsing(fn (TiptapSchema $schema) => $schema->allowNode('nexusLink', ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()]))
                ->helperText('The server keeps the node; this editor was never taught it.'),

            'tiptap-extensions-missing' => TiptapEditor::make('notes')
                ->label('Notes')
                ->outputJson()
                ->schemaUsing(fn (TiptapSchema $schema) => $schema->allowNode('nexusLink', ['documentId' => AttributeRule::pattern('/^[0-9a-hjkmnp-tv-z]{26}$/i')->required()]))
                ->extensions(['nexusLink'])
                ->extensionTimeout(1500)
                ->helperText('The extension is declared and never registers.'),

            'tiptap-tables' => TiptapEditor::make('bio')
                ->label('Article')
                ->withTables()
                ->withImages()
                ->helperText('Tables and images switched on: two more buttons at the end of the toolbar.'),

            // The two older editors: both title their toolbars from the same
            // shared vocabulary as TipTap, and RichEditor's link prompt is
            // rendered into its x-data — which only a browser can vouch for.
            'rich-editor' => RichEditor::make('bio')
                ->label('Description')
                ->helperText('Saved as HTML.'),

            'markdown-editor' => MarkdownEditor::make('bio')
                ->label('Release notes')
                ->helperText('Saved as Markdown; Preview renders it.'),

            'select' => Select::make('role')
                ->label('Workspace role')
                ->helperText('Controls what this member can access.')
                ->options([
                    'admin' => 'Administrator',
                    'manager' => 'Manager',
                    'editor' => 'Editor',
                    'viewer' => 'Viewer',
                ]),

            // A list longer than half a phone: the sheet opens at the medium
            // detent and is pulled up to the large one (verify-sheet-detents).
            'select-long' => Select::make('role')
                ->label('Country')
                ->options(collect(['Austria', 'Belgium', 'Bulgaria', 'Croatia', 'Cyprus', 'Czechia', 'Denmark', 'Estonia', 'Finland', 'France', 'Germany', 'Greece', 'Hungary', 'Ireland', 'Italy', 'Latvia', 'Lithuania', 'Luxembourg', 'Malta', 'Netherlands', 'Poland', 'Portugal', 'Romania', 'Slovakia', 'Slovenia', 'Spain', 'Sweden'])->mapWithKeys(fn (string $c) => [strtolower($c) => $c])->all()),

            // The same list with a search, as a sheet (a searchable select is a
            // floating dropdown on a phone unless it asks for the sheet).
            'select-long-search' => Select::make('role')
                ->label('Country')
                ->searchable()
                ->sheetOnMobile()
                ->options(collect(['Austria', 'Belgium', 'Bulgaria', 'Croatia', 'Cyprus', 'Czechia', 'Denmark', 'Estonia', 'Finland', 'France', 'Germany', 'Greece', 'Hungary', 'Ireland', 'Italy', 'Latvia', 'Lithuania', 'Luxembourg', 'Malta', 'Netherlands', 'Poland', 'Portugal', 'Romania', 'Slovakia', 'Slovenia', 'Spain', 'Sweden'])->mapWithKeys(fn (string $c) => [strtolower($c) => $c])->all()),

            // Per-component breakpoint: sheet up to lg (1024) even when the global
            // default is sm — so it's a sheet on a tablet at ~900px.
            'select-bp-lg' => Select::make('role')
                ->label('Workspace role')
                ->helperText('Controls what this member can access.')
                ->mobileBreakpoint('lg')
                ->options([
                    'admin' => 'Administrator',
                    'manager' => 'Manager',
                    'editor' => 'Editor',
                    'viewer' => 'Viewer',
                ]),

            // A list as long as a product or customer catalogue gets: 5 000 options
            // drawn in the browser, one of them disabled. What keyboard navigation,
            // the search and a pick cost at that size is what this is for.
            'select-many' => Select::make('role')
                ->label('Product')
                ->searchable()
                ->options(collect(range(1, 5000))->mapWithKeys(fn (int $i) => [sprintf('p%04d', $i) => sprintf('Product %04d', $i)])->all())
                ->disabledOptions(['p0004']),

            // A multi-select over grouped options with a line under some of them —
            // the permission shape as a dropdown. The search reads the heading
            // and the description too: `invoices` keeps the Invoices group.
            'select-grouped' => Select::make('grants')
                ->label('Permissions')
                ->helperText('Grouped options with descriptions; search reads both.')
                ->multiple()
                ->searchable()
                ->options([
                    'Invoices' => [
                        'invoices.view' => 'View invoices',
                        'invoices.create' => 'Create invoices',
                        'invoices.delete' => 'Delete invoices',
                    ],
                    'Users' => [
                        'users.view' => 'View users',
                        'users.impersonate' => 'Impersonate',
                    ],
                ])
                ->descriptions([
                    'invoices.delete' => 'Removes the invoice and its payments.',
                    'users.impersonate' => 'Sign in as another user.',
                ])
                ->disabledOptions(['invoices.delete']),

            // Searchable selects default to the classic floating dropdown on
            // mobile (no explicit ->sheetOnMobile call needed).
            'select-floating' => Select::make('role')
                ->label('Workspace role')
                ->helperText('Controls what this member can access.')
                ->searchable()
                ->options([
                    'admin' => 'Administrator',
                    'manager' => 'Manager',
                    'editor' => 'Editor',
                    'viewer' => 'Viewer',
                ]),

            'checkbox' => Checkbox::make('agree')
                ->label('I agree to the terms of service')
                ->helperText('Required before the workspace can be created.'),

            'checkbox-list' => CheckboxList::make('permissions')
                ->label('Permissions')
                ->helperText('Pick everything this role is allowed to do.')
                ->options([
                    'view' => 'View records',
                    'create' => 'Create records',
                    'edit' => 'Edit records',
                    'delete' => 'Delete records',
                ])
                ->columns(2),

            // The permission shape: every option on the page, a search over them,
            // groups by the resource each one is about, and the chosen ones as
            // chips above the list — which is where the answer to "what does
            // this role actually have" goes once the list is long enough to
            // scroll or filtered enough to hide it.
            'checkbox-list-permissions' => CheckboxList::make('permissions')
                ->label('Permissions')
                ->helperText('Search, group by resource, and see what is granted above the list.')
                ->options([
                    'invoices' => [
                        'invoices.view' => 'invoices.view',
                        'invoices.create' => 'invoices.create',
                        'invoices.*' => 'invoices.*',
                    ],
                    'users' => [
                        'users.view' => 'users.view',
                        'users.create' => 'users.create',
                    ],
                    'Other' => ['impersonate' => 'impersonate'],
                ])
                ->descriptions([
                    'invoices.*' => 'Every invoice ability, including ones added later.',
                    'impersonate' => 'Sign in as another user.',
                ])
                ->searchable()
                ->bulkToggleable()
                ->showSelected()
                ->columns(['default' => 1, 'sm' => 2]),

            // Filament-style per-breakpoint columns: 1 on phones, 2 from md, 4 from xl.
            'checkbox-list-responsive' => CheckboxList::make('permissions')
                ->label('Permissions')
                ->helperText('What members of this role may do.')
                ->options([
                    'view' => 'View records',
                    'create' => 'Create records',
                    'edit' => 'Edit records',
                    'delete' => 'Delete records',
                    'export' => 'Export records',
                    'import' => 'Import records',
                    'share' => 'Share records',
                    'archive' => 'Archive records',
                ])
                ->columns(['default' => 1, 'md' => 2, 'xl' => 4]),

            'radio' => Radio::make('plan')
                ->label('Billing plan')
                ->helperText('Switch plans at any time.')
                ->options([
                    'free' => 'Free',
                    'pro' => 'Pro',
                    'team' => 'Team',
                ])
                ->descriptions([
                    'free' => 'For personal projects and quick trials.',
                    'pro' => 'For growing teams that need more room.',
                    'team' => 'Advanced controls, SSO, and audit logs.',
                ])
                ->icons([
                    'free' => 'gift',
                    'pro' => 'star',
                    'team' => 'user-group',
                ])
                ->cards(),

            // Options the user can see and may not pick: greyed out, skipped by
            // the bulk toggles, and refused on the server.
            'radio-disabled' => Radio::make('plan')
                ->label('Billing plan')
                ->helperText('Team is not available on this workspace.')
                ->options([
                    'free' => 'Free',
                    'pro' => 'Pro',
                    'team' => 'Team',
                ])
                ->descriptions([
                    'free' => 'For personal projects and quick trials.',
                    'pro' => 'For growing teams that need more room.',
                    'team' => 'Advanced controls, SSO, and audit logs.',
                ])
                ->disabledOptions(['team']),

            'checkbox-list-disabled' => CheckboxList::make('permissions')
                ->label('Permissions')
                ->helperText('Delete is reserved for administrators.')
                ->options([
                    'view' => 'View records',
                    'create' => 'Create records',
                    'edit' => 'Edit records',
                    'delete' => 'Delete records',
                ])
                ->disabledOptions(['delete'])
                ->bulkToggleable()
                ->columns(2),

            'radio-color' => Radio::make('priority')
                ->label('Priority')
                ->helperText('Sets the order on the support queue.')
                ->options([
                    'low' => 'Low',
                    'normal' => 'Normal',
                    'high' => 'High',
                ])
                ->icons([
                    'low' => 'arrow-down',
                    'normal' => 'minus',
                    'high' => 'arrow-up',
                ])
                ->cards()
                ->inline()
                ->color('danger'),

            'radio-segmented' => Radio::make('range')
                ->label('Date range')
                ->helperText('Pick the reporting window.')
                ->options([
                    'day' => 'Day',
                    'week' => 'Week',
                    'month' => 'Month',
                ])
                ->icons([
                    'day' => 'sun',
                    'week' => 'calendar-days',
                    'month' => 'calendar',
                ])
                ->segmented(),

            'radio-buttons' => Radio::make('alignment')
                ->label('Text alignment')
                ->helperText('Choose how the block is aligned.')
                ->options([
                    'left' => 'Left',
                    'center' => 'Center',
                    'right' => 'Right',
                ])
                ->icons([
                    'left' => 'bars-3-bottom-left',
                    'center' => 'bars-3',
                    'right' => 'bars-3-bottom-right',
                ])
                ->buttons()
                ->inline(),

            'toggle' => Toggle::make('notifications')
                ->label('Email notifications')
                ->helperText('Send a summary whenever a record changes.')
                ->onLabel('On')
                ->offLabel('Off'),

            'color-picker' => ColorPicker::make('brand_color')
                ->label('Brand color')
                ->helperText('Used across buttons, links, and highlights.')
                ->rgb()
                ->swatches(['#ef4444', '#f97316', '#f59e0b', '#22c55e', '#3b82f6', '#a855f7']),

            // The docs' shot of the same field in its default notation; the one
            // above stays rgb() for the driver that checks the conversion.
            'color-picker-swatches' => ColorPicker::make('brand_color')
                ->label('Brand color')
                ->helperText('Used across buttons, links, and highlights.')
                ->swatches(['#ef4444', '#f97316', '#f59e0b', '#22c55e', '#3b82f6', '#a855f7']),

            'slider' => Slider::make('volume')
                ->label('Master volume')
                ->helperText('Drag to adjust the level.')
                ->min(0)
                ->max(100)
                ->step(1)
                ->suffix('%')
                ->showValue(),

            'tags' => Tags::make('skills')
                ->label('Skills')
                ->helperText('Type and press Enter to add a tag.')
                ->suggestions(['PHP', 'Laravel', 'Vue', 'React', 'TypeScript']),

            'rating' => Rating::make('score')
                ->label('Satisfaction')
                ->helperText('How happy are you with the result?')
                ->max(5),

            'otp-input' => OtpInput::make('code')
                ->label('Verification code')
                ->helperText('Enter the 6-digit code we sent you.')
                ->length(6)
                ->numericOnly()
                ->separator(3),

            'code-editor' => CodeEditor::make('snippet')
                ->label('Snippet')
                ->helperText('Tab indents by four spaces instead of leaving the field.')
                ->language('php')
                ->withLineNumbers(),

            'morph-to-select' => MorphToSelect::make('subject')
                ->label('Related record')
                ->helperText('The record list follows the type.')
                ->types([
                    MorphType::make(Task::class)->titleAttribute('title')->label('Tasks'),
                    MorphType::make(Document::class)->titleAttribute('title')->label('Documents'),
                ]),

            'key-value' => KeyValue::make('metadata')
                ->label('Metadata')
                ->helperText('Arbitrary key / value pairs stored as JSON.')
                ->keyLabel('Key')
                ->valueLabel('Value'),

            'money-input' => MoneyInput::make('price')
                ->label('Unit price')
                ->helperText('Grouped as it is typed; the column keeps a number.')
                ->currency('CZK')
                ->minValue(0),

            'phone-input' => PhoneInput::make('phone')
                ->label('Phone')
                ->helperText('The prefix and the number are one value.')
                ->countries(['CZ', 'SK', 'DE'])
                ->defaultCountry('CZ'),

            'signature-pad' => SignaturePad::make('signature')
                ->label('Signature')
                ->helperText('Draw with a pointer; the canvas answers with a PNG data URI.')
                ->height(200),

            'date-time-picker' => DateTimePicker::make('event_at')
                ->label('Event start')
                ->helperText('Pick a date and time.')
                ->displayFormat('j. n. Y H:i')
                ->closeOnDateSelection()
                ->mode('datetime'),

            // Bounds a driver can assert against: fixed, far enough out that
            // "today" never falls inside them, and narrow enough on the clock
            // that the time part has to be enforced too.
            'date-time-picker-bounds' => DateTimePicker::make('slot_at')
                ->label('Appointment slot')
                ->helperText('Between 10 March 08:30 and 20 March 17:00, 2030.')
                ->minDate('2030-03-10 08:30')
                ->maxDate('2030-03-20 17:00')
                ->mode('datetime'),

            // The daily window: 06:00–18:00 on every day, not only on the
            // first and last one a minDate()/maxDate() time would bind.
            'date-time-picker-hours' => DateTimePicker::make('slot_at')
                ->label('Appointment')
                ->helperText('Any day from 1 October to 31 December 2026, between 06:00 and 18:00.')
                ->minDate('2026-10-01')
                ->maxDate('2026-12-31')
                ->minTime('06:00')
                ->maxTime('18:00')
                ->minutesStep(15)
                ->mode('datetime'),

            // The facade over ->asTime(): a clock with no calendar above it, and
            // bounds that read as times rather than days.
            'time-picker' => TimePicker::make('opens_at')
                ->label('Opening time')
                ->helperText('Between 08:00 and 17:00, in 15-minute steps.')
                ->minDate('08:00')
                ->maxDate('17:00')
                ->minutesStep(15),

            'file-upload' => FileUpload::make('photo')
                ->label('Cover image')
                ->helperText('PNG or JPG up to 5 MB.')
                ->image()
                ->imageCropAspectRatio('16:9')
                ->imageResizeTargetWidth(320)
                ->cropInteractively(),

            // The same processing WITHOUT the interactive frame: the ratio is a
            // ratio, cropped from the centre, and the file reaches the
            // wire:model input on its own. Kept as its own preview because that
            // path stopped being covered in a browser the moment the field
            // above opted into the frame.
            'file-upload-auto' => FileUpload::make('photo')
                ->label('Cover image (centre crop)')
                ->helperText('Cropped and resized without asking — no frame to place.')
                ->image()
                ->imageCropAspectRatio('16:9')
                ->imageResizeTargetWidth(320),

            // A file field that is *not* an image field: what it lists is a
            // contract, an archive, a spreadsheet. It used to draw one grey
            // document icon for all three; now each carries its own extension
            // over its family's colour (ADR 0033). The only preview of that
            // half of the change — the media library covers the other.
            'file-upload-document' => FileUpload::make('attachment')
                ->label('Attachment')
                ->helperText('A contract, an export, an archive — anything but a picture.')
                ->multiple(),

            // Variants the docs show one section each, written exactly as the
            // section's code so the shot is what the code draws.
            'radio-no-indicator' => Radio::make('plan')
                ->options(['free' => 'Free', 'pro' => 'Pro', 'team' => 'Team'])
                ->cards()
                ->hideIndicator(),

            'radio-inline' => Radio::make('size')
                ->options(['s' => 'S', 'm' => 'M', 'l' => 'L'])
                ->inline(),

            'radio-descriptions' => Radio::make('plan')
                ->options([
                    'free' => 'Free',
                    'pro' => 'Professional',
                ])
                ->descriptions([
                    'free' => 'Limited features, no support',
                    'pro' => 'All features, priority support',
                ]),

            'radio-option-colors' => Radio::make('priority')
                ->options(['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'])
                ->colors(['low' => 'gray', 'normal' => 'info', 'high' => 'danger'])
                ->cards(),

            'radio-boolean' => Radio::make('newsletter')
                ->boolean(),

            'toggle-colours' => Toggle::make('notifications_enabled')
                ->label('Notifications')
                ->onColor('success')
                ->offColor('danger')
                ->onIcon('outline:check')
                ->offIcon('outline:x-mark'),

            'slider-no-value' => Slider::make('threshold')
                ->showValue(false),

            'rating-half' => Rating::make('rating')
                ->allowHalf(),

            'rating-scale' => Rating::make('priority')
                ->max(3),

            'rating-colour' => Rating::make('satisfaction')
                ->color('success'),

            'otp-masked' => OtpInput::make('pin')
                ->length(4)
                ->masked(),

            'signature-ink' => SignaturePad::make('signature')
                ->height(240)
                ->penColor('#1d4ed8')
                ->penWidth(3),

            'signature-canvas' => SignaturePad::make('signature')
                ->backgroundColor('#fffbeb'),

            'markdown-live' => MarkdownEditor::make('article')
                ->livePreview(),

            'code-no-lines' => CodeEditor::make('query')
                ->language('sql')
                ->withLineNumbers(false),

            'file-upload-avatar' => FileUpload::make('avatar')
                ->avatar(),

            'select-multiple' => Select::make('tags')
                ->multiple()
                ->maxItems(5)
                ->minItems(1)
                ->options(['laravel' => 'Laravel', 'livewire' => 'Livewire', 'alpine' => 'Alpine.js', 'tailwind' => 'Tailwind CSS']),

            'tiptap-toolbar' => TiptapEditor::make('content')
                ->toolbarButtons([
                    'bold', 'italic', 'underline',
                    '|',
                    'h2', 'h3',
                    '|',
                    'bulletList', 'orderedList',
                    '|',
                    'link', 'undo', 'redo',
                ]),

            'tiptap-no-toolbar' => TiptapEditor::make('content')
                ->disableAllToolbarButtons(),

            default => TextInput::make('name')
                ->label('Full name')
                ->helperText('Shown on the member profile.')
                ->placeholder('e.g. Amelia Stone'),
        };
    }
}
