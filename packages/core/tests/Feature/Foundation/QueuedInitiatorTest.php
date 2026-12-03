<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use NyonCode\WireCore\Foundation\Support\QueuedInitiator;

/*
 * A worker runs job after job in one process. Whoever a job signs in must be
 * gone before the next one starts, however the job ended.
 */

class QiUser extends Authenticatable
{
    protected $table = 'qi_users';

    protected $guarded = [];

    public $timestamps = false;
}

beforeEach(function () {
    config()->set('auth.providers.users.model', QiUser::class);

    Schema::create('qi_users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
    });

    $this->ada = QiUser::create(['name' => 'Ada']);
});

afterEach(fn () => Schema::dropIfExists('qi_users'));

it('runs the work as the initiator and signs them out afterwards', function () {
    $seen = (new QueuedInitiator($this->ada->getKey(), 'web'))
        ->runAs(fn () => Auth::id(), fn () => 'unavailable');

    expect($seen)->toBe($this->ada->getKey())
        ->and(Auth::guard('web')->check())->toBeFalse()
        ->and(Auth::getDefaultDriver())->toBe('web');
});

it('signs the initiator out when the work throws', function () {
    $initiator = new QueuedInitiator($this->ada->getKey(), 'web');

    expect(fn () => $initiator->runAs(fn () => throw new RuntimeException('boom'), fn () => null))
        ->toThrow(RuntimeException::class, 'boom');

    expect(Auth::guard('web')->check())->toBeFalse();
});

it('hands over to the fallback when the initiator cannot be signed in', function () {
    $ran = false;

    $result = (new QueuedInitiator(999, 'web'))->runAs(
        function () use (&$ran) {
            $ran = true;
        },
        fn () => 'unavailable',
    );

    expect($result)->toBe('unavailable')
        ->and($ran)->toBeFalse();
});

it('runs work queued by nobody as nobody', function () {
    expect((new QueuedInitiator)->runAs(fn () => Auth::id() ?? 'nobody', fn () => 'unavailable'))
        ->toBe('nobody');
});
