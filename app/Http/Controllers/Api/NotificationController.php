<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** GET /api/{tenant}/notificaciones — las enviadas por la cola al usuario autenticado. */
    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->notifications()->reorder()->orderByRaw("(data::jsonb->>'at') desc nulls last")->limit(50)->get()
            ->map(fn ($n) => ['id' => $n->id, 'data' => $n->data, 'read_at' => $n->read_at, 'created_at' => $n->created_at]);

        return response()->json(['data' => $items]);
    }
}
