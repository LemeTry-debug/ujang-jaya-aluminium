<?php

namespace App\Services;

use JsonException;
use RuntimeException;

class KnowledgeSearch
{
    private const STOP_WORDS = [
        'yang', 'dan', 'dari', 'ini', 'itu', 'apa', 'apakah', 'gimana', 'bagaimana',
        'dengan', 'untuk', 'atau', 'nggak', 'tidak', 'kalau', 'ada', 'adalah', 'saya',
        'aku', 'kamu', 'bisa', 'produk', 'aluminium', 'tolong', 'jelaskan', 'berapa',
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $question, int $limit = 3): array
    {
        $notes = $this->loadNotes();
        $questionWords = $this->words($question);

        $ranked = [];

        foreach ($notes as $note) {
            $haystack = $this->words(implode(' ', [
                (string) ($note['judul'] ?? ''),
                implode(' ', (array) ($note['kata_kunci'] ?? [])),
                (string) ($note['isi'] ?? ''),
            ]));

            $score = 0;

            foreach ($questionWords as $questionWord) {
                foreach ($haystack as $noteWord) {
                    if ($questionWord === $noteWord) {
                        $score++;
                        continue;
                    }

                    if (strlen($questionWord) >= 4 && strlen($noteWord) >= 4
                        && (str_starts_with($questionWord, $noteWord)
                            || str_starts_with($noteWord, $questionWord))) {
                        $score++;
                    }
                }
            }

            if ($score > 0) {
                $ranked[] = ['score' => $score, 'note' => $note];
            }
        }

        usort($ranked, static fn (array $left, array $right): int =>
            $right['score'] <=> $left['score']
        );

        return array_map(
            static fn (array $item): array => $item['note'],
            array_slice($ranked, 0, $limit)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $notes
     */
    public function buildContext(array $notes): string
    {
        return collect($notes)->map(function (array $note): string {
            $id = (string) ($note['id'] ?? '');
            $judul = (string) ($note['judul'] ?? '');
            $jenis = (string) ($note['jenis'] ?? '');
            $sumber = (string) ($note['sumber'] ?? '');
            $isi = (string) ($note['isi'] ?? '');

            return "[$id] $judul ($jenis; sumber: $sumber)\n$isi";
        })->implode("\n\n");
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadNotes(): array
    {
        $path = base_path('server/data/pengetahuan-lokal.json');

        if (! is_file($path)) {
            throw new RuntimeException('File pengetahuan-lokal.json tidak ditemukan.');
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('File pengetahuan-lokal.json tidak valid: '.$exception->getMessage(), 0, $exception);
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<int, string>
     */
    private function words(string $text): array
    {
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^a-z0-9]+/i', ' ', $text) ?? $text;

        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(
            $words,
            static fn (string $word): bool => strlen($word) >= 3
                && ! in_array($word, self::STOP_WORDS, true)
        ));
    }
}
