# CertFlow — Dossiê do Projeto

> Dossiê de projeto · v1
> **certflow.projetaead.com.br** — controle de certificação e cobrança de parceiros
> Data: 20 jul 2026 · Fase: história validada, pré-implementação
> Stack: Laravel 13 + Vue (starter kit)

Sistema de ponta a ponta para a faculdade mãe controlar a emissão de certificados de cursos ministrados por faculdades parceiras, e cobrar automaticamente — via Asaas — o percentual acordado por certificado emitido.

## Índice

1. [Contexto](#1-contexto)
2. [Objetivo](#2-objetivo)
3. [Atores](#3-atores)
4. [Modelo de dados](#4-modelo-de-dados)
5. [Fluxo fim-a-fim](#5-fluxo-fim-a-fim)
6. [Regras de cobrança](#6-regras-de-cobrança-por-modalidade)
7. [Emissão de certificado](#7-emissão-de-certificado)
8. [Ciclo de vida da cobrança](#8-ciclo-de-vida-da-cobrança)
9. [RBAC](#9-rbac)
10. [Segurança](#10-segurança)
11. [Escopo](#11-escopo)
12. [Stack técnica](#12-stack-técnica)
13. [Riscos em aberto](#13-riscos-e-pontos-em-aberto)
14. [Próximos passos](#14-próximos-passos)

---

## 1. Contexto

**01 — De onde isso vem**

Dentro da faculdade mãe existe um setor que controla a emissão de certificados para faculdades parceiras. O parceiro disponibiliza o curso, cria as turmas e ministra as aulas; a faculdade mãe emite o certificado ao final e cobra um percentual por certificado emitido.

Hoje esse processo é operado por planilha: o parceiro preenche um formulário financeiro (duas planilhas de exemplo foram usadas como base deste dossiê — uma para **cursos livres**, outra para **pós-graduação/especialização**) e a equipe interna trata isso manualmente. O CertFlow não elimina a planilha como fonte inicial de dados, mas substitui a operação manual subsequente: cadastro, emissão e cobrança passam a ser controlados e auditáveis dentro do sistema.

Dois tipos de curso existem hoje — **curso livre** (curto, cobrança à vista) e **pós-graduação** (longo, cobrança mensal) — mas a história deixa claro que outros tipos e outras modalidades de cobrança vão aparecer. O sistema trata isso como catálogo aberto, não como opção fixa em código.

## 2. Objetivo

**02 — Para onde isso vai**

Dar à faculdade mãe controle de ponta a ponta sobre cada parceiro: o que ele oferece, quem se forma, quando um certificado é emitido e quanto é devido por isso — com a cobrança sendo criada no Asaas a partir de uma ação explícita de um usuário interno.

- Autenticação e RBAC simples para a equipe interna (parceiros não acessam o sistema nesta fase).
- Cadastro de parceiros, cursos (com tipo, valor, percentual e modalidade de cobrança configuráveis), turmas, alunos e matrículas.
- Emissão de certificado com geração do arquivo para impressão.
- Geração, edição e cancelamento de cobranças no Asaas, sempre por ação manual e visível do usuário.

## 3. Atores

**03 — Quem usa**

Uso restrito à equipe interna da faculdade mãe. Quatro papéis cobrem o fluxo completo — detalhados na seção de [RBAC](#9-rbac):

- Administrador
- Operacional
- Financeiro
- Consulta / Auditoria

O parceiro é **sujeito** do sistema (é cadastrado, é cobrado) mas não é **usuário** dele — toda informação que vem do parceiro (turma, alunos, pagamentos) chega hoje por fora do sistema e é digitada por alguém interno.

## 4. Modelo de dados

**04 — A espinha dorsal**

Dez entidades. Duas são catálogos abertos (tipo de curso e modalidade de cobrança) para não travar o sistema nas opções conhecidas hoje.

```mermaid
erDiagram
    PARCEIRO ||--o{ CURSO : oferece
    TIPO_CURSO ||--o{ CURSO : classifica
    MODALIDADE_COBRANCA ||--o{ CURSO : define
    CURSO ||--o{ TURMA : possui
    TURMA ||--o{ MATRICULA : contem
    ALUNO ||--o{ MATRICULA : "matricula-se em"
    MATRICULA ||--o{ MENSALIDADE : registra
    MATRICULA ||--o| CERTIFICADO : gera
    PARCEIRO ||--o{ COBRANCA : "e cobrado em"
    CURSO ||--o{ COBRANCA : origina
    CERTIFICADO ||--o| COBRANCA : dispara
```

### Instituição Parceira — *cadastro*

| Campo | Descrição |
|---|---|
| `name` | nome fantasia |
| `company_name` | razão social |
| `cnpj` | documento |
| `email / phone` | contato principal |
| `notify_email` | e-mail de notificação |
| `description` | observações livres |
| `wallet_id` | opcional · carteira Asaas, sem lógica de split ainda |
| `status` | ativo / inativo |

### Curso — *oferta do parceiro*

| Campo | Descrição |
|---|---|
| `parceiro_id` | quem oferece |
| `tipo_curso_id` | catálogo aberto |
| `nome` | nome do curso |
| `carga_horaria` | horas totais |
| `coordenador` | nome do responsável acadêmico |
| `valor_total_curso` | fixo por curso/turma |
| `percentual_certificacao` | % cobrado por certificado |
| `modalidade_cobranca_id` | catálogo aberto |

### Turma — *execução do curso*

| Campo | Descrição |
|---|---|
| `curso_id` | curso ao qual pertence |
| `nome / código` | identificação da turma |
| `data_inicio` | início das aulas |
| `data_termino_prevista` | planejada |
| `data_termino_real` | efetiva |
| `status` | planejada · em andamento · concluída |

### Aluno — *pessoa física*

| Campo | Descrição |
|---|---|
| `nome_completo` | |
| `data_nascimento` | |
| `rg / cpf` | documentos |
| `naturalidade` | |
| `contato / email` | |
| `logradouro, numero` | endereço estruturado |
| `complemento, bairro` | endereço estruturado |
| `cidade, estado, cep` | endereço estruturado |

### Matrícula — *aluno ↔ turma*

| Campo | Descrição |
|---|---|
| `aluno_id / turma_id` | |
| `data_matricula` | |
| `forma_pagamento` | informativo — aluno paga o parceiro (ex.: boleto) |
| `status` | ativo · concluinte · evadido · trancado |

### Mensalidade — *só modalidade mensal*

| Campo | Descrição |
|---|---|
| `matricula_id` | |
| `competencia` | mês/ano de referência |
| `valor_pago` | o que o aluno pagou ao parceiro |
| `data_pagamento` | registrada manualmente |

### Certificado — *documento oficial*

| Campo | Descrição |
|---|---|
| `matricula_id` | |
| `status` | solicitado · emitido · cancelado |
| `data_solicitacao / emissao` | |
| `solicitado_por` | usuário interno |
| `arquivo_path` | PDF gerado, storage privado |
| `*_snapshot` | nome, curso, carga horária e coordenador travados no momento da emissão |

### Cobrança — *ponte com Asaas*

| Campo | Descrição |
|---|---|
| `parceiro_id / curso_id / turma_id` | |
| `tipo` | única · mensal |
| `competencia` | se mensal |
| `valor_base / percentual_aplicado / valor_cobrado` | memória do cálculo |
| `asaas_charge_id / status_asaas` | pendente · pago · vencido · cancelado |
| `gerada_por` | usuário interno |

## 5. Fluxo fim-a-fim

**05 — Do cadastro ao boleto**

Nenhum passo financeiro é automático. O sistema calcula e prepara; uma pessoa aciona.

```mermaid
flowchart LR
  A["Parceiro cadastrado"] --> B["Curso configurado<br/>tipo · valor · % · modalidade"]
  B --> C["Turma criada"]
  C --> D["Alunos matriculados"]
  D -->|"modalidade mensal"| E["Mensalidades registradas<br/>mês a mês"]
  D --> F["Curso concluído"]
  E --> F
  F --> G["Certificado solicitado,<br/>emitido e PDF gerado"]
  G --> H["Usuário gera cobrança<br/>manualmente"]
  H --> I["Boleto criado no Asaas"]
  I --> J["Financeiro acompanha status<br/>pendente · pago · vencido"]
  J -->|"se necessário"| K["Edita ou cancela<br/>a cobrança"]
```

## 6. Regras de cobrança por modalidade

**06 — O cálculo**

| Modalidade | Gatilho | Base de cálculo | Frequência |
|---|---|---|---|
| À vista | Certificado marcado como emitido | `valor_total_curso` (fixo, definido no Curso) | Uma vez, por certificado |
| Mensal | Fechamento do mês, acionado pelo usuário na turma | Soma das mensalidades pagas pelos alunos daquela turma no mês | Recorrente, enquanto a turma estiver ativa |

**Exemplo — curso livre, à vista**
Valor do curso R$ 700,00 · percentual 10% → ao emitir o certificado do aluno, gera-se 1 cobrança de **R$ 70,00** para o parceiro.

**Exemplo — pós-graduação, mensal**
Turma com 8 alunos ativos, cada um pagou R$ 250,00 de mensalidade em julho · percentual 10% → total pago no mês R$ 2.000,00 → ao fechar julho, gera-se 1 cobrança consolidada de **R$ 200,00** para o parceiro. A emissão final do certificado desses alunos não gera cobrança adicional — o valor já foi cobrado mês a mês.

## 7. Emissão de certificado

**07 — O documento**

A emissão é feita pelo próprio sistema: ele gera o arquivo pronto para impressão, não apenas um registro de status.

- Um modelo (template) de certificado é usado como base — pelo menos um layout inicial, com espaço reservado para os campos dinâmicos.
- Campos mesclados no arquivo: **nome do aluno**, **curso**, **carga horária** e **nome do coordenador**.
- No momento da emissão, esses quatro valores são gravados como snapshot no próprio registro do certificado — se o cadastro do curso mudar depois (ex.: trocou o coordenador), o certificado já emitido continua fiel ao que foi impresso.
- O PDF gerado fica em storage privado (não público) com download controlado por permissão — o arquivo contém dado pessoal do aluno.

## 8. Ciclo de vida da cobrança

**08 — Depois de gerada**

Cobrança não é só criada — precisa poder ser editada e cancelada pelo usuário financeiro, dentro do que o Asaas permite.

| Status | Pode editar valor/vencimento? | Pode cancelar? |
|---|---|---|
| Gerada / pendente no Asaas | Sim | Sim |
| Vencida, ainda não paga | Sim, com nova data | Sim |
| Paga | Não | Não — Asaas não permite |
| Cancelada | Não | Estado final |

Toda edição e cancelamento fica registrado com usuário, data e valor anterior — é dinheiro sendo cobrado de um parceiro, então o histórico precisa ser auditável mesmo sem uma tela de auditoria dedicada no MVP.

## 9. RBAC

**09 — Quem pode o quê**

Quatro papéis, todos internos. Sem multi-tenant — não há necessidade de isolar dados por organização nesta fase, porque o parceiro não loga no sistema.

| Área | Administrador | Operacional | Financeiro | Consulta |
|---|---|---|---|---|
| Usuários e papéis | ✓ | — | — | — |
| Parceiros | ✓ | leitura | leitura | leitura |
| Cursos / tipos / modalidades | ✓ | leitura | leitura | leitura |
| Turmas | ✓ | ✓ | leitura | leitura |
| Alunos e matrículas | ✓ | ✓ | — | leitura |
| Mensalidades | ✓ | ✓ | leitura | leitura |
| Certificados (solicitar / emitir) | ✓ | ✓ | leitura | leitura |
| Cobranças (gerar / editar / cancelar) | ✓ | — | ✓ | leitura |
| Integração Asaas / templates de certificado | ✓ | — | — | — |

## 10. Segurança

**10 — Como proteger**

O sistema guarda CPF, RG, endereço de alunos e move dinheiro entre instituições — dado sensível e dado financeiro na mesma base.

### Autenticação e autorização
- Login via starter kit oficial do Laravel 13 (Fortify/Sanctum por trás do Vue)
- Política de senha forte + rate limiting no login
- 2FA recomendado para Administrador e Financeiro
- RBAC via policies/gates ou spatie/laravel-permission — nunca checagem de papel no front-end isolada

### Dados sensíveis / LGPD
- CPF e RG com cast de criptografia em repouso
- Finalidade do dado do aluno restrita à emissão do certificado
- PDF de certificado em disco privado, download via URL assinada e temporária
- Log de quem acessou/baixou dado de aluno

### Integração Asaas
- Chave de API em variável de ambiente / cofre de segredos, nunca em código
- Validação de assinatura nos webhooks de status de pagamento
- Ambiente sandbox separado de produção
- Cancelamento/edição sempre revalidado contra o status atual no Asaas antes de aplicar

### Infraestrutura e aplicação
- HTTPS obrigatório no subdomínio, HSTS
- Validação de entrada via Form Requests em toda escrita
- Proteção de mass assignment (fillable/guarded explícitos)
- Trilha de auditoria em edição/cancelamento de cobrança (usuário, data, valor anterior)

## 11. Escopo

**11 — Limites conscientes**

Legenda: 🟢 Confirmado no MVP · 🟡 Preparado, não implementado · ⚪ Fora de escopo por ora

| Item | Status | Nota |
|---|---|---|
| Cadastro de parceiro, curso, turma, aluno, matrícula | 🟢 Confirmado | Núcleo do sistema |
| Emissão de certificado com geração de PDF | 🟢 Confirmado | Com snapshot dos dados usados |
| Geração / edição / cancelamento de cobrança no Asaas | 🟢 Confirmado | Sempre manual, limitado pelo status Asaas |
| Importação da planilha do parceiro (turma + alunos em lote) | 🟡 Preparado | Camada de cadastro desenhada como serviço reutilizável, para plugar um parser de .xlsx depois sem redesenho |
| Split de pagamento via wallet_id | 🟡 Preparado | Campo existe no cadastro do parceiro, sem lógica associada |
| Portal de acesso para o parceiro | ⚪ Fora de escopo | Só equipe interna acessa nesta fase |
| Efeito financeiro automático de cancelamento/evasão de aluno | ⚪ Fora de escopo | Só os status ficam registrados |

## 12. Stack técnica

**12 — Como é construído**

- **Backend:** Laravel 13, stack completa (auth via starter kit oficial).
- **Frontend:** Vue.js, via starter kit Laravel (Inertia + Vue).
- **RBAC:** policies/gates nativos do Laravel, ou spatie/laravel-permission se a matriz crescer.
- **Cobrança:** integração via API REST do Asaas (customers, boleto payments, webhooks de status).
- **Geração de PDF:** engine de template (ex.: DomPDF ou geração via HTML→PDF) alimentado pelos campos snapshot do certificado.
- **Deploy:** subdomínio `certflow.projetaead.com.br`.

## 13. Riscos e pontos em aberto

**13 — O que ainda pode mudar**

- Layout definitivo do certificado (arte/fundo) ainda não existe — precisa ser fornecido para o template de PDF.
- Não há regra para reemissão de certificado (segunda via) — vai surgir na prática e precisa de decisão.
- Prazo de vencimento padrão do boleto no Asaas ainda não foi definido.
- Cancelamento/estorno de certificado e evasão de aluno ficam sem efeito financeiro definido — decisão adiada conscientemente, mas vai voltar.

## 14. Próximos passos

**14 — Depois deste dossiê**

1. Validar este dossiê com quem vai usar o sistema no dia a dia (setor de certificação).
2. Definir a arte/layout do certificado.
3. Criar o projeto Laravel 13 + Vue com o starter kit, autenticação e RBAC.
4. Modelar as migrations a partir das entidades acima.
5. Configurar credenciais sandbox do Asaas e implementar o fluxo de cobrança.

---

*CertFlow — dossiê gerado a partir da história de negócio, das planilhas-modelo (cursos livres e pós-graduação) e das decisões tomadas em conversa · 20 jul 2026*
