# CertFlow — Design System

> Roxo Facop — uso diário · Dourado ProjetaEAD — marca do produto · Tema único · claro
> v1 · 21 jul 2026

## Um sistema pensado para ser operado do celular, entre uma aula e outra

CertFlow é fornecido pela ProjetaEAD e disponibilizado, nesta primeira fase, para a Facop. Quem usa o sistema no dia a dia — abrindo turma, emitindo certificado, gerando cobrança — é a equipe da Facop, muitas vezes fora da mesa de trabalho. Por isso o roxo da Facop conduz toda a interface de uso diário, e o dourado da ProjetaEAD assina o produto nos pontos onde a marca do fornecedor deve aparecer: login, rodapé, e-mails. Um único tema, claro, sem modo escuro nesta fase — decisão consciente, não pendência.

### Princípios

1. **Celular é o caso comum** — Toda tela nasce em coluna única, com alvos de toque de 44px, e ganha colunas conforme a tela cresce — nunca o inverso.
2. **Estado se lê de relance** — Pendente, pago, vencido, emitido — cada status do dossiê vira uma cor e uma forma fixas, nunca só texto solto.
3. **Uma cor, um papel** — Roxo é ação. Dourado é marca. Verde/âmbar/vermelho/azul são estado. As quatro famílias nunca se confundem.
4. **Contraste é regra, não checklist** — Todo par texto/fundo abaixo foi medido (WCAG) antes de entrar no sistema — não foi escolhido no olho.

## Sumário

