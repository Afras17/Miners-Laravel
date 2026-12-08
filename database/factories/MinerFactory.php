<?php

namespace Database\Factories;

use App\Models\Miner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Miner>
 */
class MinerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'ip_address' => fake()->ipv4(),
            'pool_url' => 'stratum+tcp://pool.example.com:3333',
            'worker' => 'rig01',
        ];
    }
}
