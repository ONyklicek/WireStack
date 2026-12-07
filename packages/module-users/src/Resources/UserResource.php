<?php

declare(strict_types=1);

namespace NyonCode\WireModuleUsers\Resources;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use NyonCode\WireCore\Core\Resources\Concerns\DescribesRecords;
use NyonCode\WireCore\Core\Resources\Contracts\DescribesResource;
use NyonCode\WireCore\Core\Resources\Contracts\ProvidesNavigation;
use NyonCode\WireCore\Core\Resources\Navigation\NavigationItem;
use NyonCode\WireCore\Foundation\Colors\Color;
use NyonCode\WireCore\Foundation\Routing\Contracts\ProvidesPages;
use NyonCode\WireCore\Foundation\Schema\Section;
use NyonCode\WireCore\Infolists\Components\ImageEntry;
use NyonCode\WireCore\Infolists\Components\ListEntry;
use NyonCode\WireCore\Infolists\Components\TextEntry;
use NyonCode\WireCore\Infolists\Contracts\ProvidesResourceInfolist;
use NyonCode\WireCore\Infolists\Infolist;
use NyonCode\WireForms\Components\FileUpload;
use NyonCode\WireForms\Components\Select;
use NyonCode\WireForms\Components\TextInput;
use NyonCode\WireForms\Contracts\ProvidesResourceForm;
use NyonCode\WireForms\Forms\Form;
use NyonCode\WireModuleUsers\Pages\CreateUser;
use NyonCode\WireModuleUsers\Pages\EditProfile;
use NyonCode\WireModuleUsers\Pages\EditUser;
use NyonCode\WireModuleUsers\Pages\ListUsers;
use NyonCode\WireModuleUsers\Pages\ViewUser;
use NyonCode\WireModuleUsers\Support\AccountGuard;
use NyonCode\WireModuleUsers\Support\Avatars;
use NyonCode\WireModuleUsers\Support\Permissions;
use NyonCode\WireModuleUsers\Support\Roles;
use NyonCode\WireModuleUsers\Support\Teams;
use NyonCode\WirePanels\Resources\Contracts\ProvidesResourceTable;
use NyonCode\WireTable\Columns\ImageColumn;
use NyonCode\WireTable\Columns\TagsColumn;
use NyonCode\WireTable\Columns\TextColumn;
use NyonCode\WireTable\Table;

/**
 * The people who can sign in, as a resource.
 *
 * Over the **application's** user model rather than one of the module's: a
 * package that brought its own users table would be unusable in every
 * application that already has one, which is all of them. The model and the
 * three column names it touches are configuration, because `users` is the one
 * table every application has changed.
 *
 * Roles appear only where they exist (see {@see Roles}), and nothing here does
 * authorization: that is `Gate::allows()` through the resource's own policy, the
 * same as every other resource in this framework.
 */
class UserResource implements DescribesResource, ProvidesNavigation, ProvidesPages, ProvidesResourceForm, ProvidesResourceInfolist, ProvidesResourceTable
{
    use DescribesRecords;

    public static function key(): string
    {
        return 'users';
    }

    public static function modelClass(): ?string
    {
        $model = config('wire-module-users.model');

        return is_string($model) && $model !== '' ? $model : null;
    }

    public static function label(): string
    {
        return __('wire-module-users::messages.user');
    }

    public static function pluralLabel(): string
    {
        return __('wire-module-users::messages.users');
    }

    /**
     * The screens, each behind the ability it needs.
     *
     * Administrative by default rather than open — this form sets other people's
     * passwords and assigns their roles, so `auth` alone is not a guard, it is
     * an audience. `wire-module-users.permissions` names each ability and null
     * on any of them opens that screen again.
     *
     * `profile` is the exception and stays bare: it is the signed-in person's
     * own account, resolved from `Auth::user()` rather than from the URL, so an
     * administrative ability in front of it would lock everybody out of their
     * own password and two-factor settings.
     */
    public static function pages(): array
    {
        return [
            'index' => Permissions::page(ListUsers::class, 'users', 'viewAny'),
            'create' => Permissions::page(CreateUser::class, 'users', 'create'),
            // Before `view`, and the order is load-bearing: an unknown page key
            // routes at `{prefix}/{name}`, so `users/profile` and the
            // `users/{record}` this sits above are the same URL shape. Declared
            // after it, "profile" would be looked up as a user's key and 404.
            'profile' => EditProfile::class,
            'view' => Permissions::page(ViewUser::class, 'users', 'view'),
            'edit' => Permissions::page(EditUser::class, 'users', 'update'),
        ];
    }