- [Cor](#cor)
- [Tipografia](#tipografia)
- [Espaço & forma](#espaço-forma--elevação)
- [Grade & breakpoints](#grade--pontos-de-quebra)
- [Componentes](#componentes)
- [White-label](#white-label-o-roxo-troca-o-dourado-não)
- [Acessibilidade](#acessibilidade)
- [Implementação](#implementação)

---

## Cor

Quatro famílias com papéis que não se sobrepõem: primária (ação), marca do fornecedor (identidade), neutros (estrutura) e status (o que está acontecendo com uma cobrança, um certificado, uma turma).

### Primária — roxo Facop
`#72327E` é o degrau 500, usado como está.

| Degrau | Hex |
|---|---|
| 50 | `#F9F6F9` |
| 100 | `#F2ECF3` |
| 200 | `#E5D3E9` |
| 300 | `#D1B1D7` |
| 400 | `#C07FCC` |
| **500 ★** | **`#72327E`** |
| 600 | `#582661` |
| 700 | `#37183C` |
| 800 | `#241028` |
| 900 | `#1A0C1D` |

500 sobre branco: **8.49:1** (AAA) — pode levar texto branco em cima com folga. 600/700 para hover/active.

### Marca do fornecedor — dourado ProjetaEAD
`#A9A06A` é o degrau 500.

| Degrau | Hex |
|---|---|
| 50 | `#F8F8F6` |
| 100 | `#F2F1ED` |
| 200 | `#E5E3D7` |
| 300 | `#D0CDB9` |
| 400 | `#BEB78E` |
| **500 ★** | **`#A9A06A`** |
| 600 | `#948C56` |
| 700 | `#746D43` |
| 800 | `#5A5534` |
| 900 | `#403D25` |

500 sobre branco tem só **2.65:1** — nunca leva texto pequeno em cima. Regra: texto/ícone sobre dourado sempre em `vendor-900` (contraste 4.14–10.98:1 conforme o fundo), ou dourado só como marca decorativa em tamanho grande.

### Neutros
Leve viés lavanda, alinhado ao roxo — não é cinza puro.

| Degrau | Hex |
|---|---|
| 0 | `#FFFFFF` |
| 100 | `#F6F5F6` |
| 200 | `#EBE9EC` |
| 300 | `#DAD6DC` |
| 400 | `#B0A7B4` |
| 500 | `#887B8E` |
| **600 ★** | **`#695E6E`** |
| 700 | `#4F4653` |
| 800 | `#37313A` |
| **900 ★** | **`#252127`** |

600 = texto mudo (5.9–6.1:1). 900 = texto principal (15.3:1). 50 = fundo da aplicação; 0 = cartões/superfícies.

### Status — separado do accent de marca
Usado só para estado, nunca para ação.

| Papel | Sólido | Contraste/branco | Fundo suave | Texto no suave |
|---|---|---|---|---|
| Sucesso | `#2A6F4D` | 6.04:1 | `#EDF8F2` | `#1F5138` · 8.42:1 |
| Atenção | `#975D0C` | 5.40:1 | `#FBF4EA` | `#6E4409` · 7.71:1 |
| Crítico | `#A6303A` | 6.76:1 | `#F9EBEC` | `#7A232B` · 8.62:1 |
| Informativo | `#306BA6` | 5.56:1 | `#EBF2F9` | `#204873` · 8.32:1 |
| Neutro/encerrado | `#695E6E` | 6.13:1 | `#F6F5F6` | — |

### Mapa de status do domínio

Os status já descritos no dossiê, fixados em cor — para não haver ambiguidade de que cor representa o quê em nenhuma tela do sistema.

| Entidade | Estados |
|---|---|
| Cobrança (Asaas) | Pendente (info) · Paga (sucesso) · Vencida (crítico) · Cancelada (neutro) |
| Certificado | Solicitado (neutro) · Emitido (sucesso) · Cancelado (neutro) |
| Turma | Planejada (neutro) · Em andamento (info) · Concluída (sucesso) |
| Matrícula | Ativa (sucesso) · Concluinte (info) · Trancada (atenção) · Evadida (neutro) |

## Tipografia

Instrument Sans — a mesma fonte já carregada no projeto (auto-hospedada via Bunny Fonts, sem chamada externa). Uma família só, dois pesos de peso funcional: 400 para texto corrido, 600 para títulos e rótulos de ação. 500 aparece pontualmente em itens de navegação.

| Estilo | Tamanho/altura/peso | Exemplo |
|---|---|---|
| display / 2xl | 30/38 · 600 | Certificado emitido com sucesso |
| título / xl | 20/28 · 600 | Cobranças da Faculdade Facop |
| subtítulo / lg | 18/28 · 600 | Turma T2026.1 — Gestão Escolar |
| corpo / base | 16/24 · 400 | Toda entrada de formulário usa este tamanho — em 16px o Safari do iOS não força zoom ao focar o campo. |
| apoio / sm | 14/20 · 400 | Texto de apoio, células de tabela em telas médias, legendas de campo. |
| rótulo / xs | 12/16 · 600, uppercase | Competência · Status · Vencimento |
| dado / mono | tabular-nums | R$ 2.480,00 · 12/2026 · 42 alunos |

## Espaço, forma & elevação

Grade de 4px. Alvo de toque nunca abaixo de 44px — a maior parte das ações (emitir, gerar cobrança, editar) acontece com o polegar, não com o mouse.

### Espaçamento
`4 · 8 · 12 · 16 · 24 · 32 · 44 (toque mín.) · 64`

### Raio
- sm · 4px
- md · 6px
- lg · 8px
- xl · 16px
- full · pílula (9999px)

### Elevação
- xs, sm, md, lg

Sombras tingidas de `neutral-900`, não preto puro — mais macias sobre o fundo levemente lavanda.

## Grade & pontos de quebra

Mobile-first de verdade: todo componente nasce para uma coluna e ganha estrutura conforme o espaço aparece — nunca o caminho inverso.

| Ponto | Alvo | O que muda |
|---|---|---|
| base | celular | 1 coluna, navegação em gaveta, tabela vira lista de cartões |
| sm · 640px | celular grande / tablet retrato | formulários ganham 2 colunas em campos curtos |
| md · 768px | tablet | tabelas densas (mensalidades) voltam a ser tabela com rolagem horizontal |
| lg · 1024px | notebook | barra lateral fixa substitui a gaveta; painel com múltiplas colunas |
| xl · 1280px | desktop | largura de conteúdo com limite (não esticar tabelas até a borda) |

## Componentes

Cada componente usa só os tokens definidos acima — nenhuma cor solta.

### Exemplo de tela (Certificados)

Layout de referência: navegação lateral fixa (desktop) / gaveta com burger (celular), com itens: Painel, Parceiros, Turmas, Certificados (ativo), Cobranças, Configurações.

**Cartões de estatística (stat cards):**
- Certificados emitidos (mês): 128 (↑ 12% vs. jun)
- Cobranças pendentes: R$ 12.480 (4 vencendo em 3 dias)
- Parceiros ativos: 9 (sem alteração)
- Turmas em andamento: 14 (↑ 2 este mês)

**Tabela — Turmas:**

| Turma | Parceiro | Status | Alunos | Cobrança do mês |
|---|---|---|---|---|
| Pós em Gestão Escolar — T2026.1 | Facop | Em andamento | 42 | R$ 4.200,00 |
| Libras — Curso Livre T04 | Facop | Concluída | 18 | R$ 1.260,00 |
| Pós em Neuropsicopedagogia — T2026.2 | Facop | Planejada | — | — |

**Tabela — Cobranças:**

| Parceiro | Tipo | Competência | Valor | Status Asaas |
|---|---|---|---|---|
| Facop | Mensal | 07/2026 | R$ 200,00 | Paga |
| Facop | Única | — | R$ 70,00 | Pendente |
| Facop | Mensal | 06/2026 | R$ 180,00 | Vencida |

Em telas de celular (container query), as tabelas viram listas de cartões e a navegação lateral vira gaveta acionada por um botão "hambúrguer".

### Botões

Ação primária sempre em roxo — uma só por tela. Excluir/cancelar sempre em vermelho, nunca em roxo.

Variantes: `primary` (Gerar cobrança), `secondary` (Salvar rascunho), `outline` (Ver detalhes), `ghost` (Cancelar), `destructive` (Cancelar cobrança), `link` (Baixar comprovante).

Tamanhos: `sm`, `md` (padrão), `lg`. Estados: `disabled`, loading (com spinner, ex. "Emitindo…").

### Formulário — exemplo "Novo curso"

Uma coluna no celular, duas a partir de ~520px de largura do próprio contêiner do formulário — não da tela inteira, para funcionar bem também dentro de um diálogo.

Campos de exemplo:
- Nome do curso* (texto): "Pós-Graduação em Gestão Escolar"
- Tipo de curso* (select): Pós-graduação / Curso livre
- Modalidade de cobrança* (select): Mensal / À vista
- Valor total do curso (texto): "R$ 24.000,00"
- Percentual de certificação* (texto, com erro de validação no exemplo: "110%" → "Informe um valor entre 0 e 100.")
- Coordenador (texto, com texto de apoio): "Aparece no certificado — confira antes da primeira emissão da turma."

### Alertas & confirmações

- Alerta de perigo (exemplo): "Esta cobrança já foi paga — Edição de valor ou vencimento não é permitida pelo Asaas para cobranças pagas."
- Toast (exemplo): "Certificado emitido e PDF gerado."
- Diálogo de confirmação (exemplo): "Cancelar esta cobrança? A cobrança de R$ 180,00 (Facop, competência 06/2026) será cancelada no Asaas. Essa ação não pode ser desfeita." — ações: Voltar (ghost) / Cancelar cobrança (destructive).

### Estado vazio

Exemplo: "Nenhuma turma cadastrada ainda — Crie a primeira turma deste curso para começar a matricular alunos." com botão primário "Nova turma".

### Paginação

Padrão: `‹ 1 2 3 ›` com página ativa destacada.

## White-label: o roxo troca, o dourado não

A ProjetaEAD vai atender outras instituições depois da Facop. Por isso `--primary-*` e `--ring` são a única família de tokens que muda por instituição; todo o resto do sistema (neutros, status, tipografia, espaçamento) é o motor comum. `--vendor-*` nunca muda — é a assinatura da ProjetaEAD em qualquer instância.

| Instituição | `--primary` |
|---|---|
| Facop | `#72327E` |
| Instituição futura (exemplo) | `#1E6E63` |

Mesmo componente, mesmo layout, mesma marca de rodapé ("⬤ CertFlow por ProjetaEAD") — só a família `--primary-*` é recalculada a partir da cor de destaque da nova instituição, seguindo a mesma fórmula de escala e contraste usada para o roxo Facop.

## Acessibilidade

O time que usa o CertFlow inclui perfis com letramento digital variado, muitas vezes no celular e sob luz de sala de aula. Contraste e alvo de toque não são um adicional — são a base.

### Contraste medido
- Roxo 500 sobre branco: **8.49:1** (AAA)
- Texto mudo sobre fundo/cartão: **5.9–6.1:1** (AA)
- Todos os status sólidos sobre branco: **≥ 5.4:1**
- Texto sobre fundo suave de status: **≥ 7.7:1** (AAA)
- Dourado 500 nunca recebe texto pequeno — usar `vendor-900` sobre `vendor-100` (9.72:1)

### Toque e formulário
- Alvo de toque mínimo 44×44px em botões, itens de menu e linhas de tabela viradas em cartão
- Campo de formulário sempre em 16px — evita o zoom automático do Safari/iOS ao focar
- Rótulo de campo sempre visível, nunca só placeholder
- Foco visível em todo elemento interativo, usando o anel `--ring`
- Erro de campo comunicado por texto, não só por cor

## Implementação

Estes são os tokens a aplicar em `resources/css/app.css`, no formato usado pelo shadcn-vue (mesma convenção de nomes que os componentes de `components/ui` já esperam — nenhum componente existente precisa mudar de API).

```css
:root {
  /* primária — roxo Facop */
  --primary: hsl(291 42% 34%);           /* #72327E */
  --primary-foreground: hsl(0 0% 100%);
  --ring: hsl(291 42% 34%);

  /* marca do fornecedor — dourado ProjetaEAD, uso pontual */
  --vendor: hsl(51 27% 54%);             /* #A9A06A */
  --vendor-soft: hsl(48 26% 94%);
  --vendor-foreground: hsl(51 22% 20%);

  /* status — semântico, independente da marca */
  --success: hsl(154 46% 29%);
  --warning: hsl(30 84% 33%);
  --destructive: hsl(354 51% 41%);
  --info: hsl(211 47% 40%);
}
```

Modo escuro não foi implementado nesta fase — a classe `.dark` e o seletor de aparência foram removidos das configurações até haver decisão do produto sobre isso.

---

*CertFlow — design system v1 · roxo Facop conduz, dourado ProjetaEAD assina · tema único claro · 21 jul 2026*
