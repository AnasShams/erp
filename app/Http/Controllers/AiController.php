<?php

namespace App\Http\Controllers;

use App\Services\AiAssistant;
use App\Support\Entitlements;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiController extends Controller
{
    public function chat(Request $request, AiAssistant $ai)
    {
        $data = $request->validate(['message' => 'required|string|max:1000']);
        $user = $request->user();
        $org = $user->currentOrganizationId();

        abort_unless(Entitlements::can($org, 'ai.chat'), 403, 'Your plan does not include the AI assistant.');
        abort_unless($ai->configured(), 503, 'The AI assistant is not set up on this server.');

        if (! Entitlements::hasRoom($org, 'ai.max_messages')) {
            return response()->json(['reply' => Entitlements::limitMessage($org, 'ai.max_messages'), 'proposals' => []]);
        }

        $history = session('ai.history', []);
        try {
            $out = $ai->chat($user, $history, $data['message']);
        } catch (DomainException $e) {
            return response()->json(['reply' => __($e->getMessage()), 'proposals' => []]);
        }

        DB::table('ai_usage')->insert(['organization_id' => $org, 'user_id' => $user->id, 'created_at' => now()]);
        session(['ai.history' => array_slice(array_merge($history, [['role' => 'user', 'content' => $data['message']], ['role' => 'assistant', 'content' => $out['reply']]]), -10)]);

        return response()->json($out);
    }

    public function confirm(Request $request, string $id, AiAssistant $ai)
    {
        try {
            return response()->json(['ok' => true, 'message' => $ai->confirm($request->user(), $id)]);
        } catch (DomainException $e) {
            return response()->json(['ok' => false, 'message' => __($e->getMessage())]);
        }
    }
}
