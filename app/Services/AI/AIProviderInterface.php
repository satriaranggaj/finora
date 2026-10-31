<?php

namespace App\Services\AI;

interface AIProviderInterface
{
    /**
     * Kirim pesan chat ke model AI dan terima respons.
     *
     * @param  array<int, array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $options
     * @return array{content: string, raw: array<string, mixed>}
     *
     * @throws \App\Services\AI\AIProviderException
     */
    public function chat(array $messages, array $options = []): array;

    /**
     * Periksa apakah provider AI tersedia dan dapat dihubungi.
     */
    public function isAvailable(): bool;
}
