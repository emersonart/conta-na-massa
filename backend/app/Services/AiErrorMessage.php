<?php

namespace App\Services;

use Throwable;

class AiErrorMessage
{
    public static function fromStatus(int $status): string
    {
        if (in_array($status, [401, 403], true)) {
            return 'Não foi possível autenticar no provedor de IA. Verifique suas credenciais no Modo Vibe.';
        }

        if ($status === 404) {
            return 'O modelo ou endpoint configurado não foi encontrado no provedor de IA.';
        }

        if ($status === 429) {
            return 'O provedor de IA atingiu o limite de requisições no momento. Tente novamente em alguns instantes.';
        }

        if ($status >= 500 && $status <= 599) {
            return 'O provedor de IA está temporariamente indisponível. Tente novamente em alguns instantes.';
        }

        return 'Houve um problema interno ao processar sua solicitação. Tente novamente em alguns instantes.';
    }

    public static function fromThrowable(Throwable $e): string
    {
        $code = (int) $e->getCode();
        if ($code >= 400 && $code <= 599) {
            return self::fromStatus($code);
        }

        $msg = strtolower($e->getMessage());

        if (preg_match('/\b(401|403)\b|unauthorized|forbidden|invalid.?api.?key|incorrect api key|authentication/', $msg)) {
            return self::fromStatus(401);
        }

        if (preg_match('/\b404\b|not found|model_not_found/', $msg)) {
            return self::fromStatus(404);
        }

        if (preg_match('/\b429\b|rate.?limit|quota|too many requests/', $msg)) {
            return self::fromStatus(429);
        }

        if (preg_match('/\b(500|502|503|504)\b|timeout|timed out|could not resolve|connection refused|overloaded|unavailable/', $msg)) {
            return self::fromStatus(503);
        }

        return 'Houve um problema interno ao processar sua solicitação. Tente novamente em alguns instantes.';
    }
}
