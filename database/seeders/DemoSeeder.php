<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Fictional demo data: one pool, three members, two fans, one admin and a few
 * contributions in every status. All accounts use the password "password"
 * (local demo only). References are fixed so the README's webhook example works.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public function run(): void
    {
        $admin = $this->user('Admin', 'admin@teampool.test');
        $admin->forceFill(['is_admin' => true])->save();

        $alice = $this->user('Alice Fan', 'alice@teampool.test');
        $bob = $this->user('Bob Fan', 'bob@teampool.test');

        $pool = new Pool;
        $pool->forceFill(['name' => 'Harbour Hawks'])->save();

        foreach ([['Jordan Reyes', 1], ['Sam Okafor', 1], ['Riley Chen', 2]] as [$name, $weight]) {
            $member = new Member;
            $member->forceFill(['pool_id' => $pool->id, 'name' => $name, 'weight' => $weight])->save();
        }

        // reference                       fan     amount  status
        $this->contribution('c_demo0000000000000000000001', $alice, $pool, 2500, ContributionStatus::Paid);
        $this->contribution('c_demo0000000000000000000002', $alice, $pool, 1000, ContributionStatus::Refunded);
        $this->contribution('c_demo0000000000000000000003', $alice, $pool, 500, ContributionStatus::Pending);
        $this->contribution('c_demo0000000000000000000004', $bob, $pool, 4000, ContributionStatus::Paid);
        $this->contribution('c_demo0000000000000000000005', $bob, $pool, 1500, ContributionStatus::Pending);
    }

    private function user(string $name, string $email): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => self::PASSWORD, // hashed by the model's `hashed` cast
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function contribution(string $reference, User $fan, Pool $pool, int $amountCents, ContributionStatus $status): void
    {
        $contribution = new Contribution;
        $contribution->forceFill([
            'reference' => $reference,
            'user_id' => $fan->id,
            'pool_id' => $pool->id,
            'amount_cents' => $amountCents,
            'status' => $status,
            'paid_at' => $status === ContributionStatus::Pending ? null : now(),
            'refunded_at' => $status === ContributionStatus::Refunded ? now() : null,
        ])->save();
    }
}
