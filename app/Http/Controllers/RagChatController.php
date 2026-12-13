<?php

namespace App\Http\Controllers;

use App\Services\KnowledgeSearch;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RagChatController extends Controller
{
    public function __invoke(Request $request, KnowledgeSearch $knowledge): JsonResponse
    {
        $validated = $request->validate([
            'pertanyaan' => ['required', 'string', 'max:500'],
        ]);

        $notes = $knowledge->search($validated['pertanyaan'], 3);

        if ($notes === []) {
            return response()->json([
                'jawaban' => 'Belum ada catatan pengetahuan yang cocok dengan pertanyaan itu.',
                'sumber' => [],
            ]);
        }

        $apiKey = config('services.groq.key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return response()->json([
                'error' => 'Asisten AI belum dikonfigurasi. Isi GROQ_API_KEY di file .env.',
            ], 503);
        }

        $context = $knowledge->buildContext($notes);
        $systemPrompt = "Kamu asisten verifikasi produk Ujang Jaya Aluminium. Jawab HANYA berdasarkan catatan di bawah dan sebut id catatan yang dipakai, misalnya [UJ-01]. Jawab singkat dalam bahasa Indonesia tanpa format markdown. Kalau catatan tidak cukup, bilang datanya belum ada. Jangan menyimpulkan produk pasti asli atau pasti palsu.\n\nCATATAN:\n".$context;

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(35)
                ->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model' => config('services.groq.model', 'openai/gpt-oss-120b'),
                    'temperature' => 0.2,
                    'max_completion_tokens' => 1024,
                    'reasoning_effort' => 'low',
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $validated['pertanyaan']],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Groq RAG connection failed.', ['message' => $exception->getMessage()]);

            return response()->json([
                'error' => 'Tidak bisa menghubungi layanan AI. Periksa koneksi internet lalu coba lagi.',
            ], 502);
        }

        if ($response->status() === 429) {
            return response()->json([
                'error' => 'Batas pemakaian AI tercapai. Tunggu sebentar lalu coba lagi.',
            ], 429);
        }

        if (in_array($response->status(), [401, 403], true)) {
            return response()->json([
                'error' => 'API key Groq tidak valid atau tidak memiliki akses.',
            ], 502);
        }

        if (! $response->successful()) {
            Log::warning('Groq RAG request failed.', ['status' => $response->status()]);

            return response()->json([
                'error' => 'Layanan AI sedang bermasalah. Coba lagi nanti.',
            ], 502);
        }

        $answer = $response->json('choices.0.message.content');

        if (! is_string($answer) || trim($answer) === '') {
            return response()->json([
                'error' => 'Layanan AI tidak mengembalikan jawaban. Coba lagi.',
            ], 502);
        }

        return response()->json([
            'jawaban' => trim($answer),
            'sumber' => array_map(static fn (array $note): array => [
                'id' => (string) ($note['id'] ?? ''),
                'judul' => (string) ($note['judul'] ?? ''),
            ], $notes),
        ]);
    }
}
