# Changelog

Todas as alterações notáveis neste projeto serão documentadas neste arquivo.

O formato é baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/),
e este projeto adere ao [Versionamento Semântico](https://semver.org/lang/pt-BR/).

---

## [Unreleased]

### Adicionado
- Conversor de medidas caseiras brasileiras (`CulinaryMeasureConverter`) com parser de entrada informal (`"2 xícaras"`, `"meia lata"`) e exibição dupla (`g`/`ml` + medida caseira) na criação, edição, escalonamento (`1x..10x`) e Modo Vibe.
- Endpoints `/api/v1/measures/units` e `/api/v1/measures/convert`.
- Catálogo compartilhado de receitas (`catalog_recipes`) com seed JSON curado (`CatalogRecipeSeeder` com 30 receitas brasileiras), busca filtrada por vibe/ingrediente/tempo e importação em 1 clique (`/api/v1/catalog/recipes`).
- Integração do catálogo ao Chef Vibe (`search_catalog_recipes`, `import_catalog_recipe` e `convert_culinary_measure`) com cards interativos no chat.
- Pipeline de sincronização externa (`php artisan catalog:sync` e `php artisan catalog:import-url`) com adaptadores para JSON local/remoto, Cooklang (`.cook`), Wikilivros PT-BR (MediaWiki API), Afrodite.json (GitHub), TheMealDB e Schema.org JSON-LD, protegido por `SafeUrlValidator` contra SSRF.
- Tradução híbrida multi-idioma (`CatalogTranslationService` + `php artisan catalog:translate` + `--translate=pt-BR` + botão sob demanda em `/catalog`) preservando os dados originais intactos e adicionando filtros por idioma original e fonte de origem no catálogo.
- Estrutura inicial do projeto Full Stack Open Source (Laravel 13 + React 19 + PostgreSQL 16).
- Camada de isolamento de dados com UUIDs, Laravel Policies e PostgreSQL Row-Level Security (RLS).
- Módulo de autenticação segura via Laravel Sanctum (registro, login, logout, me).
- Módulo de gerenciamento de ingredientes com conversão de unidades (g, ml, un) e custo unitário.
- Módulo de receitas com cálculo automático de custos de produção e porção.
- Calculadora de preço de venda e margens de lucro customizáveis (overhead, mão de obra, margem líquida).
- Modo "Vibe": Chat com IA especialista culinário e guardrails de segurança contra prompt injection.
- Suporte multi-provider de IA (OpenAI, Anthropic, Gemini, OpenRouter) configurável via `AI_PROVIDER`.
- Credenciais próprias de IA por usuário (BYOK) no Modo Vibe e em Minha Conta, com presets facilitadores (OpenRouter, OpenAI, Anthropic, Gemini, Groq, DeepSeek, Together AI) e configuração manual (`openai_compatible`, `anthropic`, `gemini`), armazenamento criptografado em repouso, mascaramento de chave, proteção anti-SSRF e teste de conexão.
- Memória de perfil de preferências culinárias com retenção de 30 dias.
- Interface React com paleta gastronômica (#E85D04 / #2D6A4F / Neutros Trigo) e tipografia numérica tabular.
- Documentação completa: README, ARCHITECTURE, API, SECURITY, CONTRIBUTING.
- Suporte a Docker e Docker Compose para desenvolvimento e deploy em produção.

## [0.2.0] - 2026-12-09

### Adicionado
- Landing page pública com simulador ilustrativo de custos e links de cadastro.

### Modificado
- Seletor de receitas do simulador com acabamento alinhado à identidade visual da página.

---

## [0.1.0] - 2026-08-23

### Adicionado
- Versão inicial do Conta na Massa.
