<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ContributionStatus as S;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ContributionStatusTest extends TestCase
{
    /**
     * @return array<string, array{S, S, bool}>
     */
    public static function transitions(): array
    {
        return [
            'pending -> paid' => [S::Pending, S::Paid, true],
            'pending -> refunded (refund arrived first)' => [S::Pending, S::Refunded, true],
            'paid -> refunded' => [S::Paid, S::Refunded, true],
            'paid -> pending' => [S::Paid, S::Pending, false],
            'paid -> paid' => [S::Paid, S::Paid, false],
            'refunded -> paid (late success)' => [S::Refunded, S::Paid, false],
            'refunded -> pending' => [S::Refunded, S::Pending, false],
            'refunded -> refunded' => [S::Refunded, S::Refunded, false],
            'pending -> pending' => [S::Pending, S::Pending, false],
        ];
    }

    #[DataProvider('transitions')]
    public function test_transitions(S $from, S $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }
}
