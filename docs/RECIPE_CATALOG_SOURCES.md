# Fontes de Receitas, URLs Customizadas e Padrões Suportados

Este guia detalha como alimentar e atualizar o catálogo compartilhado (`catalog_recipes`) do **Conta na Massa** utilizando **qualquer URL externa compatível**, arquivos locais ou as fontes abertas já integradas.

---

## 1. Visão Geral do Pipeline

O sistema possui dois comandos Artisan em `backend/`:

- `php artisan catalog:sync` — sincroniza lotes de receitas a partir de uma fonte estruturada (`local`, `remote-json`, `cooklang`, `wikilivros`, `afrodite`, `themealdb`).
- `php artisan catalog:import-url {url}` — importa uma única receita de qualquer página web pública que contenha marcação **Schema.org `Recipe` (JSON-LD)**.

### Idempotência, Simulação e Agendamento
- **Chave de deduplicação**: toda receita recebe um `slug` e um hash SHA-256 (`content_hash`) calculado sobre o payload normalizado.
  - Se o `slug` não existe → **cria**.
  - Se existe e `content_hash` mudou → **atualiza**.
  - Se existe e `content_hash` é igual → **pula** (`skipped`).
- **Modo simulação (`--dry-run`)**: valida download, parsing e conversão de medidas sem gravar nada no banco.
- **Agendamento automático semanal**: configurado em `backend/routes/console.php`. Para ativar, defina no `.env`:
  ```env
  RECIPE_CATALOG_SOURCE_URL="https://sua-fonte-confiavel.com/catalog_recipes.json"
  RECIPE_CATALOG_SYNC_ENABLED=true
  ```

---

## 2. Padrão 1 — JSON Customizado (URL Remota ou Arquivo Local)

Ideal se você mantém seu próprio repositório de receitas no GitHub Raw, S3, CDN ou endpoint REST próprio (`--source=remote-json` ou `--source=local`).

### Estruturas de raiz aceitas
O `RemoteJsonSource` aceita qualquer um destes três formatos na resposta JSON:
1. Array direto na raiz: `[ { ... }, { ... } ]`
2. Objeto com chave `recipes`: `{ "recipes": [ { ... } ] }`
3. Objeto com chave `data`: `{ "data": [ { ... } ] }`

### Campos da receita

| Campo | Obrigatório | Tipo | Padrão / Observação |
| :--- | :---: | :--- | :--- |
| `title` | **Sim** | `string` | Título da receita (máx. 200 caracteres). |
| `slug` | Não | `string` | Gerado via `Str::slug(title)` se omitido. Usado no `upsert`. |
| `description` | Não | `string` | Resumo comercial/culinário da receita. |
| `category` | Não | `string` | Padrão: `"Confeitaria"`. |
| `yield_quantity` | Não | `number` | Padrão: `1`. |
| `yield_unit` | Não | `string` | Padrão: `"porções"` (ex.: `"potes de 200ml"`, `"fatias"`). |
| `prep_time_minutes` | Não | `integer` | Padrão: `30`. |
| `difficulty` | Não | `string` | `"facil"`, `"medio"` (padrão `"facil"` no JSON) ou `"avancado"`. |
| `estimated_cost_tier` | Não | `string` | `"baixo"`, `"medio"` ou `"alto"` (padrão `"medio"`). |
| `vibe_tags` | Não | `string[]` | Tags usadas pela busca e pelo Chef Vibe (ex.: `["alta margem", "venda rápida"]`). |
| `ingredients` | **Sim** | `object[]` | Lista de ingredientes estruturados (ver abaixo). |
| `instructions` | Não | `string` | Passo a passo do preparo. |
| `source` | Não | `string` | Identificador da fonte (padrão: `"remote_json"` ou `"curated_json"`). |
| `source_id` | Não | `string` | ID externo na origem (padrão: `slug`). |
| `source_url` | Não | `string` | URL de crédito/atribuição (padrão: a própria URL informada). |
| `license` | Não | `string` | Padrão: `"MIT"`. |
| `is_active` | Não | `boolean` | Padrão: `true`. |

### Campos de cada ingrediente (`ingredients[]`)

