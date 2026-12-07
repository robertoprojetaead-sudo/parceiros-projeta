@AGENTS.md

# CertFlow — notas do projeto

Sistema de parceiros da certificadora: instituições parceiras cadastram cursos, turmas e alunos; a certificadora cobra um percentual do valor do curso por aluno via boleto Asaas e só libera o certificado após a quitação.

- Responder em português.
- Trabalhar sempre em branch. Nunca tocar produção a partir de um agente.
- Antes de rodar migrations em produção: **fazer backup do banco**.

## Ambiente e produção

- **Produção**: https://parceiros.projetaead.com.br, num servidor novo gerenciado pelo Laravel Forge (Ubuntu 24.04, PHP 8.4, PostgreSQL 16, Nginx e Redis). O servidor antigo e o caminho `/home/forge/parceiros.projetaead.com.br/current` não valem mais como referência.
- **Asaas em sandbox**: `ASAAS_BASE_URL` aponta para o sandbox (`https://api-sandbox.asaas.com/v3`), então nenhum boleto é real até a troca para produção. Mexer só em nomes de variáveis (`ASAAS_API_KEY`, `ASAAS_BASE_URL`, `ASAAS_WEBHOOK_TOKEN`), nunca em valores.
- **Diagnóstico do Asaas**: `php artisan asaas:check` (opção `--endpoint=`, padrão `finance/balance`) faz um GET com exatamente a mesma configuração das chamadas reais (`AsaasClient::probe`) e mostra e registra com `Log::info('asaas:check', [...])`: URL base efetiva e sua origem (.env, padrão sandbox do `config/services.php` ou de fora do .env), os 12 primeiros caracteres e o tamanho da chave (nunca a chave inteira), as chaves de config (`services.asaas.base_url` lê `ASAAS_BASE_URL`, `services.asaas.api_key` lê `ASAAS_API_KEY`), se a config está em cache, o header de autenticação e o User-Agent efetivamente enviados, status e corpo da resposta. Avisa sobre config diferente do .env (cache ou variável do servidor sobrescrevendo), `ASAAS_BASE_URL` ausente, chave sem `$aact_`, espaços/aspas e chave de um ambiente com URL do outro. Rodar no servidor depois de mudar o `.env` (e `php artisan config:clear`, se o config estiver em cache).
- **User-Agent do Asaas**: `services.asaas.user_agent` (`ASAAS_USER_AGENT`, padrão `CertFlow/1.0 (+APP_URL)`), enviado em toda chamada junto com o header `access_token`.
- **Erros do Asaas na tela** (`AsaasClient::errorMessage`): sempre a operação que falhou + causa. 401 = "O Asaas recusou a chave de API (HTTP 401). Confira ASAAS_API_KEY/ASAAS_BASE_URL… rode php artisan asaas:check"; 400 = "O Asaas recusou os dados enviados (HTTP 400): " + todas as `errors[].description`; demais = `(HTTP nnn)`. Toasts de erro ficam 15 s e têm botão de fechar. O detalhe completo continua no log.
- **Webhook do Asaas** (`/api/webhooks/asaas`, `AsaasWebhookController`): autentica pelo header `asaas-access-token` comparado com `config('services.asaas.webhook_token')` via `hash_equals`, com `trim()` nos dois lados e sem um par de aspas em volta do valor configurado. Token rejeitado gera WARNING com `header_present`, `header_empty`, `received_token_length`, `configured_token_length` e `configured_token_empty`, mais `header_names` (só os nomes dos cabeçalhos recebidos), `ip` e `user_agent` da origem (nunca os valores dos cabeçalhos nem dos tokens). `configured_token_length` 0 em produção quase sempre é cache de config antigo: depois de mudar o `.env` no Forge, rodar `php artisan config:cache` de novo.
- **Deploy manual no Forge**, feito pelo Beto. Agentes não fazem deploy nem rodam comandos em produção. A sequência de comandos de deploy não está versionada no repositório.
- **Banco vazio**: o servidor novo começou sem dados históricos, então o `billing:backfill-phase1` não é necessário lá. O primeiro admin vem de `php artisan db:seed --class=CatalogSeeder --force` e `php artisan db:seed --class=AdminUserSeeder --force` (lê `ADMIN_NAME`, `ADMIN_EMAIL` e `ADMIN_PASSWORD`; já chama o `RolePermissionSeeder`). Nunca rodar `db:seed` puro em produção: o `DatabaseSeeder` é de desenvolvimento e cria `test@example.com`.

