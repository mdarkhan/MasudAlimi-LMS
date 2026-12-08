<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\Auth\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A student's own certificates, and the printable certificate itself. */
class CertificateController extends Controller
{
    public function index(Request $request): View
    {
        return view('student.certificates.index', [
            'certificates' => Certificate::query()->where('user_id', $request->user()->id)->whereNull('revoked_at')->latest('issued_at')->get(),
        ]);
    }

    public function show(Request $request, string $code, TwoFactorService $qr): View
    {
        $cert = Certificate::query()->where('code', $code)->whereNull('revoked_at')->firstOrFail();
        abort_unless($cert->user_id === $request->user()->id || $request->user()->isAdmin(), 404);

        return view('certificates.show', ['cert' => $cert, 'qr' => $qr->qrSvg($cert->verifyUrl())]);
    }
}
