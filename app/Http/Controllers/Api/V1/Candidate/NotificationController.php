<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $query = DB::table('cabinet_notifications')->where('user_id', $request->user()->id);
        $page = (clone $query)->orderByDesc('id')->paginate(20, ['id', 'title', 'message', 'read_at', 'created_at'])->toArray();

        return response()->json(['data' => $page['data'], 'meta' => [
            'current_page' => $page['current_page'], 'last_page' => $page['last_page'], 'total' => $page['total'],
            'unread' => $query->whereNull('read_at')->count(),
        ]]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $query = DB::table('cabinet_notifications')->where('user_id', $request->user()->id)->where('id', $id);
        abort_unless((clone $query)->exists(), 404);
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['read' => true]]);
    }
}
