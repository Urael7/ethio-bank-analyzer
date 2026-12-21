<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ChatService;
use App\Services\GeminiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ChatController extends Controller
{
    public function __invoke(Request $request, ChatService $chat, GeminiClient $gemini): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if (! $gemini->isConfigured()) {
            return response()->json([
                'message' => 'The chatbot is not configured: add GEMINI_API_KEY to backend/.env.',
            ], 503);
        }

        try {
            return response()->json($chat->answer(trim($validated['question'])));
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'The AI service could not answer right now. Please try again in a moment.',
                'detail' => config('app.debug') ? $e->getMessage() : null,
            ], 502);
        }
    }
}
