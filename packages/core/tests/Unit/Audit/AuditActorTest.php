<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use NyonCode\WireCore\Audit\AuditActor;
use NyonCode\WireCore\Audit\AuditEntry;

/*
 * Who made an entry. The trail slide-over and the audit module's log share it,
 * so they cannot disagree — and the trail no longer touches the user relation
 * where the configured user model is not a class (the default
 * `App\Models\User` in a package install), which fatalled.
 */

class AaUser extends Model
{
    protected $guarded = [];
}

/** An entry whose `user` relation is already loaded, so no table is needed. */
function aaEntry(?string $userId, ?Model $user = null): AuditEntry
{
    $entry = new AuditEntry(['user_id' => $userId]);
    $entry->setRelation('user', $user);

    return $entry;
}

it('knows no user model that is not a model class', function () {
    config()->set('wire-core.audit.user_model', 'App\\Models\\Nobody');

    expect(AuditActor::userModel())->toBeNull()
        ->and(AuditActor::available())->toBeFalse();

    config()->set('wire-core.audit.user_model', AaUser::class);

    expect(AuditActor::userModel())->toBe(AaUser::class)
        ->and(AuditActor::available())->toBeTrue();
});

it('names the system for an entry nobody was signed in for', function () {
    expect(AuditActor::isSystem(aaEntry(null)))->toBeTrue()
        ->and(AuditActor::isSystem(aaEntry('')))->toBeTrue()
        ->and(AuditActor::label(aaEntry(null)))->toBe(__('wire-core::audit.system'));
});

it('names the user by the first attribute they have', function () {
    config()->set('wire-core.audit.user_model', AaUser::class);

    expect(AuditActor::label(aaEntry('3', new AaUser(['name' => 'Amelia']))))->toBe('Amelia')
        ->and(AuditActor::label(aaEntry('4', new AaUser(['email' => 'a@example.com']))))->toBe('a@example.com')
        ->and(AuditActor::label(aaEntry('5', new AaUser(['first' => 'Ada'])), ['first']))->toBe('Ada')
        ->and(AuditActor::nameOf((new AaUser)->forceFill(['id' => 8])))->toBe('#8');
});

it('keeps the key of an actor who is gone', function () {
    config()->set('wire-core.audit.user_model', AaUser::class);

    expect(AuditActor::label(aaEntry('99')))->toBe(__('wire-core::audit.unknown_user').' #99');
});

it('never touches the relation without a user model', function () {
    config()->set('wire-core.audit.user_model', 'App\\Models\\Nobody');

    // No relation loaded: reading `user` here would build a belongsTo over a
    // class that does not exist.
    $entry = new AuditEntry(['user_id' => '3']);

    expect(AuditActor::label($entry))->toBe(__('wire-core::audit.unknown_user').' #3');
});
