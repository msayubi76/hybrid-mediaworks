<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Payments\ContributionSummary;
use App\Services\Payments\PaymentService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MyContributionsController extends Controller
{
    public function index(Request $request, PaymentService $payments): Response
    {
        return Inertia::render('Contributions/Index', [
            'contributions' => array_map(
                fn (ContributionSummary $summary): array => $summary->toArray(),
                $payments->contributionsForFan($request->user()->id),
            ),
        ]);
    }

    public function show(Request $request, string $reference, PaymentService $payments): Response
    {
        // Scoped to the logged-in fan: someone else's reference is a plain 404.
        $summary = $payments->contributionForFan($request->user()->id, $reference);
        abort_if($summary === null, 404);

        return Inertia::render('Contributions/Show', [
            'contribution' => $summary->toArray(),
        ]);
    }
}
