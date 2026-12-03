@AGENTS.md

# CertFlow — notas do projeto

Sistema de parceiros da certificadora: instituições parceiras cadastram cursos, turmas e alunos; a certificadora cobra um percentual do valor do curso por aluno via boleto Asaas e só libera o certificado após a quitação.

- Responder em português.
- Trabalhar sempre em branch. Nunca tocar produção a partir de um agente.
- Antes de rodar migrations em produção: **fazer backup do banco**.

## Base financeira (Fase 1)

Toda a aritmética de dinheiro usa inteiros (`App\Services\Billing\Money`): centavos, e "frações" de 1/10.000 de real (1 centavo = 100 frações) para o valor por aluno. Rateios usam o método do maior resto (`Money::allocate`), então a soma das partes sempre bate com o total.

### Modalidade mensal

- **Valor por aluno** = valor do curso × percentual, arredondado em centavos.
- **Parcela da turma no mês** = valor por aluno ÷ duração × alunos ativos no fechamento (arredonda no total da linha). Ativo = status `active` ou `graduating` no último dia do mês, segundo o histórico de status (`EnrollmentStatusTimeline`).
- **Boleto único por instituição por competência**: `MonthlyChargeGenerator::generateForPartner` gera uma `Charge` consolidada (`school_class_id` nulo, `course_id` nulo se houver mais de um curso) com uma `ChargeItem` por turma (memória do cálculo: mês n/duração, ativos, entradas, saídas, parcela, acerto). Índice único parcial `charges_partner_monthly_unique` impede dois boletos ativos na mesma competência.
- **Acerto final**: no último mês da turma (mês ≥ duração), cada aluno ativo/concluinte paga o valor por aluno menos o que já foi **cobrado** a ele em cobranças não canceladas. Turma sem `start_date` é cobrada sem acerto e gera aviso.
- **Valor por aluno em cada cobrança**: pivot `charge_enrollment.amount` (decimal 12,4) e `settlement_amount`, também nas cobranças avulsas.
- **Retenção (faixa vermelha "Alerta: confirmar boleto")**: o boleto não vai ao Asaas quando a variação em relação ao mês anterior é ≥ 30% **e** a diferença de alunos é ≥ 3, ou quando o total é zero. Configurável em `config('services.billing')` (`BILLING_HOLD_VARIATION_PERCENT`, `BILLING_HOLD_MIN_STUDENT_DIFFERENCE`). O primeiro boleto, sem mês anterior, só é retido se zerado. O Financeiro confirma em Cobranças → detalhe (`charges.release`); retidos aparecem no Painel, na lista de cobranças e no e-mail do fechamento.
- **Trava do certificado**: `EnrollmentBalance` calcula o saldo aberto do aluno (valor total − valor pago nos boletos pagos). Certificado mensal só sai com saldo zerado.

### Histórico de status de matrícula

`enrollment_status_histories` guarda status anterior/novo, data efetiva, quem registrou, motivo e origem (`manual`, `backfill`, `system`). Toda mudança de status passa por `EnrollmentStatusChanger` (telas de matrícula e alteração em lote pedem data efetiva e motivo).

### Comandos

- `php artisan charges:close-monthly-competencies` — fecha a competência de todas as instituições (agendado).
- `php artisan billing:backfill-phase1` — prévia da carga inicial; `--force` grava. Rodar **uma vez, depois das migrations**: cria o histórico inicial das matrículas, preenche o valor por aluno nas cobranças antigas e lista as cobranças mensais por turma que precisam de conferência manual (sem isso o acerto final dessas turmas cobraria de novo os meses antigos).

### Testes

`tests/Feature/MonthlyBillingTest.php` cobre o cenário da especificação (10 alunos, 2 saem, 3 entram, 12 meses, R$ 250 por aluno: acerto R$ 124,97 e último boleto R$ 354,14, total R$ 2.791,67). `tests/Unit/Billing/BillingCalculatorTest.php` cobre as contas.
