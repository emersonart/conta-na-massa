<?php

namespace App\Services;

use App\Models\CatalogRecipe;
use App\Models\User;
use App\Services\AiProviders\AiProviderInterface;
use App\Services\CatalogSources\SafeUrlValidator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class CatalogTranslationService
{
    public const SUPPORTED_LOCALES = [
        'pt-BR' => 'Português (BR)',
        'en' => 'Inglês',
        'es' => 'Espanhol',
    ];

    /**
     * Curated EN -> PT-BR culinary glossary to ensure authentic Brazilian pantry matching.
     */
    private const CULINARY_GLOSSARY = [
        'all-purpose flour' => 'Farinha de trigo',
        'plain flour' => 'Farinha de trigo',
        'self-raising flour' => 'Farinha de trigo com fermento',
        'cake flour' => 'Farinha de trigo para bolos',
        'flour' => 'Farinha de trigo',
        'baking powder' => 'Fermento em pó',
        'baking soda' => 'Bicarbonato de sódio',
        'bicarbonate of soda' => 'Bicarbonato de sódio',
        'unsalted butter' => 'Manteiga sem sal',
        'salted butter' => 'Manteiga com sal',
        'butter' => 'Manteiga',
        'margarine' => 'Margarina',
        'granulated sugar' => 'Açúcar refinado',
        'caster sugar' => 'Açúcar refinado',
        'white sugar' => 'Açúcar refinado',
        'brown sugar' => 'Açúcar mascavo',
        'dark brown sugar' => 'Açúcar mascavo escuro',
        'light brown sugar' => 'Açúcar mascavo claro',
        'powdered sugar' => 'Açúcar de confeiteiro',
        'icing sugar' => 'Açúcar de confeiteiro',
        'confectioners sugar' => 'Açúcar de confeiteiro',
        'sugar' => 'Açúcar',
        'condensed milk' => 'Leite condensado',
        'sweetened condensed milk' => 'Leite condensado',
        'evaporated milk' => 'Leite evaporado',
        'whole milk' => 'Leite integral',
        'milk' => 'Leite',
        'heavy cream' => 'Creme de leite fresco',
        'double cream' => 'Creme de leite fresco',
        'whipping cream' => 'Creme de leite para bater',
        'sour cream' => 'Creme azedo',
        'cream cheese' => 'Cream cheese',
        'egg' => 'Ovo',
        'eggs' => 'Ovos',
        'egg yolk' => 'Gema de ovo',
        'egg yolks' => 'Gemas de ovo',
        'egg white' => 'Clara de ovo',
        'egg whites' => 'Claras de ovo',
        'salt' => 'Sal',
        'sea salt' => 'Sal marinho',
        'vanilla extract' => 'Extrato de baunilha',
        'vanilla essence' => 'Essência de baunilha',
        'cocoa powder' => 'Cacau em pó',
        'dark chocolate' => 'Chocolate meio amargo',
        'milk chocolate' => 'Chocolate ao leite',
        'chocolate chips' => 'Gotas de chocolate',
        'vegetable oil' => 'Óleo vegetal',
        'sunflower oil' => 'Óleo de girassol',
        'olive oil' => 'Azeite de oliva',
        'oil' => 'Óleo',
        'water' => 'Água',
        'boiling water' => 'Água fervente',
        'warm water' => 'Água morna',
        'cornstarch' => 'Amido de milho',
        'cornflour' => 'Amido de milho',
        'cinnamon' => 'Canela em pó',
        'honey' => 'Mel',
        'cream corn' => 'Milho cremoso',
        'crushed peanuts' => 'Amendoim triturado',
        'peanuts' => 'Amendoim',
        'oats' => 'Aveia',
        'rolled oats' => 'Aveia em flocos',
        'coconut' => 'Coco',
        'desiccated coconut' => 'Coco ralado seco',
        'lemon juice' => 'Suco de limão',
        'orange juice' => 'Suco de laranja',
        'yeast' => 'Fermento biológico',
        'dry yeast' => 'Fermento biológico seco',
    ];

    public function __construct(
        protected ?AiProviderInterface $aiProvider = null
    ) {}

    public function normalizeLocale(?string $locale): string
    {
        $clean = strtolower(trim((string) $locale));
        if ($clean === '' || str_starts_with($clean, 'pt')) {
            return 'pt-BR';
        }
        if (str_starts_with($clean, 'en')) {
            return 'en';
        }
        if (str_starts_with($clean, 'es')) {
            return 'es';
        }

        return substr($clean, 0, 10);
    }

    public function hasTranslationProvider(?User $user = null): bool
    {
        return $this->hasConfiguredAiProvider($user) || $this->hasLibreTranslate();
    }

    /**
     * Translate a catalog recipe to targetLocale without mutating the original fields.
     *
     * @return array{status: string, locale: string, translator?: string, recipe: CatalogRecipe}
     */
    public function translate(
        CatalogRecipe $recipe,
        string $targetLocale = 'pt-BR',
        bool $force = false,
        ?User $user = null
    ): array {
        $locale = $this->normalizeLocale($targetLocale);
        $originalLang = $this->normalizeLocale($recipe->language ?? 'pt-BR');

        if ($originalLang === $locale) {
            return [
                'status' => 'already_in_target_language',
                'locale' => $locale,
                'recipe' => $recipe,
            ];
        }

        $existingTranslations = is_array($recipe->translations) ? $recipe->translations : [];
        if (!$force && isset($existingTranslations[$locale]) && is_array($existingTranslations[$locale])) {
            return [
                'status' => 'cached',
                'locale' => $locale,
                'translator' => $existingTranslations[$locale]['translator'] ?? 'cached',
                'recipe' => $recipe,
            ];
        }

        $translatedPayload = null;
        $translatorUsed = null;
        $lastError = null;

        // 1. Primary path: user BYOK AI credential or configured system AI provider
        if ($this->hasConfiguredAiProvider($user)) {
            try {
                $translatedPayload = $this->translateWithAi($recipe, $originalLang, $locale, $user);
                $translatorUsed = 'ai';
            } catch (Throwable $e) {
                $lastError = AiErrorMessage::fromThrowable($e);
                Log::warning('CatalogTranslationService: falha ao traduzir via IA', [
                    'recipe_id' => $recipe->id,
                    'locale' => $locale,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // 2. Fallback path: LibreTranslate + culinary glossary
        if ($translatedPayload === null && $this->hasLibreTranslate()) {
            try {
                $translatedPayload = $this->translateWithLibreTranslate($recipe, $originalLang, $locale);
                $translatorUsed = 'libretranslate';
            } catch (Throwable $e) {
                $lastError = $e->getMessage();
                Log::warning('CatalogTranslationService: falha ao traduzir via LibreTranslate', [
                    'recipe_id' => $recipe->id,
                    'locale' => $locale,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($translatedPayload === null) {
            if ($lastError !== null) {
                throw new RuntimeException($lastError);
            }
            throw new RuntimeException('Nenhum provedor de tradução configurado. Configure suas credenciais de IA no Modo Vibe ou LIBRETRANSLATE_URL no .env.');
        }

        $translatedPayload['translated_at'] = now()->toISOString();
        $translatedPayload['translator'] = $translatorUsed;

        $existingTranslations[$locale] = $translatedPayload;
        $recipe->translations = $existingTranslations;
        $recipe->save();

        return [
            'status' => 'translated',
            'locale' => $locale,
            'translator' => $translatorUsed,
            'recipe' => $recipe->fresh() ?? $recipe,
        ];
    }

    /**
     * Resolve localized recipe fields while preserving access to the original values.
     */
    public function resolveLocalized(CatalogRecipe $recipe, ?string $locale = 'pt-BR', bool $preferOriginal = false): array
    {
        $originalLang = $this->normalizeLocale($recipe->language ?? 'pt-BR');
        $targetLocale = $this->normalizeLocale($locale);
        $translations = is_array($recipe->translations) ? $recipe->translations : [];
        $availableTranslations = array_keys($translations);

        $translation = (!$preferOriginal && $targetLocale !== $originalLang && isset($translations[$targetLocale]) && is_array($translations[$targetLocale]))
            ? $translations[$targetLocale]
            : null;

        $isTranslated = $translation !== null;
        $displayLanguage = $isTranslated ? $targetLocale : $originalLang;

        $translatedIngMap = [];
        if ($translation !== null && is_array($translation['ingredients'] ?? null)) {
            foreach ($translation['ingredients'] as $item) {
                if (!empty($item['original_name']) && !empty($item['name'])) {
                    $key = mb_strtolower(trim((string) $item['original_name']), 'UTF-8');
                    $translatedIngMap[$key] = trim((string) $item['name']);
                }
            }
        }

        $ingredients = [];
        foreach ($recipe->ingredients ?? [] as $ing) {
            $origName = (string) ($ing['name'] ?? '');
            $lookup = mb_strtolower(trim($origName), 'UTF-8');
            $localizedName = $isTranslated
                ? ($translatedIngMap[$lookup] ?? $this->glossaryTranslate($origName, $targetLocale) ?? $origName)
                : $origName;

            $ingredients[] = array_merge($ing, [
                'name' => $localizedName,
                'original_name' => $origName,
            ]);
        }

        return [
            'title' => $isTranslated && !empty($translation['title']) ? (string) $translation['title'] : $recipe->title,
            'description' => $isTranslated && array_key_exists('description', $translation) && $translation['description'] !== null
                ? (string) $translation['description']
                : $recipe->description,
            'instructions' => $isTranslated && !empty($translation['instructions'])
                ? (string) $translation['instructions']
                : $recipe->instructions,
            'vibe_tags' => $isTranslated && !empty($translation['vibe_tags']) && is_array($translation['vibe_tags'])
                ? $translation['vibe_tags']
                : ($recipe->vibe_tags ?? []),
            'ingredients' => $ingredients,
            'language' => $originalLang,
            'display_language' => $displayLanguage,
            'is_translated' => $isTranslated,
            'available_translations' => $availableTranslations,
            'has_requested_translation' => $originalLang === $targetLocale || isset($translations[$targetLocale]),
        ];
    }

    private function translateWithAi(CatalogRecipe $recipe, string $sourceLang, string $targetLocale, ?User $user = null): array
    {
        $provider = $this->resolveAiProvider($user);
        $targetName = self::SUPPORTED_LOCALES[$targetLocale] ?? $targetLocale;

        $ingredientNames = array_values(array_filter(array_map(
            fn ($ing) => trim((string) ($ing['name'] ?? '')),
            $recipe->ingredients ?? []
        )));

        $inputPayload = json_encode([
            'title' => $recipe->title,
            'description' => $recipe->description,
            'instructions' => $recipe->instructions,
            'vibe_tags' => $recipe->vibe_tags ?? [],
            'ingredients' => $ingredientNames,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $systemPrompt = <<<PROMPT
Você é um tradutor culinário profissional. Traduza receitas de {$sourceLang} para {$targetName} ({$targetLocale}) usando termos autênticos de confeitaria/culinária no idioma de destino (ex: em pt-BR use "Farinha de trigo" para "Flour", "Fermento em pó" para "Baking Powder", "Creme de leite fresco" para "Heavy Cream").
Retorne EXCLUSIVAMENTE um JSON válido, sem texto extra ou markdown, exatamente no formato:
{
  "title": "string",
  "description": "string|null",
  "instructions": "string",
  "vibe_tags": ["string"],
  "ingredients": [{"original_name": "string", "name": "string"}]
}
PROMPT;

        $response = $provider->generateResponse($systemPrompt, [
            ['role' => 'user', 'content' => $inputPayload ?: '{}'],
        ]);

        $rawReply = trim((string) ($response['reply'] ?? ''));
        $decoded = $this->decodeJsonReply($rawReply);

        if (!is_array($decoded) || empty($decoded['title']) || empty($decoded['instructions'])) {
            throw new RuntimeException('Resposta da IA não retornou JSON válido de tradução.');
        }

        $mappedIngredients = [];
        $aiIngByOrig = [];
        foreach ($decoded['ingredients'] ?? [] as $item) {
            if (!empty($item['original_name']) && !empty($item['name'])) {
                $aiIngByOrig[mb_strtolower(trim((string) $item['original_name']), 'UTF-8')] = trim((string) $item['name']);
            }
        }

        foreach ($ingredientNames as $origName) {
            $key = mb_strtolower($origName, 'UTF-8');
            $mappedIngredients[] = [
                'original_name' => $origName,
                'name' => $aiIngByOrig[$key] ?? $this->glossaryTranslate($origName, $targetLocale) ?? $origName,
            ];
        }

        return [
            'title' => trim((string) $decoded['title']),
            'description' => isset($decoded['description']) && $decoded['description'] !== null
                ? trim((string) $decoded['description'])
                : $recipe->description,
            'instructions' => trim((string) $decoded['instructions']),
            'vibe_tags' => is_array($decoded['vibe_tags'] ?? null)
                ? array_values(array_filter(array_map(fn ($t) => mb_strtolower(trim((string) $t), 'UTF-8'), $decoded['vibe_tags'])))
                : ($recipe->vibe_tags ?? []),
            'ingredients' => $mappedIngredients,
        ];
    }

    private function translateWithLibreTranslate(CatalogRecipe $recipe, string $sourceLang, string $targetLocale): array
    {
        $baseUrl = rtrim(SafeUrlValidator::validate((string) config('services.recipe_catalog.libretranslate_url')), '/');
        $apiKey = config('services.recipe_catalog.libretranslate_api_key');

        $sourceCode = $this->toLibreCode($sourceLang);
        $targetCode = $this->toLibreCode($targetLocale);

        $translateText = function (string $text) use ($baseUrl, $apiKey, $sourceCode, $targetCode): string {
            if (trim($text) === '') {
                return '';
            }

            $payload = [
                'q' => $text,
                'source' => $sourceCode,
                'target' => $targetCode,
                'format' => 'text',
            ];
            if (!empty($apiKey)) {
                $payload['api_key'] = $apiKey;
            }

            $resp = Http::timeout(20)->acceptJson()->post("{$baseUrl}/translate", $payload);
            if (!$resp->successful()) {
                throw new RuntimeException("LibreTranslate retornou HTTP {$resp->status()}.");
            }

            $translated = $resp->json('translatedText');
            if (!is_string($translated) || trim($translated) === '') {
                throw new RuntimeException('LibreTranslate retornou resposta vazia.');
            }

            return trim($translated);
        };

        $title = $translateText($recipe->title);
        $description = !empty($recipe->description) ? $translateText((string) $recipe->description) : null;
        $instructions = $translateText($recipe->instructions);

        $mappedIngredients = [];
        foreach ($recipe->ingredients ?? [] as $ing) {
            $origName = trim((string) ($ing['name'] ?? ''));
            if ($origName === '') {
                continue;
            }

            $glossaryHit = $this->glossaryTranslate($origName, $targetLocale);
            $mappedIngredients[] = [
                'original_name' => $origName,
                'name' => $glossaryHit ?? $translateText($origName),
            ];
        }

        return [
            'title' => $title,
            'description' => $description,
            'instructions' => $instructions,
            'vibe_tags' => $recipe->vibe_tags ?? [],
            'ingredients' => $mappedIngredients,
        ];
    }

    private function glossaryTranslate(string $ingredientName, string $targetLocale): ?string
    {
        if ($targetLocale !== 'pt-BR') {
            return null;
        }

        $key = mb_strtolower(trim($ingredientName), 'UTF-8');

        return self::CULINARY_GLOSSARY[$key] ?? null;
    }

    private function decodeJsonReply(string $raw): ?array
    {
        $clean = trim($raw);
        if (preg_match('/```(?:json)?\s*(.*?)\s*```/is', $clean, $m)) {
            $clean = trim($m[1]);
        }

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/\{.*\}/s', $clean, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function toLibreCode(string $locale): string
    {
        if (str_starts_with(strtolower($locale), 'pt')) {
            return 'pt';
        }

        return strtolower(explode('-', $locale)[0]);
    }

    private function hasUserAiCredential(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $credential = $user->aiCredential()->first();

        return $credential !== null && $credential->is_active && $credential->hasApiKey();
    }

    private function hasConfiguredAiProvider(?User $user = null): bool
    {
        if ($this->aiProvider !== null || app()->bound(AiProviderInterface::class)) {
            return true;
        }

        if ($this->hasUserAiCredential($user)) {
            return true;
        }

        $providerName = strtolower(trim((string) config('services.ai.provider', env('AI_PROVIDER', 'openai'))));

        return match ($providerName) {
            'anthropic', 'claude' => filled(config('services.ai.anthropic.key', env('ANTHROPIC_API_KEY'))),
            'gemini', 'google' => filled(config('services.ai.gemini.key', env('GEMINI_API_KEY'))),
            'openrouter' => filled(config('services.ai.openrouter.key', env('OPENROUTER_API_KEY'))),
            default => filled(config('services.ai.openai.key', env('OPENAI_API_KEY'))),
        };
    }

    private function hasLibreTranslate(): bool
    {
        return filled(config('services.recipe_catalog.libretranslate_url'));
    }

    private function resolveAiProvider(?User $user = null): AiProviderInterface
    {
        if ($this->aiProvider !== null) {
            return $this->aiProvider;
        }

        if (app()->bound(AiProviderInterface::class)) {
            return app(AiProviderInterface::class);
        }

        if ($this->hasUserAiCredential($user)) {
            return AiProviderFactory::forUser($user);
        }

        return AiProviderFactory::make();
    }
}
