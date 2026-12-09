## Resumo

Descreva claramente o que este Pull Request faz e qual problema resolve.

## Tipo de mudança

- [ ] Correção de bug (`fix`)
- [ ] Nova funcionalidade (`feat`)
- [ ] Refatoração / melhoria (`refactor`)
- [ ] Documentação (`docs`)
- [ ] Infraestrutura / CI / dependências (`chore`)

## Como foi testado

Descreva os testes executados e os cenários validados:

- [ ] Backend (`cd backend && php artisan test`)
- [ ] Frontend typecheck e build (`cd backend && npm run typecheck && npm run build`)
- [ ] Validação manual em navegador / ambiente local

## Checklist

- [ ] O código segue os padrões do projeto (PSR-12 no PHP, TypeScript estrito no frontend)
- [ ] Não há arquivos `.env`, tokens, chaves de API ou dados sensíveis no diff
- [ ] Alterações em variáveis de ambiente foram refletidas em `.env.example` / `backend/.env.example`
- [ ] Documentação e `CHANGELOG.md` atualizados quando aplicável
