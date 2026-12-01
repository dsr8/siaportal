<?php
namespace App\Libraries\send_news_latter;

/**
 * Minimal OpenAI Chat Completions client for the newsletter AI assistant.
 * Key and model come from .env (nl.openai.key, nl.openai.model) — never from code.
 * This is the API account: it does not see or use the team's ChatGPT conversations.
 */
class Nl_openai
{
    private string $key;
    private string $model;

    public function __construct()
    {
        $this->key   = trim((string) env('nl.openai.key', ''));
        $this->model = trim((string) env('nl.openai.model', '')) ?: 'gpt-5.5';
    }

    public function isConfigured(): bool
    {
        return $this->key !== '';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function imageModel(): string
    {
        return trim((string) env('nl.openai.image_model', '')) ?: 'gpt-image-2';
    }

    /**
     * Creates several images at the same time (one request each, run in parallel).
     * $jobs = key => ['prompt' => …, 'size' => '1536x1024'|'1024x1024'|'1024x1536', 'format' => 'jpeg'|'png'].
     * Returns key => ['bytes' => binary, 'tokens_in' => int, 'tokens_out' => int] or ['error' => message].
     */
    public function images(array $jobs, string $quality = 'medium', int $timeout = 240): array
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($jobs as $k => $j) {
            $ch = curl_init('https://api.openai.com/v1/images/generations');
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $this->key],
                CURLOPT_POSTFIELDS => json_encode([
                    'model' => $this->imageModel(), 'prompt' => mb_substr((string) $j['prompt'], 0, 3000), 'n' => 1,
                    'size' => in_array($j['size'] ?? '', ['1536x1024', '1024x1024', '1024x1536'], true) ? $j['size'] : '1536x1024',
                    'quality' => $quality, 'output_format' => ($j['format'] ?? 'jpeg') === 'png' ? 'png' : 'jpeg',
                ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$k] = $ch;
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 1.0);
            }
        } while ($running && $st === CURLM_OK);

        $out = [];
        foreach ($handles as $k => $ch) {
            $res  = curl_multi_getcontent($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err  = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            $j = json_decode((string) $res, true);
            $b64 = $j['data'][0]['b64_json'] ?? '';
            if ($code === 200 && $b64 !== '') {
                $out[$k] = ['bytes' => base64_decode($b64), 'tokens_in' => (int) ($j['usage']['input_tokens'] ?? 0), 'tokens_out' => (int) ($j['usage']['output_tokens'] ?? 0)];
            } else {
                $out[$k] = ['error' => $j['error']['message'] ?? ($err !== '' ? $err : 'HTTP ' . $code)];
            }
        }
        curl_multi_close($mh);
        return $out;
    }

    /**
     * Sends the messages and returns the decoded JSON object the model answered with.
     * @return array{data: array, prompt_tokens: int, completion_tokens: int}
     */
    public function json(array $messages, int $maxTokens = 32000, int $timeout = 280): array
    {
        $body = [
            'model' => $this->model,
            'messages' => $messages,
            'response_format' => ['type' => 'json_object'],
            'max_completion_tokens' => $maxTokens,
        ];
        if (preg_match('/^(gpt-5|gpt-6|o\d)/', $this->model)) {
            $body['reasoning_effort'] = 'low'; // newsletter HTML needs care, not deep reasoning — keeps it fast
        }
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            // Broken characters (e.g. text pasted from an old ANSI file) are replaced, so the request is always valid JSON.
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $this->key],
        ]);
        $res  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($res === false) {
            throw new \RuntimeException(stripos($err, 'timed out') !== false
                ? 'The AI took too long to answer. Try a shorter request, or ask for one section at a time.'
                : 'Could not reach OpenAI: ' . $err);
        }
        $j = json_decode((string) $res, true);
        if ($code !== 200) {
            $msg = $j['error']['message'] ?? ('HTTP ' . $code);
            if ($code === 401) {
                $msg = 'The OpenAI key is not valid (check nl.openai.key in .env).';
            } elseif ($code === 429) {
                $msg = 'OpenAI limit reached (rate limit or no credit left on the API account). ' . $msg;
            }
            throw new \RuntimeException($msg);
        }
        $choice = $j['choices'][0] ?? [];
        if (($choice['finish_reason'] ?? '') === 'length') {
            throw new \RuntimeException('The answer was too long and got cut off. Ask for a shorter newsletter or fewer sections.');
        }
        $data = json_decode((string) ($choice['message']['content'] ?? ''), true);
        if (!is_array($data)) {
            throw new \RuntimeException('The AI answer could not be read. Please try again.');
        }
        return [
            'data' => $data,
            'prompt_tokens' => (int) ($j['usage']['prompt_tokens'] ?? 0),
            'completion_tokens' => (int) ($j['usage']['completion_tokens'] ?? 0),
        ];
    }
}
