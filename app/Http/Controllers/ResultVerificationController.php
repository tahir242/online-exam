<?php

namespace App\Http\Controllers;

use App\Models\ExamAttempt;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public check of a printed result card by its verification code. Only published results can be
 * verified; anything else is reported as "not found" so unpublished results are never revealed.
 */
class ResultVerificationController extends Controller
{
    public function show(Request $request): View
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->query('code')));
        $formatted = $code !== '' ? implode('-', str_split($code, 4)) : '';
        $attempt = null;
        if (strlen($code) === 12) {
            $attempt = ExamAttempt::with(['exam:id,title,code,starts_at,passing_marks', 'user:id,name', 'user.profile:id,user_id,registration_no'])
                ->where('verification_code', $formatted)->where('result_status', 'published')->first();
        }

        return view('results.verify', ['code' => $formatted, 'searched' => $code !== '', 'attempt' => $attempt]);
    }
}