| Campo | Obrigatório | Tipo | Observação |
| :--- | :---: | :--- | :--- |
| `name` | **Sim** | `string` | Nome do ingrediente (usado no cruzamento com a despensa do usuário). |
| `quantity` | **Sim** | `number` | Quantidade na unidade base (`g`, `ml` ou `un`). |
| `unit` | **Sim** | `string` | `"g"`, `"ml"` ou `"un"`. |
| `display_quantity` | Não | `number` | Quantidade na medida caseira (ex.: `2`). Se omitido, o sistema calcula automaticamente! |
| `display_unit` | Não | `string` | Unidade caseira (ex.: `"xicara"`, `"lata"`, `"colher_sopa"`). Se omitido, calcula automaticamente! |
| `suggested_package_quantity` | Não | `number` | Quantidade padrão da embalagem de compra para pré-cadastro na despensa. |
| `suggested_package_cost_brl` | Não | `number` | Preço sugerido da embalagem em R$ para estimativa inicial. |

### Exemplo JSON completo para hospedar em uma URL HTTPS

```json
{
  "recipes": [
    {
      "slug": "bolo-pote-chocolate-belga",
      "title": "Bolo no Pote de Chocolate",
      "description": "Massa úmida de cacau com brigadeiro cremoso.",
      "category": "Faça e Venda / Potes",
      "yield_quantity": 10,
      "yield_unit": "potes de 200ml",
      "prep_time_minutes": 45,
      "difficulty": "facil",
      "estimated_cost_tier": "medio",
      "vibe_tags": ["alta margem", "faça e venda", "venda rápida"],
      "license": "CC BY 4.0",
      "source_url": "https://meu-catalogo.example.com/bolo-pote",
      "ingredients": [
        {
          "name": "Leite condensado",
          "quantity": 395,
          "unit": "g",
          "display_quantity": 1,
          "display_unit": "lata",
          "suggested_package_quantity": 395,
          "suggested_package_cost_brl": 6.50
        },
        {
          "name": "Farinha de trigo",
          "quantity": 240,
          "unit": "g",
          "display_quantity": 2,
          "display_unit": "xicara",
          "suggested_package_quantity": 1000,
          "suggested_package_cost_brl": 5.50
        }
      ],
      "instructions": "1. Prepare a massa e asse a 180 °C.\n2. Monte nos potes com o brigadeiro."
    }
  ]
}
```

**Como sincronizar:**
```bash
cd backend
php artisan catalog:sync --source=remote-json --url="https://meu-catalogo.example.com/recipes.json" --dry-run
php artisan catalog:sync --source=remote-json --url="https://meu-catalogo.example.com/recipes.json"
```

---

## 3. Padrão 2 — Qualquer URL Pública com Schema.org `Recipe` (JSON-LD)