    public static function navigation(): NavigationItem
    {
        return NavigationItem::make(fn (): string => __('wire-module-users::messages.users'))
            ->group((string) config('wire-module-users.navigation.group', 'access'))
            ->icon((string) config('wire-module-users.navigation.icon', 'outline:users'));
    }

    public function table(Table $table): Table
    {
        $columns = [];

        if (Avatars::enabled()) {
            // A list of people reads as a list of people. Circular and unlabelled
            // because the name is the next column along and a header over a
            // 32px picture is noise.
            $columns[] = ImageColumn::make(Avatars::column())
                ->label('')
                ->circular()
                ->size('sm')
                ->disk(Avatars::disk());
        }

        $columns[] = TextColumn::make(self::field('name'))->label(__('wire-module-users::messages.name'))->searchable()->sortable();
        $columns[] = TextColumn::make(self::field('email'))->label(__('wire-module-users::messages.email'))->searchable()->sortable();

        if (Roles::enabled()) {
            // Read through the relation the permission package defines, so a
            // renamed roles table or a swapped model is still followed. Chips
            // rather than a comma-joined string, because a role name is a label
            // and three of them run together into one word otherwise.
            $columns[] = TagsColumn::make('roles')
                ->label(__('wire-module-users::messages.roles'))
                ->state(static fn (Model $record): array => self::relatedNames($record, 'roles'))
                ->color(Color::Info)
                ->limitList(3)
                ->wrap();
        }

        return $table->columns($columns)
            ->defaultSort(self::field('name'))
            // With teams, the members of the current team — unless the person
            // looking works across every team. On the query rather than a filter,
            // because a filter is a suggestion the browser can take away, and the
            // table resolves a row's record for its actions through this same
            // query, so a forged key from another team finds nothing to act on.
            ->modifyQueryUsing(static fn (Builder $query): Builder => Teams::scopeMembers($query)->with(self::listRelations($query->getModel())));
    }

    /**
     * What the list reads of every row, loaded with the page rather than once
     * a row: the roles its column shows, and the teams its actions ask about.
     *
     * @return list<string>
     */
    protected static function listRelations(Model $model): array
    {
        return array_values(array_filter(
            [Roles::enabled() ? 'roles' : null, Teams::enabled() ? Teams::relation() : null],
            static fn (?string $relation): bool => $relation !== null && method_exists($model, $relation),
        ));
    }

    /**
     * The three questions a user record answers, one section each: who they are,
     * how they sign in, and what they may reach.
     *
     * Grouped rather than listed because the middle one is the dangerous one — a
     * password field sitting between an e-mail and a role picker reads as one
     * more detail, and it is not.
     */
    public function form(Form $form): Form
    {
        $password = self::field('password');

        $profile = [];

        if (Avatars::enabled()) {
            // `avatar()` is the shipped mode, not a bag of options assembled
            // here: single image, round crop UI, 1:1 locked. Where it goes and
            // what disk it lands on is the application's, through config.
            // Full width above the name and e-mail: a round 96px crop control
            // in a half-column is a crop control nobody can aim.
            $profile[] = FileUpload::make(Avatars::column())
                ->label(__('wire-module-users::messages.avatar'))
                ->avatar()
                ->disk(Avatars::disk())
                ->directory(Avatars::directory())
                ->maxSize(2048)
                ->columnSpanFull()
                ->helperText(__('wire-module-users::messages.avatar_hint'));
        }

        // A team's manager corrects a name and does not change what an account
        // signs in with (AccountGuard) — the account may belong to other teams.
        // Disabled here so the screen says so; stripped from the save below so a
        // request that enables the field anyway changes nothing.
        $record = $form->getModel();
        $locked = $record instanceof Model && ! AccountGuard::mayChangeCredentials($record);

        $profile[] = TextInput::make(self::field('name'))->label(__('wire-module-users::messages.name'))->required();
        $creating = ! ($record instanceof Model && $record->exists);

        $profile[] = TextInput::make(self::field('email'))
            ->label(__('wire-module-users::messages.email'))
            ->email()
            ->required()
            // Checked here rather than left to the column's unique index, which
            // answered an address already in use with a database exception and
            // a 500. The table is named because a create form has no record to
            // read it off, and the record being edited is left out of the check.
            ->unique(table: self::usersTable($record), column: self::field('email'))
            ->disabled($locked)
            ->helperText($locked ? __('wire-module-users::messages.credentials_locked_hint') : null);

        $schema = [
            // `make()` takes a key and `label()` the heading: passing the
            // translated string as the name sends it through `Str::headline()`,
            // which title-cases it — wrong in every language that is not
            // English.
            Section::make('profile')
                ->label(__('wire-module-users::messages.profile_information'))
                ->icon('outline:user-circle')
                ->columns(['default' => 1, 'sm' => 2])
                ->schema($profile),

            Section::make('security')
                ->label(__('wire-module-users::messages.security'))
                ->icon('outline:lock-closed')
                ->description(__('wire-module-users::messages.password_hint'))
                ->schema([
                    TextInput::make($password)
                        ->label(__('wire-module-users::messages.password'))
                        ->password()
                        ->revealable()
                        ->autocomplete('new-password')
                        // A new account has no password to keep, and a row
                        // without one failed at the column's NOT NULL. Left
                        // empty on an edit it keeps the current one (below);
                        // typed, it meets the policy the profile screen holds a
                        // new password to.
                        ->required($creating && ! $locked)
                        ->rules(['nullable', Password::defaults()])
                        ->disabled($locked),
                ]),
        ];

        if (Roles::enabled()) {
            $schema[] = Section::make('access')
                ->label(__('wire-module-users::messages.access'))
                ->icon('outline:shield-check')
                ->schema([
                    Select::make('roles')
                        ->label(__('wire-module-users::messages.roles'))
                        ->hiddenLabel()
                        ->multiple()
                        ->options(Roles::options()),
                ]);
        }

        return $form
            ->schema($schema)
            // Two things the form must never do: write an empty password over a
            // real one, and store what was typed. Both happen here rather than
            // in a page, so every host that composes this form is covered —
            // including one an application writes itself.
            ->mutateDataBeforeSave(static function (array $data) use ($password, $locked): array {
                unset($data['roles']);

                if ($locked) {
                    unset($data[self::field('email')], $data[$password]);

                    return $data;
                }

                if (($data[$password] ?? '') === '' || ! isset($data[$password])) {
                    unset($data[$password]);

                    return $data;
                }

                $data[$password] = Hash::make((string) $data[$password]);

                return $data;
            });
    }

