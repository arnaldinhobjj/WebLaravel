<?php

namespace App\Http\Controllers;

use App\Models\Visitor;
use App\Support\QrCode;
use App\Support\VisitorAgreement;
use Illuminate\View\View;

/**
 * A visitor's pass, opened from their invite email: no sign-in, the code in
 * the link is the key. It shows only their own visit.
 */
class VisitorPassController extends Controller
{
    public function show(string $code): View
    {
        $visitor = Visitor::with('host')->where('pass_code', Visitor::normalisePassCode($code))->firstOrFail();

        return view('visitors.pass', [
            'visitor' => $visitor,
            'agreement' => VisitorAgreement::current(),
            'qr' => $visitor->hasLeft() ? null : QrCode::svg($visitor->pass_code, 220),
        ]);
    }
}
