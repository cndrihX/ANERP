<?php

namespace App\Http\Controllers;

use App\Services\LicenseClient;
use Illuminate\Http\Request;

class LicenseRenewalController extends Controller
{
    public function show(Request $request, LicenseClient $license)
    {
        $status = $license->status();
        return view('license.renewal', [
            'status' => $status,
            'claims' => $status['claims'] ?? null,
            'reason' => session('license_error') ?: ($status['reason'] ?? 'A valid company subscription is required.'),
        ]);
    }
}
