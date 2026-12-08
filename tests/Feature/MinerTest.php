<?php

use App\Models\AuditLog;
use App\Models\Miner;
use App\Models\User;
use App\Policies\MinerPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const VALID_POOL = 'stratum+tcp://pool.example.com:3333';
const NEW_POOL = 'stratum+ssl://eu.pool.example.com:4444';

// AC-1
it('redirects guests away from every miner route', function () {
    $miner = Miner::factory()->create();

    $this->get('/miners')->assertRedirect('/login');
    $this->post('/miners', [])->assertRedirect('/login');
    $this->patch("/miners/{$miner->id}/pool", ['pool_url' => NEW_POOL])->assertRedirect('/login');

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(Miner::count())->toBe(1);
});

// AC-2
it('lets a user add a miner they own, ignoring a posted user_id', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->post('/miners', [
        'name' => 'Rack A1', 'ip_address' => '192.168.1.50',
        'pool_url' => VALID_POOL, 'worker' => 'acct.rig01', 'user_id' => $other->id,
    ])->assertRedirect('/miners')->assertSessionHasNoErrors();

    $miner = Miner::sole();
    expect($miner->user_id)->toBe($user->id)
        ->and($miner->ip_address)->toBe('192.168.1.50')
        ->and($miner->worker)->toBe('acct.rig01');
});

// AC-3
it('lists only the signed in user\'s miners, escaped', function () {
    $user = User::factory()->create();
    Miner::factory()->for($user)->create(['name' => '<script>alert(1)</script>']);
    Miner::factory()->create(['name' => 'Someone elses rig']);

    $this->actingAs($user)->get('/miners')
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('Someone elses rig');
});

// AC-3
it('paginates own miners 25 per page and never shows anyone else\'s', function () {
    $user = User::factory()->create();
    Miner::factory()->for($user)->count(26)->sequence(fn ($seq) => ['name' => 'Own rig '.$seq->index])->create();
    Miner::factory()->count(3)->sequence(fn ($seq) => ['name' => 'Foreign rig '.$seq->index])->create();

    $ownOnly = fn (int $count) => fn ($miners) => $miners->count() === $count
        && $miners->total() === 26
        && $miners->every(fn ($m) => $m->user_id === $user->id);

    $this->actingAs($user)->get('/miners')
        ->assertOk()->assertViewHas('miners', $ownOnly(25))->assertDontSee('Foreign rig');
    $this->actingAs($user)->get('/miners?page=2')
        ->assertOk()->assertViewHas('miners', $ownOnly(1))->assertDontSee('Foreign rig');
});

// AC-5, AC-9
it('lets a user change the pool URL of their own miner and logs it', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL, 'worker' => 'rig01']);

    $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->patch("/miners/{$miner->id}/pool", [
            'pool_url' => NEW_POOL, 'worker' => 'hijack', 'user_id' => 999, 'name' => 'x',
        ])
        ->assertRedirect('/miners')
        ->assertSessionHasNoErrors();

    $miner->refresh();
    expect($miner->pool_url)->toBe(NEW_POOL)
        ->and($miner->worker)->toBe('rig01')
        ->and($miner->user_id)->toBe($user->id);

    $log = AuditLog::sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->miner_id)->toBe($miner->id)
        ->and($log->old_value)->toBe(VALID_POOL)
        ->and($log->new_value)->toBe(NEW_POOL)
        ->and($log->ip_address)->toBe('203.0.113.7')
        ->and($log->created_at)->not->toBeNull();
});

// AC-9
it('writes no audit row when the pool URL is unchanged', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->patch("/miners/{$miner->id}/pool", ['pool_url' => VALID_POOL])
        ->assertRedirect('/miners');

    expect(AuditLog::count())->toBe(0);
});

// AC-7 (brief proof, keep this exact name)
it('user cannot change another user\'s miner', function () {
    $owner = User::factory()->create();
    $attacker = User::factory()->create();
    $miner = Miner::factory()->for($owner)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($attacker)
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'stratum+tcp://evil.example.com:3333'])
        ->assertForbidden();

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
});

// AC-7: ownership is checked before validation, so a non-owner learns nothing from error messages
it('forbids a non-owner even when the submitted pool url is invalid', function () {
    $owner = User::factory()->create();
    $miner = Miner::factory()->for($owner)->create(['pool_url' => VALID_POOL]);

    $this->actingAs(User::factory()->create())
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'http://not-stratum'])
        ->assertForbidden();

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
});

// AC-7
it('returns 404 for a miner that does not exist', function () {
    $this->actingAs(User::factory()->create())
        ->patch('/miners/999999/pool', ['pool_url' => NEW_POOL])
        ->assertNotFound();
});

