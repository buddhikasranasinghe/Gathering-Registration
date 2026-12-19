<?php

declare(strict_types=1);

namespace App\Participation\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Identity\Entities\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ReportIndexController extends Controller
{
    /**
     * Show the available reports.
     */
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($user->activeCanViewReports(), 403);

        return view('reports.index');
    }
}