O comando `catalog:import-url` consegue importar receitas de blogs, portais culinários e sites estáticos que exponham dados estruturados no padrão [Schema.org Recipe](https://schema.org/Recipe).

### Requisitos da página
- Conter ao menos uma tag `<script type="application/ld+json">`.
- Possuir um objeto com `"@type": "Recipe"` (ou array contendo `"Recipe"`), seja na raiz do JSON-LD, dentro de um array ou aninhado em `"@graph"`.

### Campos extraídos pelo `SchemaOrgJsonLdSource`
- `name` → título e `slug`.
- `description` → descrição (com HTML removido).
- `recipeCategory` → categoria (ou sobrescrita por `--category=`).
- `recipeYield` → quantidade e unidade de rendimento (ex.: `"12 fatias"` → `12`, `"fatias"`).
- `totalTime` / `prepTime` → duração ISO 8601 (ex.: `"PT45M"`, `"PT1H30M"`).
- `recipeIngredient` → array de strings em texto livre (ex.: `"2 xícaras de Farinha de trigo"`), convertido automaticamente para `g`/`ml`/`un` + `display_quantity`/`display_unit`.
- `recipeInstructions` → aceita `string` simples, array de `string` ou array de objetos `HowToStep` (`{ "@type": "HowToStep", "text": "..." }`).

### Exemplo de HTML compatível

```html
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "Recipe",
      "name": "Bolo Gelado de Laranja",
      "description": "Receita cítrica fofinha",
      "recipeCategory": "Bolos Caseiros",
      "recipeYield": "12 fatias",
      "prepTime": "PT45M",
      "recipeIngredient": [
        "2 xícaras de Farinha de trigo",
        "1 xícara de Açúcar refinado",
        "200 ml de Suco de laranja"
      ],
      "recipeInstructions": [
        { "@type": "HowToStep", "text": "Bata os líquidos e misture os secos." },
        { "@type": "HowToStep", "text": "Asse a 180 °C por 35 minutos." }
      ]
    }
  ]
}
</script>
```

**Como importar:**
```bash
cd backend
php artisan catalog:import-url "https://site-publico.example.org/bolo-laranja" --category="Bolos Caseiros"
```

---

## 4. Padrão 3 — Arquivos Cooklang (`.cook`)

Ideal para quem versiona receitas em texto puro no Git ou edita no Obsidian/VS Code usando [Cooklang](https://cooklang.org/). O `CooklangSource` lê um arquivo `.cook` individual ou todos os `*.cook` de um diretório.

### Sintaxe suportada
- **Metadados (`>> chave: valor`)**:
  - `title` / `titulo`
  - `category` / `categoria`
  - `servings` / `yield` / `rendimento` (ex.: `20 unidades`)
  - `prep time` / `time` / `tempo` (ex.: `25 minutes` ou `1h 20m`)
  - `tags` / `vibe` (separadas por vírgula)
  - `description`, `source`, `license`, `difficulty`, `cost` (`baixo`/`medio`/`alto`)
- **Ingredientes**: `@Nome do ingrediente{quantidade%unidade}` (ex.: `@Leite condensado{1%lata}`) ou `@sal` para ingrediente unitário simples. Ingredientes repetidos no texto são somados automaticamente.
- **Utensílios e Timers**: `#panela{}` e `~{15%minutos}` são limpos automaticamente do texto final de instruções.
- **Comentários**: linhas iniciadas com `--` são ignoradas.

### Exemplo de arquivo `.cook`

```cooklang
>> title: Brigadeiro de Panela
>> category: Doces de Festa
>> servings: 20 unidades
>> prep time: 25 minutes
>> tags: festas, alta margem, clássico

Em uma #panela{}, misture @Leite condensado{1%lata}, @Chocolate em pó{3%colheres de sopa} e @Manteiga{1%colher de sopa}.
Cozinhe em fogo baixo por ~{15%minutos} até soltar do fundo.
```

**Como sincronizar:**
```bash
cd backend
php artisan catalog:sync --source=cooklang --path="/caminho/para/receitas-cook"
```

---

## 5. Padrão 4 — Fontes Abertas Prontas Integradas

| Flag `--source=` | Adaptador | Origem / Protocolo | Opções principais | Licença registrada |
| :--- | :--- | :--- | :--- | :--- |
| `local` | `LocalJsonSource` | `database/data/catalog_recipes.json` (ou `--path=`) | `--path=` | `MIT` |
| `remote-json` | `RemoteJsonSource` | Qualquer URL JSON no Padrão 1 | `--url=` (ou `RECIPE_CATALOG_SOURCE_URL`), `--translate=` | Conforme JSON (`MIT` padrão) |
| `cooklang` | `CooklangSource` | Arquivo `.cook` ou diretório local | `--path=`, `--translate=` | Conforme metadado (`MIT` padrão) |
| `wikilivros` | `WikilivrosSource` | `https://pt.wikibooks.org/w/api.php` (`Categoria:{category}`) | `--category=` (ex.: `Bolos`, `Doces`), `--limit=` | `CC BY-SA 4.0` |
| `afrodite` | `AfroditeJsonSource` | `adrianosferreira/afrodite.json` (GitHub Raw) | `--url=`, `--filter=` (CSV ou `all`), `--limit=` | `Community Dataset (GitHub)` |
| `themealdb` | `TheMealDbSource` | `https://www.themealdb.com/api/json/v1/1` | `--category=` (ex.: `Dessert`), `--limit=`, `--translate=` | `TheMealDB Public API` |

> **Dica sobre `afrodite`**: por padrão, o adaptador filtra títulos ligados ao foco do Conta na Massa (`bolo,brigadeiro,brownie,torta,pao,pudim,cookie,coxinha,empada,mousse,doce,quiche,esfiha,sonho,pave,trufa,beijinho,palha,cupcake,rocambole`). Para importar sem filtro temático, passe `--filter=all`.

### Tradução Híbrida Multi-Idioma (Preservando o Original)
Fontes em outro idioma (ex.: `themealdb` em `en`, ou receitas JSON/Schema.org com `inLanguage`) mantêm os campos originais intactos e salvam traduções localizadas em `translations` (`pt-BR`, `en`, `es`):
- **Na ingestão**: adicione `--translate=pt-BR` ao `catalog:sync` ou `catalog:import-url`.
- **Em lote posterior**: execute `php artisan catalog:translate --to=pt-BR --source=themealdb`.
- **Sob demanda na UI**: clique em **"Traduzir para PT-BR"** no modal de detalhes em `/catalog` (`POST /api/v1/catalog/recipes/{id}/translate`), alternando livremente entre a versão traduzida e o original.
- **Provedores aceitos**: usa automaticamente o provedor de IA configurado em `AI_PROVIDER` (`OpenAI`, `Gemini`, `Anthropic`, `OpenRouter`) ou, como alternativa gratuita/self-hosted, `LIBRETRANSLATE_URL` + glossário culinário embutido.

---

## 6. Medidas e Conversão Automática (`CulinaryMeasureConverter`)

Ao receber ingredientes em texto livre (via `wikilivros`, `afrodite`, `themealdb`, `catalog:import-url` ou pelo **Chef Vibe**), o `CulinaryMeasureConverter` normaliza automaticamente para a unidade base (`g`, `ml` ou `un`) preservando a medida caseira para **exibição dupla**:

- **Frações e expressões informais**: `1/2`, `1/4`, `3/4`, `1 e 1/2`, vírgula decimal (`1,5`), `"meia"`, `"meio"`, `"uma"`, `"duas"`, `"três"`, além de formatos com parênteses como `"1 colher (sopa)"`, `"2 copos (tipo americano)"` e `"1 xícara (chá)"`.
- **Unidades suportadas**:
  - Peso/Volume base e múltiplos: `g`, `kg`, `ml`, `L`, `un`
  - Caseiras brasileiras: `xícara` (`xic`/`cup`), `colher de sopa` (`cs`/`tbsp`/`tbs`), `colher de sobremesa`, `colher de chá` (`cc`/`tsp`), `copo americano`, `lata` (`can`/`tin`), `caixa`/`caixinha` (`cx`), `pacote`/`envelope`/`sachê` (`pct`), `tablete`/`barra`, `pitada` (`pinch`)
  - Imperiais (convertidas automaticamente): `oz` (`28,35 g` / `29,57 ml`), `lb` (`453,6 g`)
- **Exemplos de densidades aplicadas**:
  - Farinha / Amido (`farinha`, `flour`, `amido`): 1 xícara = `120 g`, 1 col. sopa = `10 g`
  - Açúcar refinado (`acucar`, `sugar`): 1 xícara = `180 g`, 1 col. sopa = `15 g`
  - Leite condensado: 1 lata/caixa = `395 g`
  - Creme de leite: 1 caixa = `200 g`, 1 lata = `300 g`
  - Manteiga/Margarina (`manteiga`, `butter`): 1 tablete = `200 g`, 1 col. sopa = `15 g`
  - Líquidos (fallback `ml`): 1 xícara = `240 ml`, 1 copo americano = `190 ml`, 1 col. sopa = `15 ml`

---

## 7. Segurança para URLs Externas (`SafeUrlValidator` — Anti-SSRF)

Toda URL informada via `--url=`, `RECIPE_CATALOG_SOURCE_URL` ou `catalog:import-url` passa obrigatoriamente pelo `SafeUrlValidator`:
- Exige esquema `https://` em produção (`http://` só é aceito em ambientes `local` e `testing`). Esquemas como `file://`, `ftp://`, `gopher://` são rejeitados.
- Bloqueia `localhost`, domínios `*.local` / `*.internal`, endereços de loopback (`127.0.0.1`, `::1`), faixas privadas (`10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`) e IPs reservados/link-local como metadados de nuvem (`169.254.169.254`), inclusive após resolução DNS (`gethostbynamel`).
- **Boas práticas**: respeite sempre a licença, os termos de uso e o `robots.txt` do domínio de origem, preenchendo `source_url` e `license`.

---

## 8. Criando um Novo Adaptador de Fonte

Para adicionar uma nova fonte personalizada no código:
1. Crie uma classe em `backend/app/Services/CatalogSources/` implementando `RecipeSourceInterface` (`getName(): string` e `fetch(array $options = []): iterable<CatalogRecipeData>`).
2. Valide qualquer URL dinâmica com `SafeUrlValidator::validate($url)` antes de chamar `Http::get(...)`.
3. Converta os ingredientes usando `CulinaryMeasureConverter`.
4. Registre a nova opção no `match` do `SyncRecipeCatalogCommand` (`backend/app/Console/Commands/SyncRecipeCatalogCommand.php`).