## Base financeira (Fase 1)

Toda a aritmética de dinheiro usa inteiros (`App\Services\Billing\Money`): centavos, e "frações" de 1/10.000 de real (1 centavo = 100 frações) para o valor por aluno. Rateios usam o método do maior resto (`Money::allocate`), então a soma das partes sempre bate com o total.

### Modalidade mensal

- **Valor por aluno** = valor do curso × percentual, arredondado em centavos.
- **Parcela da turma no mês** = valor por aluno ÷ duração × alunos ativos no fechamento (arredonda no total da linha). Ativo = status `active` ou `graduating` no último dia do mês, segundo o histórico de status (`EnrollmentStatusTimeline`).
- **Boleto único por instituição por competência**: `MonthlyChargeGenerator::generateForPartner` gera uma `Charge` consolidada (`school_class_id` nulo, `course_id` nulo se houver mais de um curso) com uma `ChargeItem` por turma (memória do cálculo: mês n/duração, ativos, entradas, saídas, parcela, acerto). Índice único parcial `charges_partner_monthly_unique` impede dois boletos ativos na mesma competência.
- **Acerto final**: no último mês da turma (mês ≥ duração), cada aluno ativo/concluinte paga o valor por aluno menos o que já foi **cobrado** a ele em cobranças não canceladas. Turma sem `start_date` é cobrada sem acerto e gera aviso.
- **Valor por aluno em cada cobrança**: pivot `charge_enrollment.amount` (decimal 12,4) e `settlement_amount`, também nas cobranças avulsas.
- **Retenção (faixa vermelha "Alerta: confirmar boleto")**: o boleto não vai ao Asaas quando a quantidade de **alunos ativos** varia ≥ 30% em relação ao mês anterior **e** a diferença é ≥ 3 alunos, ou quando o total é zero (desde a Fase 2 a variação é medida em alunos, não em valor, para o acerto final não disparar alerta). Aluno trancado conta como saída e o destrancado como entrada; o motivo mostra entradas, evadidos e trancados separados. Configurável em `config('services.billing')` (`BILLING_HOLD_VARIATION_PERCENT`, `BILLING_HOLD_MIN_STUDENT_DIFFERENCE`). O primeiro boleto, sem mês anterior, só é retido se zerado. O Financeiro confirma (`charges.release`) ou **recalcula** (`charges.recalculate`: cancela o retido e fecha a competência de novo, depois de corrigir as matrículas) no Painel, na lista e no detalhe da cobrança.
- **Competências na tela da turma**: o quadro "Competências mensais" lista os boletos mensais **da instituição** (prop `partnerMonthlyCharges`, sem os cancelados), com status (ou "Retido"), total e a parte desta turma, ou "Esta turma não entrou neste boleto". `MonthlyChargeAlreadyClosedException` carrega o boleto existente e o erro de fechamento repetido informa nº, valor, status, vencimento e a parte da turma.
- **Aluno ou turma que entra numa competência já fechada**: não há boleto complementar no mês; a parcela daquele mês fica sem cobrança e é recuperada no acerto final da turma (`MonthlyChargeGenerator::buildLine`).
- **Acerto complementar** (decidido pelo Beto em 2026-12-07): depois do acerto final, a turma em andamento continua sendo conferida a cada fechamento. Aluno ativo que ainda deve ao menos 1 centavo do valor por aluno (ex.: incluído depois do acerto com data num mês fechado) entra no próximo boleto da instituição numa linha `is_final` só com ele (parcela 0, acerto = o que falta, conta como entrada). Resíduo de arredondamento abaixo de 1 centavo não gera cobrança. Lacunas que continuam: turma sem `start_date` (sem acerto) e turma marcada como concluída (sai do fechamento automático).
- **Trava do certificado**: `EnrollmentBalance` calcula o saldo aberto do aluno (valor total − valor pago nos boletos pagos). Certificado mensal só sai com saldo zerado.

