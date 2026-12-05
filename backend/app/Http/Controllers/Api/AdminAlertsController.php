<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdminAlerts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The admin menu's live alerts: see AdminAlerts for what each number counts. */
class AdminAlertsController extends Controller
{
    public function __construct(private AdminAlerts $alerts) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->alerts->counts($request->user())], 200, ['Cache-Control' => 'private, no-store']);
    }

    /** The admin opened a section that counts new records: start counting again from now. */
    public function seen(Request $request, string $section): Response
    {
        abort_unless(array_key_exists($section, AdminAlerts::NEW), 404);
        abort_unless($request->user()->hasAdminPermission(AdminAlerts::NEW[$section]), 403);
        $this->alerts->markSeen($request->user(), $section);

        return response()->noContent();
    }
}
