<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TicketIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function __invoke(Request $request, TicketIntake $intake): JsonResponse
    {
        /** @var array{name: string, email: string, order_number?: ?string, message: string, source: string, idempotency_key: string} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'order_number' => ['nullable', 'string', 'max:20'],
            'message' => ['required', 'string', 'max:5000'],
            'source' => ['required', 'string', 'max:50'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);

        return response()->json(['id' => $intake->receive($data)->id], 202);
    }
}
