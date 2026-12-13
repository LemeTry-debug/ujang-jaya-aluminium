<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiChatTest extends TestCase
{
    public function test_chat_sends_question_to_groq_and_returns_answer(): void
    {
        config([
            'services.groq.key' => 'test-groq-key',
            'services.groq.model' => 'openai/gpt-oss-120b',
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Silakan hubungi admin untuk info ukuran.']],
                ],
            ]),
        ]);

        $this->postJson('/ai/chat', ['pertanyaan' => 'Berapa ukuran jendela?'])
            ->assertOk()
            ->assertExactJson(['jawaban' => 'Silakan hubungi admin untuk info ukuran.']);

        Http::assertSent(fn (Request $request): bool =>
            $request->hasHeader('Authorization', 'Bearer test-groq-key')
            && $request['model'] === 'openai/gpt-oss-120b'
        );
    }

    public function test_chat_rejects_an_empty_question(): void
    {
        $this->postJson('/ai/chat', ['pertanyaan' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pertanyaan');
    }

    public function test_rag_returns_without_calling_groq_when_note_is_missing(): void
    {
        config(['services.groq.key' => 'test-groq-key']);
        Http::fake();

        $this->postJson('/api/tanya-rag', ['pertanyaan' => 'Siapa presiden pertama Indonesia?'])
            ->assertOk()
            ->assertExactJson([
                'jawaban' => 'Belum ada catatan pengetahuan yang cocok dengan pertanyaan itu.',
                'sumber' => [],
            ]);

        Http::assertNothingSent();
    }

    public function test_rag_sends_matching_note_to_groq_and_returns_sources(): void
    {
        config([
            'services.groq.key' => 'test-groq-key',
            'services.groq.model' => 'openai/gpt-oss-120b',
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Pembayaran dapat memakai QRIS atau Solana Pay [UJ-03].']],
                ],
            ]),
        ]);

        $this->postJson('/api/tanya-rag', ['pertanyaan' => 'Metode pembayaran apa yang tersedia?'])
            ->assertOk()
            ->assertJsonPath('jawaban', 'Pembayaran dapat memakai QRIS atau Solana Pay [UJ-03].')
            ->assertJsonFragment(['id' => 'UJ-03']);

        Http::assertSent(fn (Request $request): bool =>
            str_contains((string) $request->body(), '[UJ-03]')
        );
    }
}