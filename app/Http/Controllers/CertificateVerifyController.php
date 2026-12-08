<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public /verify/{code}: is this certificate real? Shows only name, course, date and serial. */
class CertificateVerifyController extends Controller
{
    public function show(Request $request, ?string $code = null): View
    {
        $code = strtoupper(trim((string) ($code ?? $request->query('code', ''))));
        $cert = $code !== '' ? Certificate::query()->where('code', $code)->orWhere('serial', $code)->first() : null;

        return view('certificates.verify', ['code' => $code, 'cert' => $cert]);
    }
}
