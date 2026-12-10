# 🥐 Conta na Massa

<div align="center">

[![License: MIT](https://img.shields.io/badge/License-MIT-orange.svg)](https://opensource.org/licenses/MIT)
[![Laravel](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19.x-blue.svg)](https://react.dev)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-blue.svg)](https://www.postgresql.org)
[![TailwindCSS](https://img.shields.io/badge/TailwindCSS-v4-38bdf8.svg)](https://tailwindcss.com)

**Sistema Open Source de Gestão de Custos e Precificação Inteligente para Confeitaria & Panificação com Modo Vibe (IA).**

[Funcionalidades](#-funcionalidades) •
[Modo Vibe (IA)](#-modo-vibe--ia-culinária) •
[Catálogo & Sincronização](#-catálogo-de-receitas--sincronização-catalogsync) •
[Instalação](#-instalação-e-execução) •
[Créditos](#-fontes-de-receitas-créditos--agradecimentos) •
[Licença](#-licença)

</div>

---

## 🎯 Por que o Conta na Massa existe?

Na gastronomia e confeitaria artesanal, o maior vilão da lucratividade é a **precificação empírica** (o famoso "multiplicar o ingrediente por 3"). Esse método ignora:
1. O tempo de mão de obra dedicado na cozinha.
2. Custos fixos invisíveis (gás, energia do forno, água, embalagens e detergente).
3. Frações exatas de ingredientes (ex: usar 250g de um pacote de 1kg comprado a R$ 6,50).

O **Conta na Massa** resolve isso automaticamente através de **fichas técnicas precisas**, cálculos de ponto de equilíbrio e um assistente de IA especialista com guardrails rigorosos de segurança.

---

## ✨ Funcionalidades

### 🌐 Landing Page Pública & Simulador Interativo
- Apresentação pública em `/` com acesso direto para criação de conta (`/login?mode=register`) e login.
- **Simulador de ficha técnica** com receitas ilustrativas (bolo de cenoura, marmita de frango e cento de coxinhas) e recálculo instantâneo de custo por porção, lucro e preço de venda.

### 🌾 Despensa de Ingredientes
- Cadastro ágil com o valor da embalagem de compra.
- Armazenamento padronizado em unidades base no banco (`g`, `ml`, `un`) com conversão inteligente na interface (`kg`, `L`).
- Cálculo automático do custo fracionado por grama, mililitro ou unidade.

### 🥐 Fichas Técnicas de Receitas & Medidas Caseiras
- Adição dinâmica de múltiplos insumos com suporte a **medidas caseiras brasileiras** (`xícara`, `colher de sopa`, `colher de chá`, `lata`, `caixa`, `pacote`, `kg`, `L`) convertidas automaticamente para a unidade base (`g`, `ml`, `un`) com **exibição dupla** (`240 g (≈ 2 xícaras)`).
- Cálculo automático de rendimento e custo de produção por porção.
- Escalonador de fornadas interativo (multiplica receitas para 1x, 2x, 5x ou 10x instantaneamente, escalando tanto o peso quanto a medida caseira).
- Visualização gráfica de proporções (Ingredientes vs Mão de Obra vs Custos Fixos vs Lucro Líquido).

### 📚 Catálogo de Receitas & Sincronização (`catalog:sync`)
- Catálogo compartilhado (`catalog_recipes`) populado por seed JSON curado (`CatalogRecipeSeeder`) com 30 receitas brasileiras, `vibe_tags` e medidas duplas.
- Busca por título, categoria, ingrediente, tempo máximo e tags de vibe diretamente em `/catalog`, com cruzamento automático com a despensa e importação em 1 clique para ficha técnica.
- Pipeline extensível via `php artisan catalog:sync` com suporte às principais fontes abertas (`local`, `remote-json`, `cooklang`, `wikilivros`, `afrodite`, `themealdb`) e `php artisan catalog:import-url` (Schema.org JSON-LD), com validação anti-SSRF e deduplicação idempotente por `content_hash`.
- Quer apontar **outra URL ou formato customizado**? Consulte o guia completo de formatos, schemas e regras de segurança em [docs/RECIPE_CATALOG_SOURCES.md](docs/RECIPE_CATALOG_SOURCES.md).

```bash
cd backend

# 1. Seed curado local (30 receitas calibradas de confeitaria/panificação BR)
php artisan db:seed --class=CatalogRecipeSeeder
php artisan catalog:sync --source=local --dry-run

# 2. Wikilivros PT-BR (API oficial MediaWiki — CC BY-SA 4.0)
php artisan catalog:sync --source=wikilivros --category="Bolos" --limit=15
php artisan catalog:sync --source=wikilivros --category="Doces" --limit=15

# 3. Base comunitária Afrodite.json (GitHub — com filtro temático padrão)
php artisan catalog:sync --source=afrodite --limit=20

# 4. TheMealDB (API pública gratuita — sobremesas internacionais, opcionalmente traduzindo na importação)
php artisan catalog:sync --source=themealdb --category="Dessert" --limit=15 --translate=pt-BR

# Traduzir em lote receitas já importadas de outro idioma (mantendo o texto original)
php artisan catalog:translate --to=pt-BR --source=themealdb

# 5. JSON remoto próprio, arquivos Cooklang (.cook) ou URL pública Schema.org JSON-LD
php artisan catalog:sync --source=remote-json --url="https://seu-repo.com/catalog_recipes.json"
php artisan catalog:sync --source=cooklang --path="/caminho/para/receitas-cook"
php artisan catalog:import-url "https://site-publico.com/receita" --category="Bolos Caseiros"
```

### 📊 Simulador de Canais de Venda
- **Venda Direta / Balcão**: Lucro líquido integral.
- **Aplicativos de Delivery (iFood/Rappi)**: Repasse de taxa para preservar sua margem.
- **Atacado / Revenda**: Cálculo de preço mínimo com desconto para pedidos em volume.

---

## 👨‍🍳 Modo Vibe — IA Culinária

O Modo Vibe permite conversar em linguagem natural com o **Chef Vibe**, uma IA treinada para o segmento gastronômico que:
- Registra ingredientes e receitas automaticamente no banco de dados (aceitando medidas informais como *"2 xícaras"* ou *"meia lata"*).
- Busca receitas no catálogo oficial por vibe, ingrediente ou tempo e exibe cards clicáveis para importação direta.
- Calcula custos de pratos descritos em texto exibindo peso/volume e medida caseira.
- Sugere preços justos de venda com base nas suas preferências.
- **Memória de Perfil (30 Dias)**: Memoriza hábitos, especialidades e preferências culinárias do confeiteiro ao longo do tempo.

### 🛡️ Guardrails e Defesa contra Prompt Injection
Por ser um projeto open source, o sistema possui um pipeline de segurança em 8 camadas para impedir injeção de prompt:
1. Sanitização estrita de entrada (strip tags, normalização unicode).
2. Detector de heurísticas contra tentativas de bypass (`ignore previous instructions`, `act as system`, `dump prompt`).
3. System prompt imutável e hardcoded.
4. Input do usuário alocado exclusivamente na role `user`.
5. Validação obrigatória de schema JSON em structured outputs.
6. Rate limiting ativo por minuto e limite de tokens por requisição.

### 🔌 Suporte Multi-Provider de IA
Configure seu provedor preferido no `.env` via chave master `AI_PROVIDER`:
- **OpenAI** (Padrão — `OPENAI_API_KEY`, `OPENAI_BASE_URL` customizável)
- **Anthropic Claude** (`ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL`)
- **Google Gemini** (`GEMINI_API_KEY`, `GEMINI_MODEL`)
- **OpenRouter** (`OPENROUTER_API_KEY`, `OPENROUTER_BASE_URL`)

---

## 🔒 Segurança & Isolamento de Dados

- **Isolamento Total (3 Camadas)**:
  1. *Aplicação*: Toda consulta Eloquent filtra estritamente por `user_id = auth()->id()`.
  2. *Laravel Policies*: Verificação de permissões em todas as ações de CRUD.
  3. *PostgreSQL Row-Level Security (RLS)*: Políticas ativas no banco de dados.
- **Chaves Primárias UUID**: Nenhum ID sequencial incremental é exposto nas APIs.
- **Zero Secrets Expostos**: O arquivo `.env` é estritamente ignorado no git. O repositório conta com secret scanning no CI.
- **Autenticação Sanctum**: Tokens seguros e proteção CSRF nativa.

---

## 🎨 Paleta de Cores e Design Gastronômico

Desenvolvido especialmente para ser utilizado com facilidade no ambiente de cozinha (telas móveis, botões touch grandes):
- **Laranja Queimado (`#E85D04`) & Mostarda (`#F4A261`)**: Ação, apetite e destaques.
- **Verde Sálvia & Esmeralda (`#2D6A4F`)**: Lucro líquido, frescor e indicadores financeiros.
- **Tons de Trigo & Farinha (`#FDFBF7` / `#F8F6F0`)**: Fundo quente que reduz o cansaço visual.
- **Tipografia Numérica Tabular**: Fontes `Inter` e `Poppins` com alinhamento tabular (`tnum`) para leitura precisa de decimais e gramas.

---

## 📂 Estrutura do Projeto

O **Conta na Massa** é construído como um monólito integrado moderno (*Single-Origin*). O frontend SPA (React 19 + TypeScript + Vite + Tailwind CSS v4) está hospedado diretamente dentro de `backend/resources/js`, sendo servido de forma unificada pelo Laravel através do Vite:

```text
conta-na-massa/
├── .github/                 # Templates de Issues, PRs e Dependabot
├── backend/
│   ├── app/                 # Models, Controllers, Services e IA Guardrails
│   ├── resources/
│   │   ├── js/              # Frontend SPA (React 19, TypeScript, Zustand, Tailwind v4)
│   │   │   ├── api/         # Cliente Axios e interceptors
│   │   │   ├── components/  # Componentes reutilizáveis (UI, Layout, Landing e Privacidade)
│   │   │   ├── pages/       # Páginas (Landing, Auth, Dashboard, Despensa, Receitas, Modo Vibe, Conta)
│   │   │   └── stores/      # Gerenciamento de estado global com Zustand
│   │   └── views/           # Blade host da SPA e templates de e-mail
│   ├── routes/              # Rotas web (catch-all SPA) e API RESTful (/api/v1)
│   └── vite.config.ts       # Configuração do Vite com plugin Laravel e React
├── docker/                  # Configurações de contêineres Docker
└── docs/                    # Documentação detalhada (Arquitetura, API, Segurança)
```

---

## 🚀 Instalação e Execução

### Opção 1: Via Docker Compose (Recomendado)

```bash
# 1. Clone o repositório
git clone https://github.com/emersonart/conta-na-massa.git
cd conta-na-massa

# 2. Configure o ambiente
cp .env.example .env
cp backend/.env.example backend/.env
# Opcional: se alguma porta já estiver ocupada no host (ex.: 8000), ajuste APP_PORT,
# POSTGRES_PORT, MAILPIT_UI_PORT ou MAILPIT_SMTP_PORT no .env da raiz.

# 3. Suba todos os contêineres (PostgreSQL 16 + Laravel 13 & React 19 + Mailpit)
docker compose up -d

# 4. Execute as migrações e popule o catálogo inicial
docker compose exec backend php artisan migrate
docker compose exec backend php artisan db:seed --class=CatalogRecipeSeeder
```

Acesse:
- **Aplicação Completa (Frontend SPA & API)**: `http://localhost:8000`
- **Mailpit (Emails locais)**: `http://localhost:8025`

---

### Opção 2: Desenvolvimento Local

#### Requisitos
- PHP 8.3+ com extensões `pdo_pgsql` ou `sqlite`
- Composer 2.8+
- Node.js 22+ e npm

```bash
cd backend

# Instale as dependências PHP e Node.js
composer install
npm install

# Configure o ambiente e banco de dados
cp .env.example .env
php artisan key:generate
php artisan migrate

# Em um terminal (API Laravel):
php artisan serve

# Em outro terminal (Vite Dev Server com HMR para React 19):
npm run dev
```

Acesse a aplicação em `http://localhost:8000`.

---

## 🧪 Testes Automatizados

O projeto possui suíte completa de testes automatizados:

```bash
# Executar todos os testes backend
cd backend
php artisan test

# Build e verificação de tipagem do frontend (React 19 + TypeScript)
cd backend
npm run typecheck
npm run build
```

---

## 📚 Documentação

- 📖 [Arquitetura e Decisões Técnicas (ADRs)](docs/ARCHITECTURE.md)
- 📚 [Fontes de Receitas, URLs Customizadas e Padrões Suportados](docs/RECIPE_CATALOG_SOURCES.md)
- 🔌 [Especificação da API RESTful](docs/API.md)
- 🛡️ [Política de Segurança e Reporte](docs/SECURITY.md)
- 🤝 [Guia de Contribuição](docs/CONTRIBUTING.md)
- 💬 [Código de Conduta](CODE_OF_CONDUCT.md)
- 📜 [Changelog e Versões](CHANGELOG.md)

---

## 🙏 Fontes de Receitas, Créditos & Agradecimentos

O **Conta na Massa** apoia a cultura de dados abertos e agradece às comunidades e projetos que tornam a catalogação culinária acessível:

- **[Wikilivros — Livro de Receitas (Wikimedia PT-BR)](https://pt.wikibooks.org/wiki/Livro_de_receitas)**: Acervo colaborativo em português consumido via API oficial do MediaWiki (`--source=wikilivros`). Todo conteúdo sincronizado dessa fonte é atribuído sob a licença **Creative Commons Atribuição-CompartilhaIgual 4.0 (CC BY-SA 4.0)**, preservando `source_url` e `license` em cada registro.
- **[Afrodite.json (`adrianosferreira/afrodite.json`)](https://github.com/adrianosferreira/afrodite.json)**: Base comunitária aberta de receitas em português no GitHub, utilizada opcionalmente via `--source=afrodite` com filtro temático (`--filter=`) para confeitaria, panificação e salgados. Recomendamos revisão editorial das fichas antes da publicação em catálogos próprios.
- **[TheMealDB](https://www.themealdb.com/)**: Agradecimento pela API JSON aberta e gratuita de receitas internacionais (`--source=themealdb`). Para uso em produção ou alto volume, considere apoiar o projeto no site oficial.
- **[Cooklang](https://cooklang.org/)**: Especificação open-source em texto puro (`.cook`) para versionamento de receitas (`--source=cooklang`).
- **[Schema.org `Recipe` (JSON-LD)](https://schema.org/Recipe)**: Padrão aberto de dados estruturados suportado por `catalog:import-url` — utilize de forma responsável, respeitando os termos de uso e créditos dos sites de origem.
- **Ecossistema Open Source**: Nosso agradecimento especial às comunidades [Laravel](https://laravel.com), [React](https://react.dev), [Tailwind CSS](https://tailwindcss.com), [PostgreSQL](https://www.postgresql.org) e [Lucide Icons](https://lucide.dev).

---

## 📄 Licença

O código-fonte do **Conta na Massa** é distribuído sob a licença **MIT** (consulte [`LICENSE`](LICENSE)). Receitas importadas de fontes externas mantêm suas respectivas licenças e atribuições originais registradas nos campos `source_url` e `license` da tabela `catalog_recipes`.
