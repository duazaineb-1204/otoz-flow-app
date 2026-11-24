<?php

namespace App\Http\Controllers;

use App\Services\Flow\Query\BoardQuery;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BoardController extends Controller
{
    /**
     * The Board: active cars by stage. Any signed-in user sees it.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('board/Index', [
            'cars' => BoardQuery::cards($request->user()),
        ]);
    }
}
