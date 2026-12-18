<?php

/*
 * Laravel example (illustrative, not run here).
 *
 * Copy to app/Http/Controllers/ChatController.php.
 * Logged-in users: history in the database.
 * Guests: history in the browser (localStorage).
 */

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Juksgraphic\ChatBot\ChatBot;
use Juksgraphic\ChatBot\Config\BaseUrl;
use Juksgraphic\ChatBot\Exceptions\ChatBotException;
use Juksgraphic\ChatBot\Exceptions\ConfigurationException;
use Juksgraphic\ChatBot\Exceptions\StorageException;
use Juksgraphic\ChatBot\Http\CurlHttpClient;
use Juksgraphic\ChatBot\Http\RetryingHttpClient;
use Juksgraphic\ChatBot\Rag\FileIndexCache;
use Juksgraphic\ChatBot\Storage\PdoStore;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ChatController
{
    /**
     * POST /chat  {question, conversationId?} or {question, conversation?}
     *
     * @param  Request  $request  HTTP request.
     * @return JsonResponse
     */
    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'conversationId' => ['nullable', 'string', 'max:64'],
            'conversation' => ['nullable', 'array'],
        ]);

        try {
            $chatBot = $this->chatBot($request, $data);
            $answer = $chatBot->ask($data['question']);
        } catch (ConfigurationException|StorageException $error) {
            return response()->json(['error' => $error->getMessage()], 422);
        } catch (ChatBotException $error) {
            Log::error('ChatBot: '.$error->getMessage());

            return response()->json(['error' => 'The assistant is not available.'], 503);
        }

        return response()->json([
            'answer' => $answer->toArray(),
            'conversationId' => $chatBot->conversationId(),
            // Guests keep this in localStorage
            'conversation' => $request->user() === null ? $chatBot->export() : null,
        ]);
    }

    /**
     * POST /chat/stream: same input, Server-Sent Events out.
     *
     * @param  Request  $request  HTTP request.
     * @return StreamedResponse
     */
    public function stream(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'max:2000'],
            'conversationId' => ['nullable', 'string', 'max:64'],
            'conversation' => ['nullable', 'array'],
        ]);

        return response()->stream(function () use ($request, $data): void {
            $send = function (string $event, array $payload): void {
                echo "event: {$event}\ndata: ".json_encode($payload, JSON_UNESCAPED_UNICODE)."\n\n";
                flush();
            };

            try {
                $chatBot = $this->chatBot($request, $data);
                $answer = $chatBot->askStream($data['question'], fn (string $text) => $send('text', ['text' => $text]));

                $send('done', [
                    'answer' => $answer->toArray(),
                    'conversationId' => $chatBot->conversationId(),
                    'conversation' => $request->user() === null ? $chatBot->export() : null,
                ]);
            } catch (ChatBotException $error) {
                Log::error('ChatBot: '.$error->getMessage());
                $send('error', ['error' => 'The assistant is not available.']);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }

    /**
     * GET /chat/conversations: sidebar of the logged-in user.
     *
     * @param  Request  $request  HTTP request.
     * @return JsonResponse
     */
    public function conversations(Request $request): JsonResponse
    {
        return response()->json($this->store($request)->all());
    }

    /**
     * GET /chat/conversations/{id}: one saved chat.
     *
     * @param  Request  $request  HTTP request.
     * @param  string  $id  Conversation id.
     * @return JsonResponse
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $conversation = $this->store($request)->load($id);

        return $conversation === null
            ? response()->json(['error' => 'Not found.'], 404)
            : response()->json($conversation->toArray());
    }

    /**
     * DELETE /chat/conversations/{id}.
     *
     * @param  Request  $request  HTTP request.
     * @param  string  $id  Conversation id.
     * @return JsonResponse
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->store($request)->delete($id);

        return response()->json(['deleted' => $id]);
    }

    /**
     * Build the bot for this request.
     *
     * @param  Request  $request  HTTP request.
     * @param  array<string, mixed>  $data  Validated input.
     * @return ChatBot
     *
     * @throws ChatBotException When the history cannot be loaded.
     */
    private function chatBot(Request $request, array $data): ChatBot
    {
        $chatBot = (new ChatBot(
            model: config('services.cerebras.model', 'gpt-oss-120b'),
            baseUrl: BaseUrl::Cerebras,
            client: new RetryingHttpClient(new CurlHttpClient(apiKey: config('services.cerebras.key')), retries: 1),
            files: [resource_path('chatbot')],
        ))
            ->name('Juks')
            ->behavior('You are the advisor of the JuksShoes shop. Two sentences max.')
            ->allowedTopics(['shoes', 'orders', 'delivery', 'returns'])
            ->refusalMessage('Sorry, I only answer questions about JuksShoes.')
            ->strict()
            ->maxTokens(800)
            ->indexCache(new FileIndexCache(storage_path('framework/cache')))
            ->logger(Log::channel());

        if ($request->user() !== null) {
            $chatBot->store($this->store($request));

            if (! empty($data['conversationId'])) {
                $chatBot->conversation($data['conversationId']);   // refuses other users' chats
            }
        } elseif (! empty($data['conversation'])) {
            $chatBot->import($data['conversation']);
        }

        return $chatBot;
    }

    /**
     * The database store of the logged-in user.
     *
     * @param  Request  $request  HTTP request.
     * @return PdoStore
     */
    private function store(Request $request): PdoStore
    {
        // Tables: run once with ->createTables() in a migration
        return new PdoStore(DB::connection()->getPdo(), ownerId: $request->user()?->getAuthIdentifier());
    }
}
