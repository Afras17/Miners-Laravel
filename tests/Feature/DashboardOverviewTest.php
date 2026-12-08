<?php

use App\Models\AuditLog;
use App\Models\Miner;
use App\Models\User;

function logPoolChange(Miner $miner, string $old, string $new): AuditLog
{
    return AuditLog::create([
        'user_id' => $miner->user_id,
        'miner_id' => $miner->id,
        'old_value' => $old,
        'new_value' => $new,
        'ip_address' => '203.0.113.7',
    ]);
}

it('shows only the signed in user\'s miners and pool changes on the dashboard, escaped', function () {
    $user = User::factory()->create();
    $own = Miner::factory()->for($user)->create(['name' => '<b>Own rig</b>']);
    Miner::factory()->for($user)->create(['name' => 'Second own rig']);
    logPoolChange($own, 'stratum+tcp://own-old.example.com:3333', 'stratum+ssl://own-new.example.com:4444');

    $other = User::factory()->create();
    $foreign = Miner::factory()->for($other)->count(3)->create(['name' => 'Foreign rig'])->first();
    logPoolChange($foreign, 'stratum+tcp://foreign-old.example.com:3333', 'stratum+tcp://foreign-new.example.com:3333');

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertSeeInOrder(['data-test="stat-miners"', '>2<'], false)
        ->assertSeeInOrder(['data-test="stat-pool-changes"', '>1<'], false)
        ->assertSee('stratum+ssl://own-new.example.com:4444')
        ->assertSee('&lt;b&gt;Own rig&lt;/b&gt;', false)
        ->assertDontSee('<b>Own rig</b>', false)
        ->assertDontSee('Foreign rig')
        ->assertDontSee('foreign-new.example.com')
        ->assertDontSee('foreign-old.example.com');
});

it('never shows another user\'s miner name even if an own audit row points at it', function () {
    $user = User::factory()->create();
    $foreign = Miner::factory()->create(['name' => 'Foreign rig']);

    AuditLog::create([
        'user_id' => $user->id,
        'miner_id' => $foreign->id,
        'old_value' => 'stratum+tcp://a.example.com:3333',
        'new_value' => 'stratum+tcp://b.example.com:3333',
        'ip_address' => '203.0.113.7',
    ]);

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Foreign rig')
        ->assertSee('Removed miner');
});

it('shows an empty state when the user has no pool changes', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertOk()
        ->assertSee('No pool changes yet');
});
