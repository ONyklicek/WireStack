<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use NyonCode\PermissionExtended\Traits\HasRoles;
use NyonCode\WireCore\Foundation\Contracts\HasAvatar;
use NyonCode\WireModuleUsers\Concerns\InteractsWithAvatar;
use NyonCode\WirePanels\Concerns\InteractsWithTenants;
use NyonCode\WirePanels\Contracts\HasTenants;
use Workbench\Database\Factories\UserFactory;

// `MustVerifyEmail` because Fortify's verification feature is on in this
// workbench (see WorkbenchServiceProvider): without it there is no address to
// confirm, and both the link screen and the code screen send the visitor home —
// which is the shape an application that turned the feature on and forgot this
// interface is in.
class User extends Authenticatable implements HasAvatar, HasTenants, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    // `HasRoles` is this stack's, from nyoncode/laravel-permission-extended, and
    // not the Spatie trait it extends: the module's role screens look for exactly
    // this one, so a model on bare Spatie is deliberately not detected.
    use HasFactory, HasRoles, InteractsWithAvatar, InteractsWithTenants, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    /**
     * Written as a property rather than as `#[Fillable]`.
     *
     * The attribute is Laravel 13's. These packages support 12 as well, and
     * there it is not read at all — the model is then *totally guarded*, so
     * `new User(['name' => 'Ada'])` throws MassAssignmentException rather than
     * quietly dropping the value. Every Laravel 12 job in the matrix went red on
     * it and every 13 job stayed green, which is also why nothing local saw it:
     * only 13 is installed here. `#[Hidden]` was the same story.
     *
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'password', 'role', 'bio', 'is_active', 'avatar_path'];

    /**
     * The relation `wire-module-users.teams.relation` names.
     *
     * The switcher in the top bar lists what this returns, and
     * `Teams::switchTo()` checks membership against it again before storing
     * anything — a select is markup, and markup is whatever reached the browser.
     *
     * @return BelongsToMany<Team, $this>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * A phone number for each seeded user, for the PhoneColumn screenshot.
     *
     * The users table has no phone column, and the column the docs show reads
     * the attribute the way it would read a real one — four countries, so the
     * shot shows the grouping following the prefix.
     */
    protected function phone(): Attribute
    {
        return Attribute::get(fn (): ?string => [
            'amelia@example.com' => '+420123456789',
            'mason@example.com' => '+12125551234',
            'sofia@example.com' => '+447911123456',
            'ethan@example.com' => '+4915123456789',
        ][$this->email] ?? null);
    }
}
