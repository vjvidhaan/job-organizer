<?php
/**
 * ClaudeClient — Anthropic Claude Messages API client.
 *
 * Reads the API key from the environment (never hard-coded). Requests
 * deterministic (temperature 0) structured output for the extraction task.
 * Docs: https://docs.anthropic.com/en/api/messages
 */
class ClaudeClient extends BaseLLM
{
    public function supportsVision(): bool { return true; }

    public function complete(string $system, string $user, array $opts = []): string
    {
        return $this->call($system, [['type' => 'text', 'text' => $user]], $opts);
    }

    /**
     * Multimodal call: prepends image blocks (base64) before the text prompt.
     * Anthropic Messages API accepts image blocks of type image/{png,jpeg,gif,webp}.
     */
    public function completeWithImages(string $system, string $user, array $images, array $opts = []): string
    {
        $content = [];
        foreach ($images as $img) {
            $data = $img['data'] ?? '';
            $mime = $img['mime'] ?? 'image/png';
            if ($data === '') continue;
            $content[] = [
                'type'   => 'image',
                'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data],
            ];
        }
        $content[] = ['type' => 'text', 'text' => $user];
        return $this->call($system, $content, $opts);
    }

    /** Shared request path for both text-only and multimodal content. */
    private function call(string $system, array $content, array $opts = []): string
    {
        $key = Config::apiKey('claude');
        if (!$key) {
            throw new \RuntimeException('ANTHROPIC_API_KEY is not set.');
        }

        $model = $opts['model'] ?? $this->cfg['model'];
        $url   = $this->cfg['api_base'] ?? 'https://api.anthropic.com/v1/messages';

        $payload = [
            'model'       => $model,
            'max_tokens'  => (int)($opts['max_tokens'] ?? $this->cfg['max_tokens'] ?? 1500),
            'temperature' => (float)($opts['temperature'] ?? $this->cfg['temperature'] ?? 0.0),
            'system'      => $system,
            'messages'    => [
                ['role' => 'user', 'content' => $content],
            ],
        ];

        $headers = [
            'content-type: application/json',
            'x-api-key: ' . $key,
            'anthropic-version: ' . ($this->cfg['api_version'] ?? '2023-06-01'),
        ];

        $t0 = microtime(true);
        [$status, $body] = $this->httpPostJson($url, $headers, $payload, (int)($this->cfg['timeout_seconds'] ?? 45));
        $latency = (int) round((microtime(true) - $t0) * 1000);

        $data = json_decode($body, true);

        if ($status < 200 || $status >= 300) {
            $msg = $data['error']['message'] ?? substr($body, 0, 300);
            Logger::error('Claude API error', ['status' => $status, 'msg' => $msg]);
            throw new \RuntimeException("Claude API error {$status}: {$msg}");
        }

        // Messages API returns content as an array of blocks.
        $text = '';
        foreach (($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') $text .= $block['text'];
        }

        Logger::info('Claude call ok', [
            'model'   => $model,
            'latency' => $latency,
            'usage'   => $data['usage'] ?? null,
        ]);

        if ($text === '') {
            throw new \RuntimeException('Claude returned empty content.');
        }
        return $text;
    }

    public function modelName(): string { return $this->cfg['model'] ?? 'claude'; }
}