### Histórico de status de matrícula

`enrollment_status_histories` guarda status anterior/novo, data efetiva, quem registrou, motivo e origem (`manual`, `backfill`, `system`). Toda mudança de status passa por `EnrollmentStatusChanger` (telas de matrícula e alteração em lote pedem data efetiva e motivo).

### Comandos

- `php artisan charges:close-monthly-competencies` — fecha a competência de todas as instituições (agendado).
- `php artisan billing:backfill-phase1` — prévia da carga inicial; `--force` grava. Rodar **uma vez, depois das migrations**, só em banco com dados anteriores à Fase 1 (desnecessário no servidor novo, que começou vazio): cria o histórico inicial das matrículas, preenche o valor por aluno nas cobranças antigas e lista as cobranças mensais por turma que precisam de conferência manual (sem isso o acerto final dessas turmas cobraria de novo os meses antigos).

### Testes

`tests/Feature/MonthlyBillingTest.php` cobre o cenário da especificação (10 alunos, 2 saem, 3 entram, 12 meses, R$ 250 por aluno: acerto R$ 124,97 e último boleto R$ 354,14, total R$ 2.791,67). `tests/Unit/Billing/BillingCalculatorTest.php` cobre as contas.

## Relatórios e automação (Fase 2)

- **Descrição no Asaas** (`App\Services\Charges\AsaasDescription`): só rótulos fixos e números, sem nomes. Mensal: `Comp 11/2026 | Cursos 2 | Turmas 3 | Ativos 25 | Entradas 3 | Saidas 2 | Trancados 1 | Parcela … | Acerto … | Total …`; à vista/lote: `Curso 12 | Turma 34 | Alunos 4 | Valor/aluno … | Total …` (códigos internos). O texto enviado fica em `charges.asaas_description`.
- **Entradas e saídas gravadas no fechamento**: `charge_item_movements` (matrícula, entry/exit, status no fechamento) e `charge_items.on_hold_exits_count`. Os relatórios usam esses dados, não o histórico atual.
- **PDF por cobrança** (`App\Services\Reports\ChargeReportBuilder` + `ChargeReportPdf`, view `reports/charge`): por curso, turma e aluno — status no fechamento, entrou/saiu, valor por aluno, valor da cobrança, acerto, cobrado até aqui, pago e saldo (valor por aluno − pago). Só nome do aluno, sem CPF; resumo "Por aluno" lista todos os cursos de cada aluno. Download em `charges.report`.
- **E-mail único por instituição e competência**: `ChargeGeneratedMail` leva o boleto, o resumo por turma no corpo e o PDF anexado — é o relatório mensal. Boleto retido não envia nada até ser confirmado; instituição sem nada a cobrar não recebe e-mail. `charges.report_sent_at` marca o envio; se falhar, o fechamento avisa o Financeiro no e-mail interno.
- **Página Relatórios** (`ReportController`, `reports/Index.vue`, permissão `charges.view`): filtros por instituição, curso, competência (de/até) e situação (em aberto, paga, retido); abas Por turma e Por aluno; totais; exportação CSV (`;`, vírgula decimal, BOM UTF-8 para o Excel) e PDF (`reports.export`). Cobranças únicas entram pela competência do mês em que foram geradas. Teto de 3.000 cobranças por consulta.
- Migrations da Fase 2: `2026_12_05_000001_create_charge_item_movements_table` e `2026_12_05_000002_add_report_fields_to_charges_and_charge_items` (aditivas). Em produção: **backup do banco** antes de qualquer migration (o backfill da Fase 1 só se aplica a banco com dados antigos).
- Testes: `tests/Feature/ChargeReportTest.php` e `tests/Feature/ReportPageTest.php`; retenção e recálculo em `MonthlyBillingTest.php`. Os helpers de cobrança mensal (`enroll`, `closeCompetence`, `consolidatedCharge`…) ficam em `tests/Pest.php`.