    /**
     * One user, grouped the way the form groups them, so the read-only page and
     * the editable one are the same screen with the controls taken out.
     *
     * The picture leads because it is what a person is recognised by; roles are
     * chips rather than a joined string for the reason the list column gives.
     */
    public function infolist(Infolist $infolist): Infolist
    {
        $profile = [];

        if (Avatars::enabled()) {
            $profile[] = ImageEntry::make(Avatars::column())
                ->label(__('wire-module-users::messages.avatar'))
                ->hiddenLabel()
                ->circular()
                ->imageSize(80)
                ->disk(Avatars::disk())
                ->columnSpanFull();
        }

        $profile[] = TextEntry::make(self::field('name'))
            ->label(__('wire-module-users::messages.name'))
            ->icon('outline:identification')
            ->weight('semibold');

        $profile[] = TextEntry::make(self::field('email'))
            ->label(__('wire-module-users::messages.email'))
            ->icon('outline:envelope')
            ->copyable();

        $profile[] = TextEntry::make('created_at')
            ->label(__('wire-module-users::messages.created'))
            ->icon('outline:calendar-days')
            ->dateTime()
            ->placeholder('—');

        $schema = [
            Section::make('profile')
                ->label(__('wire-module-users::messages.profile_information'))
                ->icon('outline:user-circle')
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 3])
                ->schema($profile),
        ];

        if (Roles::enabled()) {
            $schema[] = Section::make('access')
                ->label(__('wire-module-users::messages.access'))
                ->icon('outline:shield-check')
                ->schema([
                    ListEntry::make('roles')
                        ->label(__('wire-module-users::messages.roles'))
                        ->hiddenLabel()
                        ->state(static fn (Model $record): array => self::relatedNames($record, 'roles'))
                        ->badge()
                        ->color(Color::Info)
                        ->placeholder(__('wire-module-users::messages.no_roles')),
                ]);
        }

        return $infolist->schema($schema);
    }

    /**
     * The `name` column of everything hanging off a relation.
     *
     * Guarded rather than assumed: an application may point the module at a user
     * model that never took the permission package's trait, and a screen that
     * fatals on `$record->roles` is worse than one that shows none.
     *
     * @return array<int, string>
     */
    protected static function relatedNames(Model $record, string $relation): array
    {
        if (! method_exists($record, $relation)) {
            return [];
        }

        return $record->{$relation}
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->values()
            ->all();
    }

    /**
     * The users table, off the record being edited or the model this application names.
     */
    private static function usersTable(mixed $record): ?string
    {
        if ($record instanceof Model) {
            return $record->getTable();
        }

        $model = self::modelClass();

        return $model !== null && is_subclass_of($model, Model::class) ? (new $model)->getTable() : null;
    }

    /** The column an application uses for one of the three fields this touches. */
    public static function field(string $name): string
    {
        $configured = config("wire-module-users.fields.{$name}");

        return is_string($configured) && $configured !== '' ? $configured : $name;
    }
}
