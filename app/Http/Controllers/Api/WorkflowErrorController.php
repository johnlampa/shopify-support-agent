<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkflowError;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class WorkflowErrorController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'workflow' => ['required', 'string', 'max:190'],
            'node' => ['nullable', 'string', 'max:190'],
            'message' => ['required', 'string'],
            'execution_id' => ['nullable', 'string', 'max:190'],
        ]);

        WorkflowError::create([...$data, 'message' => Str::limit($data['message'], 990)]);

        return response()->noContent();
    }
}