// AC-4
it('rejects invalid miner input', function (array $override, string $field) {
    $user = User::factory()->create();
    $valid = ['name' => 'Rig', 'ip_address' => '10.0.0.5', 'pool_url' => VALID_POOL, 'worker' => 'rig01'];

    $this->actingAs($user)->post('/miners', array_merge($valid, $override))
        ->assertSessionHasErrors($field);

    expect(Miner::count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'bad ip' => [['ip_address' => '999.1.1.1'], 'ip_address'],
    'hostname as ip' => [['ip_address' => 'miner.local'], 'ip_address'],
    'worker with space' => [['worker' => 'rig 01'], 'worker'],
    'http pool' => [['pool_url' => 'http://pool.example.com:3333'], 'pool_url'],
]);

// AC-6
it('rejects pool URLs that are not a real stratum address', function (string $url) {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->patch("/miners/{$miner->id}/pool", ['pool_url' => $url])
        ->assertSessionHasErrorsIn("pool-{$miner->id}", 'pool_url');

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
})->with([
    'empty' => '',
    'http scheme' => 'http://pool.example.com:3333',
    'stratum udp' => 'stratum+udp://pool.example.com:3333',
    'uppercase scheme' => 'STRATUM+TCP://pool.example.com:3333',
    'prefix only' => 'stratum+tcp://',
    'no port' => 'stratum+tcp://pool.example.com',
    'port zero' => 'stratum+tcp://pool.example.com:0',
    'port too high' => 'stratum+tcp://pool.example.com:70000',
    'no host' => 'stratum+tcp://:3333',
    'credentials' => 'stratum+tcp://user:pass@pool.example.com:3333',
    'path' => 'stratum+tcp://pool.example.com:3333/x',
    'query' => 'stratum+tcp://pool.example.com:3333?a=1',
    // Trailing spaces never reach the rule: the global TrimStrings middleware
    // strips them first (docs/ai-notes.md item 4). Inner whitespace is not trimmed.
    'inner whitespace' => 'stratum+tcp://pool. example.com:3333',
    'tab' => "stratum+tcp://pool.example.com:\t3333",
    'bad host chars' => 'stratum+tcp://pool_example!.com:3333',
    'javascript' => 'javascript:alert(1)//stratum+tcp://a.b:1',
    'too long' => 'stratum+tcp://'.str_repeat('a.', 120).'com:3333',
    // parse_url() accepted these; the anchored regex on the raw string does not.
    'trailing backslash' => 'stratum+tcp://p.com:3333\\',
    'signed port' => 'stratum+tcp://p.com:+3333',
    'trailing dot host' => 'stratum+tcp://host.:1',
    'ipv4 octets over 255' => 'stratum+tcp://999.999.999.999:1',
    'bare number host' => 'stratum+tcp://1:1',
]);

// AC-6
it('accepts valid stratum pool URLs', function (string $url) {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->patch("/miners/{$miner->id}/pool", ['pool_url' => $url])
        ->assertSessionHasNoErrors();

    expect($miner->fresh()->pool_url)->toBe($url);
})->with([
    'tcp hostname' => 'stratum+tcp://btc.pool.example.com:3333',
    'ssl hostname' => 'stratum+ssl://pool.example.com:443',
    'ipv4 host' => 'stratum+tcp://203.0.113.10:3333',
    'ipv6 host' => 'stratum+tcp://[2001:db8::1]:3333',
]);

// AC-8
it('rate limits pool changes to 10 per minute per user', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create();

    foreach (range(1, 10) as $i) {
        $this->actingAs($user)
            ->patch("/miners/{$miner->id}/pool", ['pool_url' => "stratum+tcp://pool.example.com:{$i}"])
            ->assertRedirect('/miners');
    }

    $this->actingAs($user)
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'stratum+tcp://pool.example.com:4000'])
        ->assertTooManyRequests();

    expect($miner->fresh()->pool_url)->toBe('stratum+tcp://pool.example.com:10');

    $other = User::factory()->create();
    $otherMiner = Miner::factory()->for($other)->create();
    $this->actingAs($other)
        ->patch("/miners/{$otherMiner->id}/pool", ['pool_url' => NEW_POOL])
        ->assertRedirect('/miners');
});

// AC-10
it('does not change the pool URL when the audit insert fails', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);
    AuditLog::creating(fn () => throw new RuntimeException('audit store down'));

    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($user)
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => NEW_POOL]))
        ->toThrow(RuntimeException::class);

    expect($miner->fresh()->pool_url)->toBe(VALID_POOL)
        ->and(AuditLog::count())->toBe(0);
});

// AC-11
it('keeps audit rows insert only', function () {
    $log = AuditLog::create([
        'user_id' => 1, 'miner_id' => 1, 'old_value' => VALID_POOL,
        'new_value' => NEW_POOL, 'ip_address' => '127.0.0.1',
    ]);

    expect(fn () => $log->update(['new_value' => 'stratum+tcp://x.example.com:1']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and($log->fresh()->new_value)->toBe(NEW_POOL);
});

// AC-11: the database itself refuses, so query builder writes (no model events) fail too.
it('blocks audit row updates and deletes at the database level', function () {
    $log = AuditLog::create([
        'user_id' => 1, 'miner_id' => 1, 'old_value' => VALID_POOL,
        'new_value' => NEW_POOL, 'ip_address' => '127.0.0.1',
    ]);

    expect(fn () => AuditLog::whereKey($log->id)->update(['new_value' => 'forged']))->toThrow(QueryException::class)
        ->and(fn () => AuditLog::whereKey($log->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('audit_logs')->delete())->toThrow(QueryException::class)
        ->and($log->fresh()->new_value)->toBe(NEW_POOL);
});

// A driver may hand back user_id as a string; the owner must still pass the strict check.
it('lets the owner through the policy when user_id comes back as a string', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create();
    $miner->setRawAttributes(['user_id' => (string) $user->id] + $miner->getAttributes());

    expect((new MinerPolicy)->update($user, $miner))->toBeTrue();
});

// UI: a bad pool change must report under that miner's row, not under the "Add a miner" form
it('puts pool change errors in a per-miner error bag', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)
        ->from('/miners')
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'http://bad.example.com'])
        ->assertSessionHasErrorsIn("pool-{$miner->id}", 'pool_url')
        ->assertSessionDoesntHaveErrors('pool_url');
});

it('shows the pool change error on the miners page', function () {
    $user = User::factory()->create();
    $miner = Miner::factory()->for($user)->create(['pool_url' => VALID_POOL]);

    $this->actingAs($user)->from('/miners')
        ->patch("/miners/{$miner->id}/pool", ['pool_url' => 'http://bad.example.com']);

    $this->get('/miners')->assertSee('The pool URL must look like', false);
});
