<?php

namespace App\Http\Controllers;

use App\Services\Terms\TermsNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The person closed the message about the new terms on their home page. */
class TermsNoticeController extends Controller
{
    public function close(Request $request, TermsNotices $notices): RedirectResponse
    {
        $notices->close($request->user());

        return back();
    }
}
