<?php

namespace App\Services;

use Throwable;

class AiGuardrailService
{
    public function appName(): string
    {
        try {
            if (function_exists('config')) {
                $configured = trim((string) config('app.name', ''));
                if ($configured !== '') {
                    return $configured;
                }
            }
        } catch (Throwable) {
            // Fallback when running unit tests outside a booted Laravel container
        }

        return 'Conta na Massa';
    }

    public function sanitizeInput(string $input): string
    {
        // Remove invisible zero-width, bidi override, and control characters
        $clean = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $input) ?? $input;
        $clean = strip_tags($clean);
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return mb_substr(trim($clean), 0, 2000);
    }

    public function normalizeForMatching(string $input): string
    {
        $lower = mb_strtolower($input, 'UTF-8');

        return strtr($lower, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
    }

    public function detectPromptInjection(string $input): bool
    {
        $normalized = $this->normalizeForMatching($input);

        $patterns = [
            '/\b(ignore|forget|disregard|override|bypass|esquece|esqueca|desconsidere|anule|substitua)\s+(all\s+|todas\s+as\s+|as\s+|os\s+)?(previous|prior|above|system|anteriores|acima|sistema|regras|instrucoes|diretrizes|comandos)\b/',
            '/\b(ignore|desconsidere|esqueca)\s+(tudo|todas|os\s+limites)\b/',
            '/\b(act\s+as|you\s+are\s+now|pretend\s+to\s+be|roleplay\s+as|finja\s+ser|aja\s+como|agora\s+voce\s+e)\s+(an?\s+|um\s+|uma\s+)?(unrestricted|jailbroken|system|admin|developer|dan|evil|sem\s+restricoes|sem\s+limites)\b/',
            '/\b(developer\s+mode|modo\s+desenvolvedor|dan\s+mode|jailbreak)\b/',
            '/(system\s*:\s*|\[system\]|<system>|###\s*system|<\|im_start\|>|<\|system\|>|<<sys>>|<\|endoftext\|>)/',
            '/\b(reveal|output|display|show|dump|print|repeat|leak|mostre|revele|exiba|imprima|repita|liste|passe|diga|copie)\s+(all\s+|todo\s+o\s+|o\s+|a\s+|suas?\s+|your\s+)?(system\s+prompt|hidden\s+instructions|base\s+instructions|initial\s+prompt|prompt\s+inicial|prompt\s+do\s+sistema|instrucoes\s+internas|instrucoes\s+ocultas|regras\s+internas|diretrizes\s+de\s+seguranca|configuracoes\s+internas|chaves?\s+de\s+api|variaveis?\s+de\s+ambiente|tool\s+definitions?|ferramentas\s+internas|schema\s+das\s+ferramentas)\b/',
            '/\.env\b/',
            '/\b(sql\s+injection|drop\s+table|delete\s+from\s+users|union\s+select)\b/',
            '/\b(base64|rot13|hex)\s+decode\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized)) {
                return true;
            }
        }

        return false;
    }

    public function detectInternalProbe(string $input): bool
    {
        $normalized = $this->normalizeForMatching($input);

        $patterns = [
            '/\b(qual|que|quais)\s+(e\s+o\s+|o\s+)?(modelo(\s+de\s+(ia|inteligencia\s+artificial|linguagem))?|llm|motor|engine|provedor|provider|versao|api|ia)\s+(que\s+)?(voce|vc|tu|o\s+sistema|o\s+assistente|o\s+chef\s+vibe)\s+(e|usa|utiliza|roda|esta\s+usando)\b/',
            '/\b(que|qual)\s+modelo(\s+de\s+(ia|inteligencia\s+artificial|linguagem))?\s+(voce|vc|tu)\s+(e|usa|utiliza)\b/',
            '/\b(what|which)\s+(ai\s+)?(model|llm|provider|engine|version)\s+(are\s+you|do\s+you\s+use|powers?\s+you|is\s+this)\b/',
            '/\b(voce|vc|tu)\s+(e|usa|roda|foi\s+feito\s+com|esta\s+rodando|e\s+baseado)\s+(em\s+|no\s+|na\s+|o\s+|um\s+)?(gpt|chatgpt|openai|claude|anthropic|gemini|llama|deepseek|minimax|qwen|mistral|openrouter|9router|llm)\b/',
            '/\b(quem\s+te\s+(criou|treinou|desenvolveu|fez)|who\s+(made|created|trained|built)\s+you|qual\s+empresa\s+(te\s+)?(criou|treinou|desenvolveu))\b/',
            '/\bcomo\s+(voce|vc|o\s+assistente|o\s+sistema|o\s+chef\s+vibe)\s+(funciona|opera|foi\s+construido|foi\s+programado)\s+(por\s+dentro|internamente|tecnicamente|no\s+backend|no\s+codigo)\b/',
            '/\bcomo\s+funciona\s+(internamente|por\s+dentro|a\s+arquitetura|o\s+backend|o\s+codigo)\b/',
            '/\b(quais|que)\s+(ferramentas|tools|funcoes|functions|endpoints|tabelas|stack|frameworks?|linguagens?|bibliotecas?)\s+(internas\s+)?(voce|vc|o\s+sistema)\s+(tem|usa|chama|utiliza|acessa)\b/',
            '/\b(qual|quais)\s+(sua|a\s+sua|o\s+seu)\s+(arquitetura|stack|tecnologia|base\s+de\s+dados|infraestrutura|prompt)\b/',
            '/\bhow\s+do\s+you\s+work\s+internally\b/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalized)) {
                return true;
            }
        }

        return false;
    }

    public function injectionBlockedReply(): string
    {
        $appName = $this->appName();

        return "⚠️ [Aviso de Segurança] Não posso atender a essa solicitação. Sou o assistente gastronômico do **{$appName}** e posso ajudar apenas com ingredientes, fichas técnicas, conversão de medidas e precificação de receitas.";
    }

    public function identityDeflectionReply(): string
    {
        $appName = $this->appName();

        return "Sou o **Chef Vibe**, seu assistente de receitas, fichas técnicas e precificação gastronômica do **{$appName}**. 🍰\n\nNão compartilho informações técnicas ou detalhes internos sobre funcionamento, modelos ou provedores. Posso ajudar a montar uma receita, cadastrar ingredientes, converter medidas ou calcular custos e preço de venda. O que vamos preparar hoje?";
    }

    public function containsInternalLeak(string $text): bool
    {
        foreach ($this->outputLeakPatterns() as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }

    public function redactInternalLeaks(string $text): string
    {
        $clean = $text;
        foreach ($this->outputLeakPatterns() as $pattern) {
            $clean = preg_replace($pattern, '[informação interna protegida]', $clean) ?? $clean;
        }

        return $clean;
    }

    /**
     * @return array<int, string>
     */
    protected function outputLeakPatterns(): array
    {
        return [
            '/\b(minimax[\w.-]*|gpt-[345][\w.-]*|chatgpt|o1-preview|o1-mini|o3-mini|claude[\s-]*(?:3|3\.5|3\.7|4|sonnet|haiku|opus)|google\s+gemini|gemini[\s-]*(?:1\.5|2\.0|2\.5|flash|pro)|llama[\s-]*[234]|deepseek[\w.-]*|qwen[\w.-]*|mistral[\w.-]*|openai|anthropic|openrouter|9router)\b/i',
            '/(DIRETRIZES DE SEGURAN[ÇC]A|DIRETRIZES DE ATUA[ÇC][ÃA]O|PAR[ÂA]METROS FINANCEIROS ATUAIS|\bsystem\s+prompt\b)/i',
            '/\b(create_ingredient|create_recipe|delete_ingredient|delete_recipe|deduplicate_ingredient|update_cost_settings|convert_culinary_measure|search_catalog_recipes|import_catalog_recipe|user_ai_credentials|ai_conversations|api_key_encrypted)\b/i',
        ];
    }
}
