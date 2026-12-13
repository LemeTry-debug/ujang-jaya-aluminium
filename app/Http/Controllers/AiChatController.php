<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiChatController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'pertanyaan' => ['required', 'string', 'max:500'],
        ]);

        $apiKey = config('services.groq.key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            return response()->json([
                'error' => 'Asisten AI belum dikonfigurasi. Isi GROQ_API_KEY di file .env.',
            ], 503);
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(35)
                ->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model' => config('services.groq.model', 'openai/gpt-oss-120b'),
                    'temperature' => 0.3,
                    'max_completion_tokens' => 1024,
                    'reasoning_effort' => 'low',
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Kamu asisten toko Ujang Jaya Aluminium. Jawab singkat dalam bahasa Indonesia. Bantu pertanyaan umum tentang produk aluminium. Jangan mengarang harga, stok, ukuran, garansi, atau jadwal pemasangan. Jika informasi itu tidak tersedia, katakan belum ada informasinya dan sarankan pengguna menghubungi admin. Jangan memastikan kualitas atau keamanan produk tanpa data.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $validated['pertanyaan'],
                        ],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Groq connection failed.', ['message' => $exception->getMessage()]);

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
            Log::warning('Groq request failed.', ['status' => $response->status()]);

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

        return response()->json(['jawaban' => trim($answer)]);
    }
}