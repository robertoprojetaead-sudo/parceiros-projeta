<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Fecha a competência do mês anterior para toda turma Mensal em andamento.
 * Roda todo dia (não só uma vez por mês) porque o comando já é idempotente
 * por turma (MonthlyChargeAlreadyClosedException) — uma turma sem
 * mensalidade lançada ainda, ou uma falha pontual na API do Asaas, não fica
 * travada até o mês seguinte: a próxima execução do dia seguinte tenta de
 * novo sozinha, dentro do mesmo mês de referência.
 */
Schedule::command('charges:close-monthly-competencies')
    ->dailyAt('02:00')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping();
